<?php

namespace App\Models;

use App\Enums\Permission;
use App\Models\Pivots\AlbumCollaborator;
use App\Models\Pivots\AlbumUser;
use App\Models\Pivots\GroupUser;
use App\Models\Pivots\UserRole;
use App\Notifications\AccountCreated;
use App\Support\AlbumCollaboration;
use App\Support\Avatars;
use App\Support\HeldRoles;
use App\Support\Inbox;
use App\Support\Locales;
use App\Support\Mailing;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'avatar_path', 'locale'])]
#[Hidden(['password', 'remember_token', 'avatar_path', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAvatar, HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    use HasRoles {
        roles as protected permissionPackageRoles;
    }

    /** A replaced or removed profile picture is deleted from storage, notifications go with the account. */
    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged('avatar_path')) {
                Avatars::delete($user->getOriginal('avatar_path'));
            }
        });

        static::deleted(function (User $user) {
            Avatars::delete($user->avatar_path);

            // Their own notifications, and the notices about their account to people who manage users.
            $user->notifications()->delete();
            Inbox::forget(AccountCreated::class, 'account', $user->id);
        });
    }

    /**
     * Two-factor sign-in is on only once a code proved that the app works
     * (App\Support\TwoFactor). Spelled out here because Fortify's own check
     * depends on its configuration, and a half-finished set-up must never lock
     * anyone out.
     */
    public function hasEnabledTwoFactorAuthentication(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'awaiting_approval' => 'boolean',
            'last_login_at' => 'datetime',
            'storage_quota_bytes' => 'integer',
            'storage_unlimited' => 'boolean',
            'dashboard_layout' => 'array',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * The confirmation link goes out only while e-mail works (otherwise the
     * address is not asked for, see EnsureAccountIsActive), and a failing mail
     * server never stops a sign-up or a profile change.
     */
    public function sendEmailVerificationNotification(): void
    {
        if (Mailing::delivers()) {
            Mailing::send(fn () => parent::sendEmailVerificationNotification());
        }
    }

    /**
     * Whether this person must confirm their e-mail address before using the
     * site: only while e-mail works, so nobody is locked out by a missing setup.
     */
    public function mustConfirmEmail(): bool
    {
        return ! $this->hasVerifiedEmail() && Mailing::delivers();
    }

    /**
     * Language for e-mails and notifications sent to this user: their own
     * choice, else the site default.
     */
    public function preferredLocale(): string
    {
        return Locales::for($this);
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return Avatars::url($this);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->opensAdmin();
    }

    /**
     * Whether this person may enter the admin: with "Open the admin area", or
     * with a collaborator role, which only opens the Albums section.
     */
    public function opensAdmin(): bool
    {
        return $this->can(Permission::AccessAdmin->value) || AlbumCollaboration::albumIdsFor($this) !== [];
    }

    /**
     * Whether this user may edit or delete $other: only when every role $other
     * holds is one this user could give (Role::assignableBy()), so managing
     * users never reaches people with more rights than oneself. Both sides are
     * read once per request (HeldRoles, Role::idsAssignableBy()).
     */
    public function canManage(User $other): bool
    {
        return array_diff(HeldRoles::idsOf($other), Role::idsAssignableBy($this)) === [];
    }

    /** For lists that check canManage() for every person: their roles are then read in one query (HeldRoles). */
    public function scopeWithManageChecks(Builder $query): void
    {
        $query->afterQuery(function (mixed $results): void {
            if (is_iterable($results)) {
                HeldRoles::announce($results);
            }
        });
    }

    /**
     * Spatie's roles relation with a custom pivot, so role changes reach the activity log.
     */
    public function roles(): BelongsToMany
    {
        return $this->permissionPackageRoles()->using(UserRole::class);
    }

    /** @return HasMany<SocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** @return HasMany<AppPassword, $this> Passwords for apps such as WebDAV (App\Support\AppPasswords). */
    public function appPasswords(): HasMany
    {
        return $this->hasMany(AppPassword::class);
    }

    /** @return HasMany<UserSession, $this> Browsers where the person is signed in (App\Support\UserSessions). */
    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    /** @return BelongsToMany<Group, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->using(GroupUser::class);
    }

    /** @return HasMany<Album, $this> */
    public function albums(): HasMany
    {
        return $this->hasMany(Album::class, 'owner_id');
    }

    /** Albums explicitly shared with this user. */
    /** @return BelongsToMany<Album, $this> */
    public function sharedAlbums(): BelongsToMany
    {
        return $this->belongsToMany(Album::class)->using(AlbumUser::class);
    }

    /** @return BelongsToMany<Photo, $this> photos this user liked (their private Favorites, App\Support\Favorites) */
    public function favoritePhotos(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class, 'photo_favorites')->withTimestamps();
    }

    /** @return BelongsToMany<Album, $this> albums this user was directly invited to work on */
    public function collaborationAlbums(): BelongsToMany
    {
        return $this->belongsToMany(Album::class, 'album_collaborators')
            ->using(AlbumCollaborator::class)
            ->withPivot('role', 'added_by')
            ->withTimestamps();
    }

    /**
     * Remembers when this person signed in, for the statistics page. Written
     * straight to the table: no change-log entry, and updated_at stays as it is.
     */
    public function recordLogin(): void
    {
        $now = now();

        static::query()->whereKey($this->getKey())->toBase()->update(['last_login_at' => $now]);

        $this->forceFill(['last_login_at' => $now])->syncOriginalAttribute('last_login_at');
    }
}

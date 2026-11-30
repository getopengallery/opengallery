<?php

namespace App\Models;

use App\Enums\Role as BuiltInRole;
use App\Models\Pivots\RolePermission;
use App\Models\Pivots\UserRole;
use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Spatie role with custom pivots, so permission and user changes reach the activity log.
 * Registered as `permission.models.role`.
 */
class Role extends SpatieRole
{
    /** RequestMemo key prefix of idsAssignableBy(); forgotten whenever roles or their permissions change (AppServiceProvider). */
    public const ASSIGNABLE_MEMO = 'assignable-roles.';

    public function permissions(): BelongsToMany
    {
        return parent::permissions()->using(RolePermission::class);
    }

    public function users(): BelongsToMany
    {
        return parent::users()->using(UserRole::class);
    }

    /**
     * Roles the user may give to or take from others: every role for super
     * admins, otherwise only roles whose permissions they hold themselves.
     * Super-admin is never among them for anyone else.
     */
    public function scopeAssignableBy(Builder $query, User $user): void
    {
        if ($user->hasRole(BuiltInRole::SuperAdmin->value)) {
            return;
        }

        $held = $user->getAllPermissions()->modelKeys();

        $query->where('roles.name', '!=', BuiltInRole::SuperAdmin->value)
            ->whereDoesntHave('permissions', fn (Builder $query) => $query->whereKeyNot($held));
    }

    /**
     * Ids of the roles in scopeAssignableBy(), worked out once per request and
     * set of permissions (RequestMemo, never cached across requests): the set is
     * part of the key, so someone who gains or loses rights never gets the answer from before.
     *
     * @return list<int>
     */
    public static function idsAssignableBy(User $user): array
    {
        $held = $user->hasRole(BuiltInRole::SuperAdmin->value) ? 'all' : $user->getAllPermissions()->modelKeys();

        return RequestMemo::instance()->remember(
            self::ASSIGNABLE_MEMO.(is_array($held) ? implode(',', $held) : $held),
            fn () => static::query()->assignableBy($user)->pluck('roles.id')->all(),
        );
    }
}

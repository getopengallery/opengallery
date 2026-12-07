<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Filament\Clusters\Settings\SettingsPage;
use App\Filament\Navigation\NavigationGroup;
use App\Support\Mailing;
use App\Support\SiteSettings;
use BackedEnum;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Settings → Users & visitors: who can create an account, how much each user may store (App\Support\StorageQuota), what visitors see and whether albums can be shared with guests by e-mail. */
class AccessSettings extends SettingsPage
{
    protected const FIELDS = [
        'registration' => [SiteSettings::REGISTRATION, 'Registration'],
        'require_approval' => [SiteSettings::REQUIRE_APPROVAL, 'New accounts need approval'],
        'notify_registrations' => [SiteSettings::NOTIFY_REGISTRATIONS, 'Notify about new accounts'],
        'public_albums' => [SiteSettings::PUBLIC_ALBUMS, 'Public albums'],
        'guest_home' => [SiteSettings::GUEST_HOME, 'Guest start page'],
        'album_guests' => [SiteSettings::ALBUM_GUESTS, 'Share albums by e-mail'],
        'album_guest_days' => [SiteSettings::ALBUM_GUEST_DAYS, 'Days guests keep access'],
        'webdav' => [SiteSettings::WEBDAV, 'WebDAV'],
        'storage_limits_enabled' => [SiteSettings::STORAGE_LIMITS, 'Limit storage per user'],
        'default_storage_quota_gb' => [SiteSettings::DEFAULT_STORAGE_QUOTA_GB, 'Default limit'],
    ];

    protected const INTEGER_FIELDS = ['album_guest_days', 'default_storage_quota_gb'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'access';

    public static function getNavigationLabel(): string
    {
        return __('Users & visitors');
    }

    protected function formValues(): array
    {
        return [
            'registration' => SiteSettings::registrationEnabled(),
            'require_approval' => SiteSettings::requiresApproval(),
            'notify_registrations' => SiteSettings::notifiesAboutRegistrations(),
            'public_albums' => SiteSettings::publicAlbumsEnabled(),
            'guest_home' => SiteSettings::guestHome(),
            'album_guests' => SiteSettings::albumGuestsEnabled(),
            'album_guest_days' => SiteSettings::albumGuestDays(),
            'webdav' => SiteSettings::webdavEnabled(),
            'storage_limits_enabled' => SiteSettings::storageLimitsEnabled(),
            'default_storage_quota_gb' => SiteSettings::defaultStorageQuotaGb(),
        ];
    }

    protected function formSections(): array
    {
        return [
            Section::make(__('Accounts'))
                ->columns(1)
                ->schema([
                    Toggle::make('registration')
                        ->label(__('Allow people to create accounts'))
                        ->helperText(__('When off, only administrators can add users. Applies to e-mail and OAuth sign-up.'))
                        ->live(),
                    Toggle::make('require_approval')
                        ->label(__('New accounts need an administrator\'s approval'))
                        ->helperText(__('People who sign up can log in, but only see a "waiting for approval" page until someone who manages users approves them under Users. Those people are told about every new account.'))
                        ->visible(fn (Get $get) => (bool) $get('registration')),
                    Toggle::make('notify_registrations')
                        ->label(__('Tell people who manage users when someone creates an account'))
                        ->helperText(__('They get a notification in the admin and, while e-mail works, an e-mail, so new members do not wait unnoticed.'))
                        ->visible(fn (Get $get) => (bool) $get('registration')),
                ]),

            Section::make(__('WebDAV'))
                ->columns(1)
                ->schema([
                    Toggle::make('webdav')
                        ->label(__('Allow opening albums over WebDAV'))
                        ->helperText(fn (): string => __('People whose role has "Use WebDAV" can add the gallery as a network drive at :url and work with the albums they may edit. They sign in with their e-mail address and an app password from their profile.', ['url' => url('dav')])),
                ]),

            Section::make(__('Storage per user'))
                ->schema([
                    Toggle::make('storage_limits_enabled')
                        ->label(__('Limit storage per user'))
                        ->helperText(__('Each user may only store photos up to a limit; uploads past it are refused. When off, everyone can upload without a limit.'))
                        ->live(),
                    self::numberField('default_storage_quota_gb', __('Default limit'), SiteSettings::STORAGE_QUOTA_MIN_GB, SiteSettings::STORAGE_QUOTA_MAX_GB, 'GB')
                        ->visible(fn (Get $get): bool => (bool) $get('storage_limits_enabled'))
                        ->helperText(__('Applies to every user without their own limit, so changing it changes theirs too. Users who existed before storage limits were added have unlimited storage; set their limit on their user page.')),
                ]),

            Section::make(__('Visitors'))
                ->columns(1)
                ->schema([
                    Toggle::make('public_albums')
                        ->label(__('Show public albums to visitors who are not logged in'))
                        ->helperText(__('When off, albums marked "Public" are only visible after logging in. Share links for unlisted albums keep working.'))
                        ->live(),
                    Radio::make('guest_home')
                        ->label(__('What visitors who are not logged in see'))
                        ->options([
                            'landing' => __('A landing page (its text, image and layout are set in the theme: Themes → ⚙)'),
                            'login' => __('The login page'),
                        ])
                        ->required()
                        ->live()
                        ->visible(fn (Get $get) => ! $get('public_albums')),
                ]),

            Section::make(__('Guests'))
                ->description(__('People without an account can get access to albums shared with "Specific users & groups" by e-mail. They get a personal link, and each time they open it on a new device they confirm with a code sent to their e-mail address.'))
                ->columns(1)
                ->schema([
                    Toggle::make('album_guests')
                        ->label(__('Allow sharing albums by e-mail with people without an account'))
                        ->helperText(fn (): string => Mailing::delivers()
                            ? __('When off, guests can no longer open albums. They keep their access once it is turned on again.')
                            : __('E-mail is not set up in the site settings, so guests cannot get their link or code.'))
                        ->live(),
                    self::numberField('album_guest_days', __('Days guests keep access'), 0, 3650, __('days'))
                        ->helperText(__('Counted from when the guest was added. Until then, their link keeps working and sends a new code when needed. 0 means no limit.'))
                        ->visible(fn (Get $get) => (bool) $get('album_guests')),
                ]),
        ];
    }
}

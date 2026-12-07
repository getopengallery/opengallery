<?php

namespace App\Enums;

enum ActivityType: string
{
    case Login = 'login';
    case AlbumView = 'album_view';

    /** Downloads of originals: one photo, or a zip of an album or a selection. */
    case PhotoDownload = 'photo_download';
    case ZipDownload = 'zip_download';

    /** Changes to a subject (album, user, group, role). */
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Restored = 'restored';
    case PhotosUploaded = 'photos_uploaded';
    case PhotosAdded = 'photos_added';
    case PhotosRemoved = 'photos_removed';

    /** Site-wide administration. */
    case SettingsChanged = 'settings_changed';
    case ThemeActivated = 'theme_activated';
    case PluginEnabled = 'plugin_enabled';
    case PluginDisabled = 'plugin_disabled';
    case ThemeInstalled = 'theme_installed';
    case PluginInstalled = 'plugin_installed';

    /** Order changes (drag and drop), one entry per album / level (pages: one per drag). */
    case PhotosReordered = 'photos_reordered';
    case AlbumsReordered = 'albums_reordered';
    case PagesReordered = 'pages_reordered';

    /** Security: recorded at every level except "Off". */
    case LoginFailed = 'login_failed';
    case LockedOut = 'locked_out';
    case PasswordReset = 'password_reset';
    case AlbumPasswordFailed = 'album_password_failed';
    case AlbumGuestCodeFailed = 'album_guest_code_failed';
    case AccountLinked = 'account_linked';
    case AccountUnlinked = 'account_unlinked';
    case SessionsSignedOut = 'sessions_signed_out';
    case DatabaseDownloaded = 'database_downloaded';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case RecoveryCodeUsed = 'recovery_code_used';

    public function label(): string
    {
        return match ($this) {
            self::Login => __('Logged in'),
            self::AlbumView => __('Opened album'),
            self::PhotoDownload => __('Downloaded photo'),
            self::ZipDownload => __('Downloaded photos as zip'),
            self::Created => __('Created'),
            self::Updated => __('Changed'),
            self::Deleted => __('Deleted'),
            self::Restored => __('Restored'),
            self::PhotosUploaded => __('Uploaded photos'),
            self::PhotosAdded => __('Added photos'),
            self::PhotosRemoved => __('Removed photos'),
            self::SettingsChanged => __('Changed settings'),
            self::ThemeActivated => __('Activated theme'),
            self::PluginEnabled => __('Turned plugin on'),
            self::PluginDisabled => __('Turned plugin off'),
            self::ThemeInstalled => __('Uploaded theme'),
            self::PluginInstalled => __('Uploaded plugin'),
            self::PhotosReordered => __('Reordered photos'),
            self::AlbumsReordered => __('Reordered albums'),
            self::PagesReordered => __('Reordered pages'),
            self::LoginFailed => __('Failed login'),
            self::LockedOut => __('Locked out'),
            self::PasswordReset => __('Password reset'),
            self::AlbumPasswordFailed => __('Wrong album password'),
            self::AlbumGuestCodeFailed => __('Wrong guest code'),
            self::AccountLinked => __('Linked sign-in account'),
            self::AccountUnlinked => __('Unlinked sign-in account'),
            self::SessionsSignedOut => __('Signed out sessions'),
            self::DatabaseDownloaded => __('Downloaded the database'),
            self::TwoFactorEnabled => __('Turned on two-factor sign-in'),
            self::TwoFactorDisabled => __('Turned off two-factor sign-in'),
            self::RecoveryCodeUsed => __('Used a recovery code'),
        };
    }

    /** Security events: failed or blocked sign-ins, password resets, linked accounts, signed-out sessions, database downloads, two-factor sign-in turned on or off, used recovery codes. */
    public function isSecurity(): bool
    {
        return in_array($this, self::security(), true);
    }

    /** @return list<self> */
    public static function security(): array
    {
        return [self::LoginFailed, self::LockedOut, self::PasswordReset, self::AlbumPasswordFailed, self::AlbumGuestCodeFailed, self::AccountLinked, self::AccountUnlinked, self::SessionsSignedOut, self::DatabaseDownloaded, self::TwoFactorEnabled, self::TwoFactorDisabled, self::RecoveryCodeUsed];
    }

    /** Visits (including downloads), as opposed to administrative changes. */
    public function isVisit(): bool
    {
        return in_array($this, self::visits(), true);
    }

    /** @return list<self> */
    public static function visits(): array
    {
        return [self::Login, self::AlbumView, ...self::downloads()];
    }

    /** @return list<self> */
    public static function downloads(): array
    {
        return [self::PhotoDownload, self::ZipDownload];
    }
}

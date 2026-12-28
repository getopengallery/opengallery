<?php

namespace Plugins\UiInventory;

/**
 * The gate and the theme choice of the UI inventory, a page for design work
 * that shows the real components in every theme and state.
 */
final class Inventory
{
    /** The request paths the inventory answers: the site page, its frames and the admin page. */
    public const PATHS = ['_inventory', '_inventory/*', 'admin/ui-inventory'];

    /**
     * Open only on a developer machine. A live site runs with APP_ENV=production
     * and APP_DEBUG=false (the installer writes both), so it never opens there.
     */
    public static function isOpen(): bool
    {
        return app()->isLocal() && config('app.debug') === true;
    }

    /**
     * The theme asked for: a bundled theme's slug, "core" (no theme: core views and
     * app.css defaults only) or null for anything else (the stored theme stays).
     */
    public static function theme(string $themesPath, mixed $requested): ?string
    {
        if ($requested === 'core') {
            return 'core';
        }

        return is_string($requested) && preg_match('/^[a-z0-9-]+$/', $requested) && is_file("{$themesPath}/{$requested}/theme.json")
            ? $requested
            : null;
    }

    /**
     * Theme options asked for with ?set[key]=value, for this request only.
     *
     * @return array<string, string>
     */
    public static function overrides(mixed $requested): array
    {
        return array_filter(is_array($requested) ? $requested : [], fn ($value, $key) => is_string($key) && is_string($value), ARRAY_FILTER_USE_BOTH);
    }
}

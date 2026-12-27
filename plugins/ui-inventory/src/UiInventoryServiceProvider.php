<?php

namespace Plugins\UiInventory;

use App\Extensions\ThemeManager;
use Filament\Panel;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Plugins\UiInventory\Filament\InventoryPage;

/**
 * UI inventory for design work: /_inventory (site) and /admin/ui-inventory (admin).
 * Development only: enabled with GALLERY_PLUGINS, open only locally with debug on,
 * and left out of release builds (.gitattributes).
 */
class UiInventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Panel::configureUsing(fn (Panel $panel) => $panel->pages([InventoryPage::class]));

        if (Inventory::isOpen()) {
            $this->chooseTheme();
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'ui-inventory');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'ui-inventory');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }

    /**
     * ?theme= and ?set[...]= for inventory requests. This has to happen now: plugins
     * register before ThemeManager::boot() wires the theme's views, and switching
     * later would leave the stored theme's views in front of core.
     */
    private function chooseTheme(): void
    {
        $request = $this->app->make('request');

        if (! $request->is(...Inventory::PATHS)) {
            return;
        }

        $theme = Inventory::theme((string) config('gallery.themes_path'), $request->query('theme')) ?? '';
        $overrides = Inventory::overrides($request->query('set'));

        $this->app->singleton(ThemeManager::class, fn () => new InventoryThemeManager(
            (string) config('gallery.themes_path'),
            (string) config('gallery.default_theme'),
            $theme,
            $overrides,
        ));
    }
}

<?php

namespace App\Providers\Filament;

use App\Enums\Permission;
use App\Extensions\DashboardWidgets;
use App\Extensions\PluginManager;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Clusters\Settings\Pages\AccessSettings;
use App\Filament\Clusters\Settings\Pages\GeneralSettings;
use App\Filament\Clusters\Settings\Pages\PhotoSettings;
use App\Filament\GlobalSearch\AdminSearchProvider;
use App\Filament\Navigation\NavigationGroup;
use App\Filament\Tables\FilterBar;
use App\Filament\Tables\MediaLayoutSwitch;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\SetLocale;
use App\Livewire\DatabaseNotifications;
use App\Models\User;
use App\Support\AdminNavigation;
use App\Support\AdminTheme;
use App\Support\ProductionCaches;
use App\Support\SiteSettings;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\BasePage;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /** The admin search covers pages, the library and the docs, so collaborators with only the Albums section do not get it. */
    public function boot(): void
    {
        // The Save bar of long forms (settings, users, albums, ...) stays in view; a shared Filament setting.
        BasePage::stickyFormActions();

        Filament::serving(function (): void {
            $user = auth()->user();

            Filament::getCurrentOrDefaultPanel()->globalSearch(
                $user instanceof User && ! $user->can(Permission::AccessAdmin->value) ? false : AdminSearchProvider::class,
            );
        });
    }

    public function panel(Panel $panel): Panel
    {
        ProductionCaches::dropOrphanedAdmin('admin');

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // Settings topics that were merged into another page keep their old addresses working.
            ->authenticatedRoutes(function (): void {
                foreach (['app' => GeneralSettings::class, 'search-engines' => GeneralSettings::class, 'tags' => PhotoSettings::class, 'licenses' => PhotoSettings::class, 'storage' => AccessSettings::class] as $old => $page) {
                    Route::get("settings/{$old}", fn () => redirect($page::getUrl(), 301));
                }
            })
            // No separate admin login: unauthenticated visitors are sent to the
            // site's login page (which also offers OAuth).
            // Admin pages change without a full reload; links that leave the admin still
            // load a whole page (App\Support\AdminNavigation).
            ->spa()
            // Leaving an edit or create form with changes that are not saved asks first (settings pages already do).
            ->unsavedChangesAlerts()
            ->spaUrlExceptions(fn (): array => AdminNavigation::fullPageUrls(Filament::getCurrentOrDefaultPanel()->getPath()))
            ->brandName(fn () => config('app.name'))
            ->brandLogo(fn () => view('filament.partials.brand', ['dark' => false]))
            ->darkModeBrandLogo(fn () => view('filament.partials.brand', ['dark' => true]))
            ->brandLogoHeight('1.75rem')
            ->favicon(fn () => SiteSettings::faviconUrl())
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->font('Hanken Grotesk Variable', url: fn () => Vite::asset('resources/css/fonts.css'), provider: LocalFontProvider::class)
            ->colors(fn () => [
                'primary' => AdminTheme::primary(),
                'gray' => AdminTheme::gray(),
                'danger' => AdminTheme::danger(),
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn () => view('filament.partials.theme-styles'))
            // Installable app: manifest, browser bar colour, service worker (App\Support\WebApp).
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('partials.web-app'))
            // Icons the photo tiles share, defined once per page.
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('filament.partials.icons'))
            // The photo uploader of the media picker and the ImageUpload field; must be registered before Alpine starts.
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => view('filament.partials.script', ['entry' => 'resources/js/admin/uploads.js']))
            // The crop and focus point dialogs (profile pictures, album covers), shared with the site.
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => view('filament.partials.script', ['entry' => 'resources/js/image-dialogs.js']))
            // One search for admin pages, records and the documentation.
            ->globalSearch(AdminSearchProvider::class)
            ->globalSearchKeyBindings(['mod+k'])
            // Light/dark switch and account menu built like the site header
            // (filament.partials.topbar-account) instead of Filament's user menu.
            ->userMenu(false)
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => view('filament.partials.topbar-account'))
            // The bell (App\Livewire\DatabaseNotifications) is placed by that partial, before the
            // account menu, so Filament's own placement stays off; registering it here keeps
            // Filament's component from taking its Livewire name. It checks for new
            // notifications every minute while a page is open; no websockets needed.
            ->databaseNotificationsLivewireComponent(DatabaseNotifications::class)
            ->databaseNotificationsPollingInterval('60s')
            // Clickable search results in Safari and complete rows in every photo grid (see the file).
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn () => view('filament.partials.script', ['entry' => 'resources/js/admin/page.js']))
            // Background jobs while System → Background jobs is "AJAX".
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn () => view('partials.background-jobs'))
            // Settings and System start folded, also in browsers that remembered the old default; Documentation last.
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.partials.sidebar-start'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_END, fn () => view('filament.partials.sidebar-end'))
            // The installed version, for people who manage the site.
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.partials.app-version'))
            // Filter chips above tables that use FilterBar, in place of Filament's filter panel and "Active filters" row.
            ->renderHook(TablesRenderHook::TOOLBAR_AFTER, fn () => FilterBar::render())
            ->renderHook(TablesRenderHook::FILTER_INDICATORS, fn () => FilterBar::hideIndicators())
            // The media library's List / Grid switch, at the right end of the toolbar.
            ->renderHook(TablesRenderHook::TOOLBAR_END, fn () => MediaLayoutSwitch::render())
            ->navigationGroups(NavigationGroup::panelGroups())
            ->navigationItems([
                NavigationItem::make('view-site')
                    ->label(fn (): string => __('View site'))
                    ->url(fn () => route('home'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->sort(99),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            // The dashboard (App\Filament\Pages\Dashboard) is discovered with the other pages.
            ->pages(app(PluginManager::class)->settingsPages())
            // Core and plugin dashboard widgets, so Livewire knows them (App\Extensions\DashboardWidgets).
            ->widgets(app(DashboardWidgets::class)->classes())
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SetLocale::class,
                EnsureAccountIsActive::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

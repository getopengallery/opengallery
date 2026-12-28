<?php

use App\Enums\Visibility;
use App\Extensions\ThemeManager;
use App\Models\Album;
use Filament\Support\Colors\Color;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;

/** Uses the fixture themes in tests/Fixtures/themes ("plain" as default), optionally activating and booting $activate. */
function useFixtureThemes(?string $activate = null): ThemeManager
{
    $themes = new ThemeManager(base_path('tests/Fixtures/themes'), 'plain');
    app()->instance(ThemeManager::class, $themes);

    if ($activate !== null) {
        $themes->activate($activate);
        $themes->boot();
    }

    return $themes;
}

/**
 * Writes the given theme.json manifests (by slug) to a temporary themes folder, binds a ThemeManager for it
 * and activates $activate. Delete the folder afterwards with `File::deleteDirectory(app(ThemeManager::class)->path())`.
 *
 * @param  array<string, array<string, mixed>>  $manifests
 */
function useThemeManifests(array $manifests, string $activate): ThemeManager
{
    $root = storage_path('framework/testing/themes-'.uniqid());

    foreach ($manifests as $slug => $manifest) {
        File::ensureDirectoryExists("{$root}/{$slug}");
        File::put("{$root}/{$slug}/theme.json", json_encode($manifest));
    }

    $themes = new ThemeManager($root, $activate);
    app()->instance(ThemeManager::class, $themes);
    $themes->activate($activate);

    return $themes;
}

/** Writes $contents to assets/$path of the theme $slug in the temporary themes folder of useThemeManifests(). */
function themeAsset(string $slug, string $path, string $contents): void
{
    $file = app(ThemeManager::class)->path()."/{$slug}/assets/{$path}";
    File::ensureDirectoryExists(dirname($file));
    File::put($file, $contents);
}

/** Looks views up in core only, as when no theme overrides them (the Default theme ships its own pagination). */
function useCoreViews(): void
{
    View::getFinder()->setPaths([resource_path('views')]);
    View::getFinder()->flush();
}

/**
 * Activates the bundled theme $slug with $options and boots it.
 *
 * @param  array<string, mixed>  $options
 */
function useTheme(string $slug, array $options = []): ThemeManager
{
    $themes = app(ThemeManager::class);
    $themes->activate($slug);
    $themes->saveOptions($slug, $options);
    $themes->boot();
    // The first boot already looked up core's views; without this a theme's override of them stays hidden.
    View::getFinder()->flush();

    return $themes;
}

/**
 * Activates the standalone Scrapbook theme with $options and boots it.
 *
 * @param  array<string, mixed>  $options
 */
function useScrapbookTheme(array $options = []): ThemeManager
{
    return useTheme('scrapbook', $options);
}

/** A new public album "Summer fair" with one photo. */
function scrapbookAlbumWithPhoto(): Album
{
    $album = Album::factory()->visibility(Visibility::Public)->create(['title' => 'Summer fair']);
    galleryPhoto($album, null, 'Candy floss.jpg', 800, 600);

    return $album;
}

/**
 * Saves $options for the Default theme.
 *
 * @param  array<string, mixed>  $options
 */
function themeOptions(array $options): void
{
    app(ThemeManager::class)->saveOptions('default', $options);
}

/** Page 2 of 5 of ten numbers, as a paginator for the pagination views. */
function pagedItems(): LengthAwarePaginator
{
    return new LengthAwarePaginator(range(1, 10), 50, 10, 2, ['path' => '/albums']);
}

/** The oklch() string AdminTheme pins as shade 600 for $hex. */
function expectedShade(string $hex): string
{
    preg_match('/oklch\(([\d.]+)\s+(.+)\)/', Color::convertToOklch($hex), $m);

    return sprintf('oklch(%.3f %s)', $m[1], $m[2]);
}

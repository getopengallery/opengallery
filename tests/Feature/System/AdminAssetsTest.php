<?php

use App\Enums\Role;
use App\Extensions\ThemeManager;
use App\Filament\Resources\Photos\PhotoResource;
use App\Filament\Tables\MediaGrid;
use App\Models\Album;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;

it('links the admin styles and scripts once and keeps only the theme tokens inline', function () {
    actingAsRole(Role::Admin);

    $html = $this->get(route('filament.admin.pages.dashboard'))->assertOk()->getContent();

    foreach (['resources/css/admin.css', 'resources/js/admin/uploads.js', 'resources/js/admin/page.js'] as $entry) {
        expect(substr_count($html, Vite::asset($entry)))->toBe(1);
    }

    expect($html)->toContain('<link rel="stylesheet" href="'.Vite::asset('resources/css/admin.css').'" data-og-built>')
        ->toContain('<style>'.app(ThemeManager::class)->cssVariables().'</style>')
        ->toContain('<script src="'.Vite::asset('resources/js/admin/uploads.js').'" data-navigate-once data-og-built></script>')
        ->not->toContain('.og-filter-chip')
        ->not->toContain('ogPhotoUploader')
        ->not->toContain('ogImageUpload')
        ->not->toContain('ogJustifiedRows');
});

it('loads the admin styles after Filament\'s, and the Alpine components before Alpine', function () {
    actingAsRole(Role::Admin);

    $html = $this->get(route('filament.admin.pages.dashboard'))->getContent();
    $position = fn (string $needle): int|false => strpos($html, $needle);

    expect($position(Vite::asset('resources/css/admin.css')))->toBeGreaterThan($position('css/filament/filament/app.css'))
        ->and($position(Vite::asset('resources/js/admin/uploads.js')))->toBeLessThan($position('livewire.js') ?: $position('livewire.min.js') ?: 0)
        ->and($position(Vite::asset('resources/js/admin/uploads.js')))->toBeLessThan($position(Vite::asset('resources/js/admin/page.js')));
});

it('builds the admin scripts as plain scripts without global variables', function (string $entry) {
    $manifest = json_decode(File::get(public_path('build/manifest.json')), true);
    $script = File::get(public_path('build/'.$manifest[$entry]['file']));
    $topLevel = preg_replace('/\{(?:[^{}]++|(?R))*\}/', '{}', $script);

    expect($manifest[$entry])->not->toHaveKey('imports')->not->toHaveKey('css')
        ->and($script)->not->toMatch('/(^|[;}\s])(import|export)[\s{*(]/')
        ->and($topLevel)->not->toMatch('/(^|[;}\s])(var|let|const|function|class)\s/');
})->with(['resources/js/admin/uploads.js', 'resources/js/admin/page.js']);

it('styles exactly the photo shapes the grid uses', function () {
    preg_match_all('/^\.og-r-(\d+) \{ --r: ([\d.]+); \}$/m', File::get(resource_path('css/admin.css')), $rules);

    $shapes = [];
    foreach (range(MediaGrid::RATIO_MIN, MediaGrid::RATIO_MAX) as $step) {
        $shapes[$step] = (float) ($step / MediaGrid::RATIO_STEPS);
    }

    expect(array_combine($rules[1], array_map(floatval(...), $rules[2])))->toBe($shapes);
});

it('defines the icons of the photo tiles once per page and uses them in every tile', function () {
    Storage::fake('gallery');
    actingAsRole(Role::Admin);
    $album = Album::factory()->create();
    galleryPhoto($album, name: 'One.jpg');
    galleryPhoto($album, name: 'Two.jpg');

    $html = $this->get(PhotoResource::getUrl('index'))->assertOk()->getContent();

    expect(substr_count($html, 'id="og-icon-check"'))->toBe(1)
        ->and(substr_count($html, 'id="og-icon-eye"'))->toBe(1)
        ->and(substr_count($html, '<svg class="fi-icon fi-size-md" aria-hidden="true"><use href="#og-icon-eye"/></svg>'))->toBe(2);
});

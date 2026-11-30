<?php

use App\Models\Album;
use App\Models\Photo;
use App\Models\Setting;
use App\Support\SiteSettings;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('preparing and streaming a zip of 30 photos', function (string $size) {
    $gallery = performanceGallery($size);
    Setting::put(SiteSettings::DOWNLOADS_ENABLED, true);
    $album = Album::factory()->create(['allow_downloads' => true]);
    $ids = [];

    foreach (range(1, 30) as $number) {
        $ids[] = galleryPhoto($album, $gallery->admin, "Zip {$number}.jpg", 1600, 1200)->id;
    }

    $measured = recordPerformance('system', 'zip-album-30', $size, 'admin', PerformanceProbe::request(route('albums.download', $album), $gallery->admin, runs: 1));
    expect($measured['status'])->toBe(200)
        ->and($measured['bytes'])->toBeGreaterThan(30 * 1000);

    $key = 'performance-key';
    $measured = recordPerformance('system', 'zip-selection-30', $size, 'admin', PerformanceProbe::request(route('media.selection.download', $key), $gallery->admin, sessionData: ['photo-downloads' => [$key => $ids]], runs: 1));
    expect($measured['status'])->toBe(200)
        ->and($measured['bytes'])->toBeGreaterThan(30 * 1000)
        ->and(Photo::query()->whereKey($ids)->count())->toBe(30);
})->with(['small', 'large']);

<?php

use App\Livewire\MediaPicker;
use Livewire\Livewire;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

/*
 * The picker lives in a modal that an action opens, so it cannot be reached
 * with a plain request: these tests mount the Livewire component in the test's
 * own application (PerformanceProbe::work()), signed in as the super admin.
 */
test('opening the media picker', function (string $size) {
    $gallery = performanceGallery($size);
    $this->actingAs($gallery->superAdmin);

    $scopes = [
        'plain' => ['key' => 'audit', 'multiple' => true],
        'upload' => ['key' => 'audit', 'multiple' => true, 'uploadTo' => 'inbox'],
        'exclude-album' => ['key' => 'audit', 'multiple' => true, 'scopeAlbumId' => $gallery->topAlbum->id, 'scope' => 'exclude', 'uploadTo' => "album:{$gallery->topAlbum->id}"],
        'cover' => ['key' => 'audit', 'multiple' => false, 'scopeAlbumId' => $gallery->topAlbum->id, 'scope' => 'only'],
    ];

    foreach ($scopes as $name => $parameters) {
        $measured = recordPerformance('backend', "media-picker-open-{$name}", $size, 'superadmin', PerformanceProbe::work(function () use ($parameters): int {
            return strlen(Livewire::test(MediaPicker::class, $parameters)->assertOk()->html());
        }));
        expect($measured['result'])->toBeGreaterThan(0);
    }
})->with(['small', 'large']);

test('paging and searching the media picker', function (string $size) {
    $gallery = performanceGallery($size);
    $this->actingAs($gallery->superAdmin);
    $picker = Livewire::test(MediaPicker::class, ['key' => 'audit', 'multiple' => true]);
    $page = 2;
    $term = 'Photo 12';
    $steps = [
        'page' => fn () => $picker->call('gotoPage', $page = $page === 2 ? 3 : 2),
        'search' => fn () => $picker->set('tableSearch', $term = $term === 'Photo 12' ? 'Photo 3' : 'Photo 12'),
        'sort' => fn () => $picker->call('sortTable', 'created_at'),
        'select-25' => fn () => $picker->set('selectedTableRecords', array_map('strval', array_slice($gallery->photoIds, 0, 25))),
    ];

    foreach ($steps as $name => $step) {
        $measured = recordPerformance('backend', "media-picker-{$name}", $size, 'superadmin', PerformanceProbe::work(function () use ($step): int {
            $step()->assertOk();

            return 1;
        }));
        expect($measured['result'])->toBe(1);
    }
})->with(['small', 'large']);

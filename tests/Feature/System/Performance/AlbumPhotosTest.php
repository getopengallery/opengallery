<?php

use App\Models\Album;
use App\Models\Photo;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('adding photos to an album that already has some', function (string $size) {
    $gallery = performanceGallery($size);
    $ids = Photo::query()->orderBy('id')->pluck('id')->all();

    foreach ([50, 200] as $existing) {
        $kept = min($existing, count($ids) - 20);
        $album = Album::factory()->create();
        $album->addPhotos(array_slice($ids, 0, $kept));
        $toAdd = array_slice($ids, $kept, 20);

        $measured = recordPerformance('system', "album-add-photos-to-{$existing}", $size, 'system', PerformanceProbe::work(fn () => $album->addPhotos($toAdd), runs: 0));
        expect($album->photos()->count())->toBe($kept + count($toAdd));
    }
})->with(['small', 'large']);

test('taking photos out of an album', function (string $size) {
    performanceGallery($size);
    $ids = array_slice(Photo::query()->orderBy('id')->pluck('id')->all(), 0, 50);
    $album = Album::factory()->create();
    $album->addPhotos($ids);
    $photos = Photo::query()->whereKey($ids)->get();

    $measured = recordPerformance('system', 'album-remove-photos-50', $size, 'system', PerformanceProbe::work(fn () => $album->removePhotos($photos)['removed'], runs: 0));
    expect($measured['result'])->toBeGreaterThan(0)
        ->and($album->photos()->count())->toBe(count($ids) - $measured['result']);
})->with(['small', 'large']);

test('moving photos to the trash and back', function (string $size) {
    $gallery = performanceGallery($size);
    $ids = array_slice(Photo::query()->orderBy('id')->pluck('id')->all(), 0, 50);

    $measured = recordPerformance('system', 'photos-trash-50', $size, 'system', PerformanceProbe::work(function () use ($ids) {
        Photo::query()->whereKey($ids)->get()->each->delete();

        return count($ids);
    }, runs: 0));
    expect(Photo::onlyTrashed()->whereKey($ids)->count())->toBe(count($ids));

    $measured = recordPerformance('system', 'photos-restore-50', $size, 'system', PerformanceProbe::work(function () use ($ids) {
        Photo::onlyTrashed()->whereKey($ids)->get()->each->restore();

        return count($ids);
    }, runs: 0));
    expect(Photo::query()->whereKey($ids)->count())->toBe(count($ids));
})->with(['small', 'large']);

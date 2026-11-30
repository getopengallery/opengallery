<?php

use App\Models\Album;
use App\Models\Photo;
use App\Support\PhotoZip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('loads the photos of a zip a few at a time, in the given order', function () {
    Storage::fake('gallery');
    $album = Album::factory()->create();
    [$one, $two, $three, $four, $trashed] = collect(range(1, 5))->map(fn (int $number) => galleryPhoto($album, name: "{$number}.jpg", width: 80, height: 60))->all();
    $trashed->delete();
    $ids = collect([$three->id, $one->id, $trashed->id, $four->id, 999_999, $two->id]);
    DB::enableQueryLog();

    $photos = PhotoZip::photos($ids, atOnce: 2);
    $queries = [];
    $found = [];

    foreach ($photos as $photo) {
        $found[] = $photo->id;
        $queries[] = count(DB::getQueryLog());
        expect($photo->relationLoaded('media'))->toBeTrue()->and($photo->relationLoaded('albums'))->toBeTrue();
    }

    // Photos, media and albums for every two of them, each only once the photos before are done.
    expect($found)->toBe([$three->id, $one->id, $four->id, $two->id])
        ->and($queries)->toBe([3, 3, 6, 9]);
});

it('keeps no photo in memory once its file is known', function () {
    Storage::fake('gallery');
    $album = Album::factory()->create();
    $ids = collect(range(1, 4))->map(fn (int $number): int => galleryPhoto($album, name: "{$number}.jpg", width: 80, height: 60)->id);
    $seen = [];
    $alive = [];

    PhotoZip::make('Zip', PhotoZip::photos($ids, atOnce: 1), withoutLocation: function (Photo $photo) use (&$seen, &$alive): bool {
        gc_collect_cycles();
        $seen[] = WeakReference::create($photo);
        $alive[] = count(array_filter($seen, fn (WeakReference $photo): bool => $photo->get() !== null));

        return false;
    });

    // Never more than the one being looked at and the one before it.
    expect($seen)->toHaveCount(4)->and(max($alive))->toBeLessThanOrEqual(2);
});

it('names a file in the zip after the photo title with the extension of the stored file', function (?string $title, string $stored, string $expected) {
    expect(PhotoZip::fileNameFor($title, $stored))->toBe($expected);
})->with([
    'a plain title' => ['Beach 001', 'lake.jpg', 'Beach 001.jpg'],
    'characters not allowed in file names' => ['a/b:c*?"<>|d', 'lake.jpg', 'a-b-c-d.jpg'],
    'a control character' => ["Tab\tbed", 'lake.jpg', 'Tab-bed.jpg'],
    'dots and dashes around the title' => [' ..Sunset-- ', 'lake.jpg', 'Sunset.jpg'],
    'no title' => [null, 'lake.jpg', 'lake.jpg'],
    'a title that is only separators' => ['/ : .', 'lake.jpg', 'lake.jpg'],
    'a stored file without extension' => ['Beach', 'lake', 'Beach'],
]);

it('shortens very long titles', function () {
    expect(PhotoZip::fileNameFor(str_repeat('a', 400), 'lake.jpg'))->toBe(str_repeat('a', 150).'.jpg');
});

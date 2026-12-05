<?php

use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Setting;
use App\Support\MediaFolders;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    Storage::fake('gallery');
    config(['media-library.prefix' => '']);
    Setting::put(SiteSettings::DOWNLOADS_ENABLED, true);
    $this->travelTo('2026-01-15 10:00:00');
});

it('stores the original and its conversions in a folder of the month it was uploaded', function (string $prefix, string $folder) {
    config(['media-library.prefix' => $prefix]);

    $media = galleryPhoto(Album::factory()->create(), name: 'beach.jpg', width: 800, height: 600)->original();
    $base = str_replace('{id}', (string) $media->id, $folder);

    expect($media->getPathRelativeToRoot())->toBe($base.'/beach.jpg')
        ->and($media->getPathRelativeToRoot('thumb'))->toStartWith($base.'/conversions/');

    foreach (['', 'preview', 'thumb', 'small'] as $conversion) {
        Storage::disk('gallery')->assertExists($media->getPathRelativeToRoot($conversion));
    }
})->with([
    'without a prefix' => ['', '2026/01/{id}'],
    'with a prefix' => ['site-a', 'site-a/2026/01/{id}'],
]);

it('keeps a photo where it is when the date it was taken is edited, and keeps serving it', function () {
    $photo = galleryPhoto(Album::factory()->visibility(Visibility::Public)->create(['allow_downloads' => true]), name: 'beach.jpg', width: 800, height: 600);
    $media = $photo->original();
    $path = $media->getPathRelativeToRoot();

    $this->travelTo('2026-03-02 09:00:00');
    $photo->update(['taken_at' => '2019-05-05 12:00:00']);
    $media = $photo->fresh()->original();

    expect($media->getPathRelativeToRoot())->toBe($path)->toStartWith('2026/01/');

    foreach ([null, 'preview', 'thumb'] as $conversion) {
        $this->get(route('media.show', [$media, $conversion]))->assertOk();
    }
});

it('keeps a file of a collection that names no disk on the private gallery disk', function () {
    Storage::fake('public');
    $photo = galleryPhoto(Album::factory()->create());

    $media = $photo->addMediaFromString('note')->usingFileName('note.txt')->toMediaCollection('extras');

    expect($media->disk)->toBe(config('gallery.media_disk'))->toBe('gallery')
        ->and(config('filesystems.disks.gallery.visibility'))->toBe('private')
        ->and(Storage::disk('public')->allFiles())->toBe([]);
    Storage::disk('gallery')->assertExists($media->getPathRelativeToRoot());
});

it('removes the month and year folders once their last photo is deleted, but not while another photo is in them', function (string $prefix) {
    config(['media-library.prefix' => $prefix]);
    $disk = Storage::disk('gallery');
    $album = Album::factory()->create();
    $january = galleryPhoto($album, name: 'january.jpg');
    $january2 = galleryPhoto($album, name: 'january-2.jpg');
    $this->travelTo('2026-02-03 08:00:00');
    $february = galleryPhoto($album, name: 'february.jpg');
    $root = $prefix === '' ? '2026' : $prefix.'/2026';
    $januaryFolder = dirname($january->original()->getPathRelativeToRoot());
    $january2Folder = dirname($january2->original()->getPathRelativeToRoot());

    $january->forceDelete();

    expect($disk->directoryExists($januaryFolder))->toBeFalse()
        ->and($disk->directoryExists($january2Folder))->toBeTrue()
        ->and($disk->directoryExists($root.'/01'))->toBeTrue();

    $january2->forceDelete();

    expect($disk->directoryExists($root.'/01'))->toBeFalse()
        ->and($disk->directoryExists($root.'/02'))->toBeTrue();

    $february->forceDelete();

    expect($disk->directoryExists($root))->toBeFalse()
        ->and($disk->allFiles())->toBe([])
        ->and($prefix === '' || $disk->directoryExists($prefix))->toBeTrue();
})->with(['without a prefix' => [''], 'with a prefix' => ['site-a']]);

describe('moving existing files into the dated folders', function () {
    it('moves the original, conversions and responsive images of a media item and serves them afterwards', function () {
        $photo = galleryPhoto(Album::factory()->visibility(Visibility::Public)->create(['allow_downloads' => true]), name: 'beach.jpg', width: 800, height: 600);
        $media = $photo->original();
        $disk = Storage::disk('gallery');
        $dated = dirname($media->getPathRelativeToRoot());
        $files = collect($disk->allFiles($dated))->map(fn (string $file) => substr($file, strlen($dated)));
        $original = $disk->get($media->getPathRelativeToRoot());

        $disk->put($dated.'/responsive-images/beach___thumb_100_80.jpg', 'responsive');
        $files = $files->push('/responsive-images/beach___thumb_100_80.jpg');

        $legacy = moveToLegacyFolder($media);
        expect($legacy)->toBe((string) $media->id)
            ->and($disk->allFiles($dated))->toBe([]);

        expect(MediaFolders::moveToDatedFolder($media))->toBe($files->count())
            ->and($disk->get($media->getPathRelativeToRoot()))->toBe($original)
            ->and($disk->directoryExists($legacy))->toBeFalse()
            ->and(collect($disk->allFiles($dated))->map(fn (string $file) => substr($file, strlen($dated)))->sort()->values()->all())
            ->toBe($files->sort()->values()->all());

        foreach ([null, 'preview', 'thumb'] as $conversion) {
            $this->get(route('media.show', [$media, $conversion]))->assertOk();
        }
    });

    it('does the same through the migration, and running it again moves nothing', function () {
        $album = Album::factory()->create();
        $media = galleryPhoto($album, name: 'beach.jpg')->original();
        $other = galleryPhoto($album, name: 'lake.jpg')->original();
        $disk = Storage::disk('gallery');
        $legacy = moveToLegacyFolder($media);
        $migration = require database_path('migrations/2026_12_02_160118_move_media_into_year_month_folders.php');

        $migration->up();

        expect($disk->exists($media->getPathRelativeToRoot()))->toBeTrue()
            ->and($disk->exists($other->getPathRelativeToRoot()))->toBeTrue()
            ->and($disk->directoryExists($legacy))->toBeFalse()
            ->and(MediaFolders::moveToDatedFolder($media->fresh()))->toBe(0);

        $migration->up();

        expect($disk->allFiles('2026'))->toHaveCount(count($disk->allFiles(dirname($media->getPathRelativeToRoot()))) + count($disk->allFiles(dirname($other->getPathRelativeToRoot()))));
    });

    it('skips a media item whose files are gone', function () {
        $media = galleryPhoto(Album::factory()->create())->original();
        Storage::disk('gallery')->deleteDirectory(dirname($media->getPathRelativeToRoot()));

        expect(MediaFolders::moveToDatedFolder($media))->toBe(0);

        (require database_path('migrations/2026_12_02_160118_move_media_into_year_month_folders.php'))->up();

        expect(Storage::disk('gallery')->allFiles())->toBe([]);
    });

    it('never overwrites a file that is already in the dated folder, and leaves the old one where it was', function () {
        $media = galleryPhoto(Album::factory()->create(), name: 'beach.jpg', width: 800, height: 600)->original();
        $disk = Storage::disk('gallery');
        $legacyOriginal = $disk->get($media->getPathRelativeToRoot());
        $legacy = moveToLegacyFolder($media);
        $disk->put($media->getPathRelativeToRoot(), 'already there');

        $moved = MediaFolders::moveToDatedFolder($media);

        expect($moved)->toBeGreaterThan(0)
            ->and($disk->get($media->getPathRelativeToRoot()))->toBe('already there')
            ->and($disk->get($legacy.'/beach.jpg'))->toBe($legacyOriginal)
            ->and($disk->exists($media->getPathRelativeToRoot('thumb')))->toBeTrue();
    });

    it('does not touch the dated folders of other photos when its old folder is also the year folder', function () {
        $album = Album::factory()->create();
        $neighbour = galleryPhoto($album, name: 'lake.jpg')->original();
        $media = galleryPhoto($album, name: 'beach.jpg')->original();
        $disk = Storage::disk('gallery');
        $neighbourFiles = $disk->allFiles(dirname($neighbour->getPathRelativeToRoot()));

        // The media item whose id is the year: its old folder `2026/` also holds every month folder of 2026.
        $oldBase = dirname($media->getPathRelativeToRoot());
        Media::whereKey($media->id)->update(['id' => 2026]);
        $media = Media::findOrFail(2026);
        foreach ($disk->allFiles($oldBase) as $file) {
            $disk->move($file, '2026'.substr($file, strlen($oldBase)));
        }
        $disk->deleteDirectory($oldBase);

        expect(MediaFolders::moveToDatedFolder($media))->toBeGreaterThan(0)
            ->and($media->getPathRelativeToRoot())->toBe('2026/01/2026/beach.jpg')
            ->and($disk->exists('2026/01/2026/beach.jpg'))->toBeTrue()
            ->and($disk->exists('2026/beach.jpg'))->toBeFalse()
            ->and($disk->allFiles(dirname($neighbour->getPathRelativeToRoot())))->toBe($neighbourFiles)
            ->and($disk->directoryExists('2026/01'))->toBeTrue();
    });
});

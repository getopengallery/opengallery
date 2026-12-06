<?php

use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Setting;
use App\Support\MediaFolders;
use App\Support\MediaPathGenerator;
use App\Support\PhotoMoves;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    Storage::fake('gallery');
    config(['media-library.prefix' => '']);
    Setting::put(SiteSettings::DOWNLOADS_ENABLED, true);
    $this->travelTo('2026-01-15 10:00:00');
});

it('stores the original and its conversions in the folder of the album that owns the photo', function (string $prefix, string $folder) {
    config(['media-library.prefix' => $prefix]);

    $album = Album::factory()->create();
    $media = galleryPhoto($album, name: 'beach.jpg', width: 800, height: 600)->original();
    $base = str_replace(['{album}', '{id}'], [(string) $album->id, (string) $media->id], $folder);

    expect($media->getPathRelativeToRoot())->toBe($base.'/beach.jpg')
        ->and($media->getPathRelativeToRoot('thumb'))->toStartWith($base.'/conversions/');

    foreach (['', 'preview', 'thumb', 'small'] as $conversion) {
        Storage::disk('gallery')->assertExists($media->getPathRelativeToRoot($conversion));
    }
})->with([
    'without a prefix' => ['', 'albums/{album}/{id}'],
    'with a prefix' => ['site-a', 'site-a/albums/{album}/{id}'],
]);

it('keeps a photo where it is when the date it was taken is edited, and keeps serving it', function () {
    $album = Album::factory()->visibility(Visibility::Public)->create(['allow_downloads' => true]);
    $photo = galleryPhoto($album, name: 'beach.jpg', width: 800, height: 600);
    $path = $photo->original()->getPathRelativeToRoot();

    $this->travelTo('2026-03-02 09:00:00');
    $photo->update(['taken_at' => '2019-05-05 12:00:00', 'title' => 'Renamed']);
    $media = $photo->fresh()->original();

    expect($media->getPathRelativeToRoot())->toBe($path)->toStartWith('albums/'.$album->id.'/');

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

it('removes the album folder once its last photo is deleted, but not while another photo is in it', function (string $prefix) {
    config(['media-library.prefix' => $prefix]);
    $disk = Storage::disk('gallery');
    $album = Album::factory()->create();
    $other = Album::factory()->create();
    $first = galleryPhoto($album, name: 'first.jpg');
    $second = galleryPhoto($album, name: 'second.jpg');
    $third = galleryPhoto($other, name: 'third.jpg');
    $root = $prefix === '' ? 'albums' : $prefix.'/albums';
    $firstFolder = dirname($first->original()->getPathRelativeToRoot());
    $secondFolder = dirname($second->original()->getPathRelativeToRoot());

    $first->forceDelete();

    expect($disk->directoryExists($firstFolder))->toBeFalse()
        ->and($disk->directoryExists($secondFolder))->toBeTrue()
        ->and($disk->directoryExists($root.'/'.$album->id))->toBeTrue();

    $second->forceDelete();

    expect($disk->directoryExists($root.'/'.$album->id))->toBeFalse()
        ->and($disk->directoryExists($root.'/'.$other->id))->toBeTrue();

    $third->forceDelete();

    expect($disk->directories($root))->toBe([])
        ->and($disk->allFiles())->toBe([])
        ->and($prefix === '' || $disk->directoryExists($prefix))->toBeTrue();
})->with(['without a prefix' => [''], 'with a prefix' => ['site-a']]);

describe('moving a photo to another album', function () {
    it('moves the original, conversions and responsive images with it, serves them afterwards and clears the old folder', function () {
        $from = Album::factory()->visibility(Visibility::Public)->create(['allow_downloads' => true]);
        $to = Album::factory()->visibility(Visibility::Public)->create(['allow_downloads' => true]);
        $photo = galleryPhoto($from, name: 'beach.jpg', width: 800, height: 600);
        $media = $photo->original();
        $disk = Storage::disk('gallery');
        $oldFolder = dirname($media->getPathRelativeToRoot());
        $disk->put($oldFolder.'/responsive-images/beach___thumb_100_80.jpg', 'responsive');
        $files = collect($disk->allFiles($oldFolder))->map(fn (string $file) => substr($file, strlen($oldFolder)))->sort()->values()->all();
        $original = $disk->get($media->getPathRelativeToRoot());

        $photo->moveToAlbum($to);
        $media = $photo->fresh()->original();
        $newFolder = dirname($media->getPathRelativeToRoot());

        expect($newFolder)->toBe('albums/'.$to->id.'/'.$media->id)
            ->and($disk->get($media->getPathRelativeToRoot()))->toBe($original)
            ->and(collect($disk->allFiles($newFolder))->map(fn (string $file) => substr($file, strlen($newFolder)))->sort()->values()->all())->toBe($files)
            ->and($disk->directoryExists($oldFolder))->toBeFalse()
            ->and($disk->directoryExists('albums/'.$from->id))->toBeFalse();

        foreach ([null, 'preview', 'thumb'] as $conversion) {
            $this->get(route('media.show', [$media, $conversion]))->assertOk();
        }
    });

    describe('inside a transaction of the caller', function () {
        beforeEach(function () {
            useFileDatabase();
            $this->from = Album::factory()->create();
            $this->to = Album::factory()->create();
            $this->photo = galleryPhoto($this->from, name: 'beach.jpg');
            $this->oldPath = $this->photo->original()->getPathRelativeToRoot();
        });

        afterEach(fn () => restoreTestDatabase());

        it('moves the files back to the old album when the transaction rolls back', function () {
            DB::beginTransaction();
            PhotoMoves::move($this->to, [$this->photo->id]);
            expect(Storage::disk('gallery')->exists($this->oldPath))->toBeFalse();
            DB::rollBack();

            $media = $this->photo->fresh()->original();

            expect($this->photo->fresh()->album_id)->toBe($this->from->id)
                ->and($media->getPathRelativeToRoot())->toBe($this->oldPath)
                ->and(Storage::disk('gallery')->exists($this->oldPath))->toBeTrue()
                ->and(Storage::disk('gallery')->exists($media->getPathRelativeToRoot('thumb')))->toBeTrue()
                ->and(Storage::disk('gallery')->directoryExists('albums/'.$this->to->id))->toBeFalse();
        });

        it('leaves the files in the new album when the transaction commits', function () {
            DB::transaction(fn () => PhotoMoves::move($this->to, [$this->photo->id]));

            $media = $this->photo->fresh()->original();

            expect($this->photo->fresh()->album_id)->toBe($this->to->id)
                ->and($media->getPathRelativeToRoot())->toStartWith('albums/'.$this->to->id.'/')
                ->and(Storage::disk('gallery')->exists($media->getPathRelativeToRoot()))->toBeTrue()
                ->and(Storage::disk('gallery')->exists($this->oldPath))->toBeFalse();
        });
    });

    it('moves the files of every photo an album takes over', function () {
        $to = Album::factory()->create();
        $photos = [galleryPhoto(Album::factory()->create(), name: 'a.jpg'), galleryPhoto(Album::factory()->create(), name: 'b.jpg')];

        $to->addPhotos($photos);

        foreach ($photos as $photo) {
            $media = $photo->fresh()->original();
            expect($media->getPathRelativeToRoot())->toStartWith('albums/'.$to->id.'/'.$media->id.'/');
            Storage::disk('gallery')->assertExists($media->getPathRelativeToRoot('thumb'));
        }

        expect(Storage::disk('gallery')->directories('albums'))->toBe(['albums/'.$to->id]);
    });

    it('leaves the files where they are when a collection lists the photo', function () {
        $album = Album::factory()->create();
        $photo = galleryPhoto($album);
        $path = $photo->original()->getPathRelativeToRoot();

        Album::factory()->collection()->create()->addPhotos($photo);

        expect($photo->fresh()->original()->getPathRelativeToRoot())->toBe($path);
        Storage::disk('gallery')->assertExists($path);
    });
});

describe('moving existing files into the album folders', function () {
    it('moves the files of a photo from the dated folders, and from the flat folder before them', function (Closure $layout) {
        $album = Album::factory()->visibility(Visibility::Public)->create(['allow_downloads' => true]);
        $media = galleryPhoto($album, name: 'beach.jpg', width: 800, height: 600)->original();
        $disk = Storage::disk('gallery');
        $current = dirname($media->getPathRelativeToRoot());
        $files = collect($disk->allFiles($current))->map(fn (string $file) => substr($file, strlen($current)))->sort()->values()->all();
        $original = $disk->get($media->getPathRelativeToRoot());

        $old = $layout($media);
        expect($disk->allFiles($current))->toBe([]);

        expect(MediaFolders::moveToAlbumFolder($media, $album->id))->toBe(count($files))
            ->and($disk->get($media->getPathRelativeToRoot()))->toBe($original)
            ->and($disk->directoryExists($old))->toBeFalse()
            ->and(collect($disk->allFiles($current))->map(fn (string $file) => substr($file, strlen($current)))->sort()->values()->all())->toBe($files);

        foreach ([null, 'preview', 'thumb'] as $conversion) {
            $this->get(route('media.show', [$media, $conversion]))->assertOk();
        }
    })->with([
        'dated folders' => fn (Media $media) => moveToDatedLayout($media),
        'flat folder' => fn (Media $media) => moveToLegacyFolder($media),
    ]);

    it('does the same through the migration, and running it again moves nothing', function () {
        $album = Album::factory()->create();
        $media = galleryPhoto($album, name: 'beach.jpg')->original();
        $other = galleryPhoto($album, name: 'lake.jpg')->original();
        $disk = Storage::disk('gallery');
        $dated = moveToDatedLayout($media);
        moveToLegacyFolder($other);
        $migration = require database_path('migrations/2026_12_06_100100_move_media_into_album_folders.php');

        $migration->up();

        expect($disk->exists($media->getPathRelativeToRoot()))->toBeTrue()
            ->and($disk->exists($media->getPathRelativeToRoot('thumb')))->toBeTrue()
            ->and($disk->exists($other->getPathRelativeToRoot()))->toBeTrue()
            ->and($disk->directoryExists($dated))->toBeFalse()
            ->and($disk->directoryExists((string) $other->id))->toBeFalse()
            ->and(MediaFolders::moveToAlbumFolder($media->fresh(), $album->id))->toBe(0);

        $migration->up();

        expect($disk->allFiles('albums/'.$album->id))->toHaveCount(count($disk->allFiles(dirname($media->getPathRelativeToRoot()))) + count($disk->allFiles(dirname($other->getPathRelativeToRoot()))))
            ->and($disk->allFiles('2026'))->toBe([]);
    });

    it('moves the files back to the dated folders when the migration is undone, and clears the album folder', function () {
        $album = Album::factory()->create();
        $media = galleryPhoto($album, name: 'beach.jpg', width: 800, height: 600)->original();
        $disk = Storage::disk('gallery');
        $files = collect($disk->allFiles(dirname($media->getPathRelativeToRoot())))->map(fn (string $file) => basename($file))->sort()->values()->all();
        $dated = app(MediaPathGenerator::class)->datedBasePath($media);

        (require database_path('migrations/2026_12_06_100100_move_media_into_album_folders.php'))->down();

        expect($disk->exists($dated.'/beach.jpg'))->toBeTrue()
            ->and(collect($disk->allFiles($dated))->map(fn (string $file) => basename($file))->sort()->values()->all())->toBe($files)
            ->and($disk->directoryExists('albums/'.$album->id))->toBeFalse();
    });

    it('skips a media item whose files are gone', function () {
        $media = galleryPhoto(Album::factory()->create())->original();
        Storage::disk('gallery')->deleteDirectory(dirname($media->getPathRelativeToRoot()));

        expect(MediaFolders::moveToAlbumFolder($media, $media->model->album_id))->toBe(0);

        (require database_path('migrations/2026_12_06_100100_move_media_into_album_folders.php'))->up();

        expect(Storage::disk('gallery')->allFiles())->toBe([]);
    });

    it('never overwrites a file that is already in the album folder, and leaves the old one where it was', function () {
        $album = Album::factory()->create();
        $media = galleryPhoto($album, name: 'beach.jpg', width: 800, height: 600)->original();
        $disk = Storage::disk('gallery');
        $current = $disk->get($media->getPathRelativeToRoot());
        $dated = moveToDatedLayout($media);
        $disk->put($media->getPathRelativeToRoot(), 'already there');

        $moved = MediaFolders::moveToAlbumFolder($media, $album->id);

        expect($moved)->toBeGreaterThan(0)
            ->and($disk->get($media->getPathRelativeToRoot()))->toBe('already there')
            ->and($disk->get($dated.'/beach.jpg'))->toBe($current)
            ->and($disk->exists($media->getPathRelativeToRoot('thumb')))->toBeTrue();
    });

    it('does not touch the folders of other photos when its old folder is also the year folder', function () {
        $album = Album::factory()->create();
        $neighbour = galleryPhoto($album, name: 'lake.jpg')->original();
        $media = galleryPhoto($album, name: 'beach.jpg')->original();
        $disk = Storage::disk('gallery');
        $neighbourFiles = $disk->allFiles(dirname($neighbour->getPathRelativeToRoot()));
        $datedNeighbour = galleryPhoto($album, name: 'dated.jpg')->original();
        moveToDatedLayout($datedNeighbour);
        $datedFiles = $disk->allFiles('2026/01');

        // The media item whose id is the year: its old folder `2026/` also holds every month folder of 2026.
        $oldBase = dirname($media->getPathRelativeToRoot());
        Media::whereKey($media->id)->update(['id' => 2026]);
        $media = Media::findOrFail(2026);
        foreach ($disk->allFiles($oldBase) as $file) {
            $disk->move($file, '2026'.substr($file, strlen($oldBase)));
        }

        expect(MediaFolders::moveToAlbumFolder($media, $album->id))->toBeGreaterThan(0)
            ->and($media->getPathRelativeToRoot())->toBe('albums/'.$album->id.'/2026/beach.jpg')
            ->and($disk->exists('albums/'.$album->id.'/2026/beach.jpg'))->toBeTrue()
            ->and($disk->exists('2026/beach.jpg'))->toBeFalse()
            ->and($disk->allFiles(dirname($neighbour->getPathRelativeToRoot())))->toBe($neighbourFiles)
            ->and($disk->allFiles('2026/01'))->toBe($datedFiles);
    });
});

<?php

use App\Models\Album;
use App\Models\Photo;
use App\Models\Pivots\AlbumPhoto;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->freezeTime();
    // Listeners of these tests run after the model's own.
    new AlbumPhoto;
});

describe('adding photos', function () {
    it('gives the same links, covers and events as adding them one by one', function (int $seed) {
        ['albums' => $albums, 'photos' => $photos, 'random' => $random] = randomGallery($seed);
        mt_srand($seed + 1000);
        $album = $albums[$random(0, 5)];
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        shuffle($ids);
        $ids = array_slice($ids, 0, $random(0, count($ids)));
        mt_srand();

        $oneByOne = outcomeOf(fn () => addPhotosOneByOne($album->fresh() ?? $album, $ids));

        expect(outcomeOf(fn () => $album->addPhotos($ids)))->toEqual($oneByOne);
    })->with(range(1, 12));

    it('gives the same result when adding one of them fails', function (int $seed, bool $refused) {
        ['albums' => $albums, 'photos' => $photos] = randomGallery($seed);
        $ids = array_map(fn (Photo $photo) => $photo->id, $photos);
        $album = Album::factory()->create();
        AlbumPhoto::creating(function (AlbumPhoto $link) use ($ids, $refused) {
            if ((int) $link->photo_id === $ids[5]) {
                return $refused ? false : throw new RuntimeException('Disk full');
            }
        });

        $oneByOne = outcomeOf(fn () => addPhotosOneByOne($album, $ids));

        expect($oneByOne['exception'])->toBe($refused ? null : RuntimeException::class)
            ->and(outcomeOf(fn () => $album->addPhotos($ids)))->toEqual($oneByOne);
    })->with(range(1, 4))->with(['refused' => true, 'exception' => false]);

    it('gives the same result when a listener keeps a photo in "Unsorted uploads"', function (int $seed, bool $refused) {
        ['albums' => $albums, 'photos' => $photos] = randomGallery($seed);
        $ids = array_map(fn (Photo $photo) => $photo->id, $photos);
        $album = Album::factory()->create();
        AlbumPhoto::deleting(function (AlbumPhoto $link) use ($ids, $refused) {
            if ((int) $link->photo_id === $ids[3]) {
                return $refused ? false : throw new RuntimeException('Kept');
            }
        });

        $oneByOne = outcomeOf(fn () => addPhotosOneByOne($album, $ids));

        expect(outcomeOf(fn () => $album->addPhotos($ids)))->toEqual($oneByOne);
    })->with(range(1, 4))->with(['refused' => true, 'exception' => false]);

    it('gives the same result when a listener moves photos itself', function (int $seed, Closure $listener) {
        ['albums' => $albums, 'photos' => $photos] = randomGallery($seed);
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        $album = Album::factory()->create();
        $listens = true;
        AlbumPhoto::created(function (AlbumPhoto $link) use ($album, $albums, $ids, $listener, &$listens) {
            if ($listens && (int) $link->album_id === $album->id && array_search((int) $link->photo_id, $ids, true) % 2 === 0) {
                $listens = false;
                $listener($album, $albums[3], (int) $link->photo_id, $ids);
                $listens = true;
            }
        });

        $oneByOne = outcomeOf(fn () => addPhotosOneByOne($album, $ids));

        expect(withoutPassingCovers(outcomeOf(fn () => $album->addPhotos($ids))))->toEqual(withoutPassingCovers($oneByOne));
    })->with(range(1, 3))->with([
        'takes it out again' => fn (Album $album, Album $inbox, int $id) => $album->photos()->detach($id),
        'trashes it' => fn (Album $album, Album $inbox, int $id) => Photo::find($id)->delete(),
        'clears the cover' => fn (Album $album) => Album::find($album->id)->update(['cover_photo_id' => null]),
        'puts all of them into "Unsorted uploads"' => fn (Album $album, Album $inbox, int $id, array $ids) => addPhotosOneByOne($inbox, $ids),
        'puts all of them into another album' => fn (Album $album, Album $inbox, int $id, array $ids) => Album::factory()->create(['owner_id' => $album->owner_id, 'title' => 'Copy', 'slug' => 'copy-'.$id, 'description' => null])->addPhotos($ids),
    ]);

    it('gives the same result when a listener takes photos out of "Unsorted uploads" first', function (int $seed) {
        ['albums' => $albums, 'photos' => $photos] = randomGallery($seed);
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        $album = Album::factory()->create();
        AlbumPhoto::creating(fn (AlbumPhoto $link) => $albums[3]->photos()->detach($ids));

        $oneByOne = outcomeOf(fn () => addPhotosOneByOne($album, $ids));

        expect(outcomeOf(fn () => $album->addPhotos($ids)))->toEqual($oneByOne);
    })->with(range(1, 3));

    it('appends in the order given, ignores photos already there and takes the first one as the cover', function () {
        [$a, $b, $c, $d] = Photo::factory()->count(4)->create()->modelKeys();
        $album = Album::factory()->create();
        $album->addPhotos([$b]);
        DB::table('albums')->update(['cover_photo_id' => null]);

        $album->addPhotos([$d, $b, $a, $c]);

        expect(DB::table('album_photo')->orderBy('sort_order')->pluck('sort_order', 'photo_id')->all())->toBe([$b => 1, $d => 2, $a => 3, $c => 4])
            ->and($album->fresh()->cover_photo_id)->toBe($d);
    });

    it('finds a cover when another request takes the new one out meanwhile', function () {
        $photos = Photo::factory()->count(4)->create();
        $album = Album::factory()->create();
        AlbumPhoto::created(function (AlbumPhoto $link) use ($album, $photos) {
            if ((int) $link->photo_id === $photos[1]->id) {
                DB::table('album_photo')->where('photo_id', $photos[0]->id)->delete();
                DB::table('albums')->where('id', $album->id)->update(['cover_photo_id' => null]);
            }
        });

        $album->addPhotos($photos->modelKeys());

        expect($album->photos()->whereKey($album->fresh()->cover_photo_id)->exists())->toBeTrue();
    });

    it('refuses the same new photo twice', function () {
        $photo = Photo::factory()->create();
        $album = Album::factory()->create();

        expect(fn () => $album->addPhotos([$photo->id, $photo->id]))->toThrow(UniqueConstraintViolationException::class)
            ->and($album->photos()->pluck('photos.id')->all())->toBe([$photo->id])
            ->and($album->fresh()->cover_photo_id)->toBe($photo->id);
    });

    it('takes photos out of "Unsorted uploads", whose cover moves on to what stays there', function () {
        $inbox = Album::inbox(User::factory()->create());
        $photos = Photo::factory()->count(4)->inAlbum($inbox)->create();
        $album = Album::factory()->create();

        $album->addPhotos($photos->take(3)->modelKeys());

        expect($inbox->photos()->pluck('photos.id')->all())->toBe([$photos[3]->id])
            ->and($inbox->fresh()->cover_photo_id)->toBe($photos[3]->id);

        $album->addPhotos([$photos[3]->id, Photo::factory()->create()->id]);

        expect($inbox->photos()->count())->toBe(0)
            ->and($inbox->fresh()->cover_photo_id)->toBeNull();
    });
});

describe('removing photos', function () {
    it('gives the same links, covers, entries and counts as removing them one by one', function (int $seed, bool $moveLastCopies) {
        ['albums' => $albums, 'photos' => $photos, 'random' => $random] = randomGallery($seed);
        $this->actingAs(User::factory()->create());
        mt_srand($seed + 2000);
        $album = $albums[$random(0, 5)];
        shuffle($photos);
        $ids = array_map(fn (Photo $photo) => $photo->id, array_slice($photos, 0, $random(0, 8)));
        mt_srand();
        $selected = fn () => Photo::withTrashed()->whereKey($ids)->get();

        $oneByOne = outcomeOf(fn () => removePhotosOneByOne($album, $selected(), $moveLastCopies));

        expect(outcomeOf(fn () => $album->removePhotos($selected(), $moveLastCopies)))->toEqual($oneByOne);
    })->with(range(1, 8))->with(['keeping last copies' => false, 'moving last copies' => true]);

    it('gives the same result when removing one of them fails', function (int $seed, bool $refused) {
        ['photos' => $photos] = randomGallery($seed);
        $album = Album::factory()->create();
        $other = Album::factory()->create();
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        addPhotosOneByOne($album, $ids);
        addPhotosOneByOne($other, $ids);
        AlbumPhoto::deleting(function (AlbumPhoto $link) use ($ids, $refused) {
            if ((int) $link->photo_id === $ids[2]) {
                return $refused ? false : throw new RuntimeException('Kept');
            }
        });
        $selected = fn () => Photo::query()->whereKey($ids)->get();

        $oneByOne = outcomeOf(fn () => removePhotosOneByOne($album, $selected(), false));
        $together = outcomeOf(fn () => $album->removePhotos($selected()));

        expect($oneByOne['exception'])->toBe($refused ? null : RuntimeException::class)
            ->and($together)->toEqual($oneByOne);
    })->with(range(1, 4))->with(['refused' => true, 'exception' => false]);

    it('gives the same result when a listener changes the album itself', function (int $seed, Closure $listener) {
        ['photos' => $photos] = randomGallery($seed);
        $album = Album::factory()->create();
        $other = Album::factory()->create();
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        addPhotosOneByOne($album, $ids);
        addPhotosOneByOne($other, $ids);
        $leaving = array_slice($ids, 0, -1);
        $listens = true;
        AlbumPhoto::deleted(function (AlbumPhoto $link) use ($album, $ids, $listener, &$listens) {
            if ($listens && (int) $link->album_id === $album->id && array_search((int) $link->photo_id, $ids, true) % 2 === 0) {
                $listens = false;
                $listener($album, (int) $link->photo_id, $ids);
                $listens = true;
            }
        });
        $selected = fn () => Photo::query()->whereKey($leaving)->get();

        $oneByOne = outcomeOf(fn () => removePhotosOneByOne($album, $selected(), false));

        expect(withoutPassingCovers(outcomeOf(fn () => $album->removePhotos($selected()))))->toEqual(withoutPassingCovers($oneByOne));
    })->with(range(1, 2))->with([
        'puts it back' => fn (Album $album, int $id) => addPhotosOneByOne($album, [$id]),
        'trashes one that stays' => fn (Album $album, int $id, array $ids) => Photo::find(end($ids))?->delete(),
        'picks another cover' => fn (Album $album, int $id, array $ids) => $id < $ids[3] && Album::find($album->id)->update(['cover_photo_id' => $ids[3]]),
        'clears the cover' => fn (Album $album) => Album::find($album->id)->update(['cover_photo_id' => null]),
        'takes the rest out too' => fn (Album $album, int $id, array $ids) => $album->photos()->detach(array_slice($ids, 4)),
        'adds other photos' => fn (Album $album) => $album->addPhotos(Photo::query()->orderByDesc('id')->limit(3)->pluck('id')->all()),
    ]);

    it('never shows a listener a cover that has left the album', function () {
        $album = Album::factory()->create();
        $photos = Photo::factory()->count(6)->inAlbum($album)->create();
        Album::factory()->create()->addPhotos($photos->modelKeys());
        $covers = [];
        AlbumPhoto::deleted(function () use ($album, &$covers) {
            $cover = $album->fresh()->cover_photo_id;
            $covers[] = $cover === null || $album->photos()->whereKey($cover)->exists();
        });

        $album->removePhotos(Photo::query()->whereKey($photos->take(4)->modelKeys())->get());

        expect($covers)->toBe([true, true, true, true])
            ->and($album->fresh()->cover_photo_id)->toBe($photos[4]->id);
    });

    it('passes on a cover another request chose meanwhile', function () {
        $album = Album::factory()->create();
        $photos = Photo::factory()->count(5)->inAlbum($album)->create();
        Album::factory()->create()->addPhotos($photos->modelKeys());
        $first = true;
        AlbumPhoto::deleted(function (AlbumPhoto $link) use ($album, $photos, &$first) {
            if ($first) {
                $first = false;
                DB::table('albums')->where('id', $album->id)->update(['cover_photo_id' => $photos[3]->id]);
            }
        });

        $album->removePhotos(Photo::query()->whereKey($photos->take(4)->modelKeys())->get());

        expect($album->fresh()->cover_photo_id)->toBe($photos[4]->id);
    });

    it('keeps a cover another request chose meanwhile', function () {
        $album = Album::factory()->create();
        $photos = Photo::factory()->count(5)->inAlbum($album)->create();
        Album::factory()->create()->addPhotos($photos->modelKeys());
        $album->fresh()->update(['cover_photo_id' => $photos[2]->id]);
        $first = true;
        AlbumPhoto::deleted(function () use ($album, $photos, &$first) {
            if ($first) {
                $first = false;
                DB::table('albums')->where('id', $album->id)->update(['cover_photo_id' => $photos[4]->id]);
            }
        });

        $album->removePhotos(Photo::query()->whereKey($photos->take(3)->modelKeys())->get());

        expect($album->fresh()->cover_photo_id)->toBe($photos[4]->id);
    });

    it('leaves the album without a cover when its last photo goes', function () {
        $album = Album::factory()->create();
        $photos = Photo::factory()->count(3)->inAlbum($album)->create();
        Album::factory()->create()->addPhotos($photos->modelKeys());

        $album->removePhotos($photos);

        expect($album->fresh()->cover_photo_id)->toBeNull();
    });
});

describe('queries', function () {
    it('costs one for each photo added to an album, and one more for leaving "Unsorted uploads"', function () {
        $inbox = Album::inbox(User::factory()->create());
        $adding = fn (?Album $from) => function (int $count) use ($from): Closure {
            $album = Album::factory()->create();
            $ids = ($from ? Photo::factory()->inAlbum($from) : Photo::factory())->count($count)->create()->modelKeys();

            return fn () => $album->addPhotos($ids);
        };

        expect(queriesPerItem($adding(null)))->toEqual(1)
            ->and(queriesPerItem($adding($inbox)))->toEqual(2);
    });

    it('costs one for each photo removed, also when the cover is among them', function (bool $moveLastCopies) {
        $perPhoto = queriesPerItem(function (int $count) use ($moveLastCopies): Closure {
            $album = Album::factory()->create();
            $photos = Photo::factory()->count($count)->inAlbum($album)->create();
            $moveLastCopies || Album::factory()->create()->addPhotos($photos->modelKeys());
            expect($album->fresh()->cover_photo_id)->toBe($photos[0]->id);

            return fn () => $album->removePhotos(Photo::query()->whereKey($photos->modelKeys())->get(), $moveLastCopies);
        });

        // A last copy is added to "Unsorted uploads" first.
        expect($perPhoto)->toEqual($moveLastCopies ? 2 : 1);
    })->with(['in another album' => false, 'last copies' => true]);
});

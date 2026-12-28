<?php

use App\Enums\PhotoOrder;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Pivots\CollectionPhoto;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->freezeTime();
    // Listeners of these tests run after the model's own.
    new CollectionPhoto;
});

describe('adding photos', function () {
    it('gives the same owners, links, covers and events as adding them one by one', function (int $seed, string $target) {
        ['albums' => $albums, 'collections' => $collections, 'photos' => $photos, 'random' => $random] = randomGallery($seed);
        mt_srand($seed + 1000);
        $album = $target === 'album' ? $albums[$random(0, 5)] : $collections[$random(0, 1)];
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        shuffle($ids);
        $ids = array_slice($ids, 0, $random(0, count($ids)));
        mt_srand();

        $oneByOne = outcomeOf(fn () => addPhotosOneByOne($album->fresh() ?? $album, $ids));

        expect(outcomeOf(fn () => $album->addPhotos($ids)))->toEqual($oneByOne);
    })->with(range(1, 12))->with(['to an album' => 'album', 'to a collection' => 'collection']);

    it('gives the same result when adding one of them to a collection fails', function (int $seed, bool $refused) {
        ['photos' => $photos] = randomGallery($seed);
        $ids = array_map(fn (Photo $photo) => $photo->id, $photos);
        $collection = Album::factory()->collection()->create();
        CollectionPhoto::creating(function (CollectionPhoto $link) use ($ids, $refused) {
            if ((int) $link->photo_id === $ids[5]) {
                return $refused ? false : throw new RuntimeException('Disk full');
            }
        });

        $oneByOne = outcomeOf(fn () => addPhotosOneByOne($collection, $ids));

        expect($oneByOne['exception'])->toBe($refused ? null : RuntimeException::class)
            ->and(outcomeOf(fn () => $collection->addPhotos($ids)))->toEqual($oneByOne);
    })->with(range(1, 4))->with(['refused' => true, 'exception' => false]);

    it('gives the same result when a listener changes the collection itself', function (int $seed, Closure $listener) {
        ['collections' => $collections, 'photos' => $photos] = randomGallery($seed);
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        $collection = Album::factory()->collection()->create();
        $listens = true;
        CollectionPhoto::created(function (CollectionPhoto $link) use ($collection, $ids, $listener, &$listens) {
            if ($listens && (int) $link->album_id === $collection->id && array_search((int) $link->photo_id, $ids, true) % 2 === 0) {
                $listens = false;
                $listener($collection, (int) $link->photo_id, $ids);
                $listens = true;
            }
        });

        $oneByOne = outcomeOf(fn () => addPhotosOneByOne($collection, $ids));

        expect(withoutPassingCovers(outcomeOf(fn () => $collection->addPhotos($ids))))->toEqual(withoutPassingCovers($oneByOne));
    })->with(range(1, 3))->with([
        'takes it out again' => fn (Album $collection, int $id) => $collection->photos()->detach($id),
        'trashes it' => fn (Album $collection, int $id) => Photo::find($id)->delete(),
        'clears the cover' => fn (Album $collection) => Album::find($collection->id)->update(['cover_photo_id' => null]),
        'puts all of them into another collection' => fn (Album $collection, int $id, array $ids) => addPhotosOneByOne(Album::factory()->collection()->create(['owner_id' => $collection->owner_id, 'title' => 'Copy', 'slug' => 'copy-'.$id, 'description' => null]), $ids),
    ]);

    it('appends to a collection in the order given, ignores photos already there and takes the first one as the cover', function () {
        [$a, $b, $c, $d] = Photo::factory()->count(4)->create()->modelKeys();
        $collection = Album::factory()->collection()->create();
        $collection->addPhotos([$b]);
        DB::table('albums')->update(['cover_photo_id' => null]);

        $collection->addPhotos([$d, $b, $a, $c]);

        expect(DB::table('collection_photo')->orderBy('sort_order')->pluck('sort_order', 'photo_id')->all())->toBe([$b => 1, $d => 2, $a => 3, $c => 4])
            ->and($collection->fresh()->cover_photo_id)->toBe($d)
            ->and(Photo::query()->whereKey([$a, $b, $c, $d])->where('album_id', $collection->id)->exists())->toBeFalse();
    });

    it('moves photos into an album at the end, in the order given, leaving those already there where they are', function () {
        $album = Album::factory()->create();
        $first = Photo::factory()->inAlbum($album)->create(['sort_order' => 1]);
        [$a, $b] = Photo::factory()->count(2)->create()->modelKeys();

        $album->addPhotos([$b, $first->id, $a]);

        expect($album->photos()->reorder()->orderBy('photos.sort_order')->pluck('photos.id')->all())->toBe([$first->id, $b, $a])
            ->and(Photo::query()->whereKey([$a, $b])->pluck('sort_order', 'id')->all())->toBe([$a => 3, $b => 2])
            ->and($album->fresh()->cover_photo_id)->toBe($first->id);
    });

    it('takes the first photo moved into an album without a cover as its cover, and gives the album it left a new one', function () {
        $from = Album::factory()->create();
        [$first, $second] = Photo::factory()->count(2)->inAlbum($from)->create();
        $album = Album::factory()->create();

        $album->addPhotos([$first->id]);

        expect($album->fresh()->cover_photo_id)->toBe($first->id)
            ->and($from->fresh()->cover_photo_id)->toBe($second->id);
    });

    it('gives an empty album without a cover the one the first photo to arrive would get, whatever its photo order', function (bool $firstInTrash) {
        $from = Album::factory()->create();
        [$b, $a, $c] = collect(['B', 'A', 'C'])->map(fn (string $title) => Photo::factory()->inAlbum($from)->create(['title' => $title]))->all();
        if ($firstInTrash) {
            $b->delete();
        }
        $album = Album::factory()->create(['photo_order' => PhotoOrder::TitleAsc, 'cover_photo_id' => null]);

        $album->addPhotos([$b->id, $c->id, $a->id]);

        expect($album->fresh()->cover_photo_id)->toBe($firstInTrash ? $c->id : $b->id);
    })->with(['first one is shown' => false, 'first one is in the trash' => true]);

    it('finds a cover for a collection when another request takes the new one out meanwhile', function () {
        $photos = Photo::factory()->count(4)->create();
        $collection = Album::factory()->collection()->create();
        CollectionPhoto::created(function (CollectionPhoto $link) use ($collection, $photos) {
            if ((int) $link->photo_id === $photos[1]->id) {
                DB::table('collection_photo')->where('photo_id', $photos[0]->id)->delete();
                DB::table('albums')->where('id', $collection->id)->update(['cover_photo_id' => null]);
            }
        });

        $collection->addPhotos($photos->modelKeys());

        expect($collection->photos()->whereKey($collection->fresh()->cover_photo_id)->exists())->toBeTrue();
    });

    it('refuses the same new photo twice in a collection, but moves it into an album once', function () {
        $photo = Photo::factory()->create();
        $collection = Album::factory()->collection()->create();
        $album = Album::factory()->create();

        expect(fn () => $collection->addPhotos([$photo->id, $photo->id]))->toThrow(UniqueConstraintViolationException::class)
            ->and($collection->photos()->pluck('photos.id')->all())->toBe([$photo->id])
            ->and($collection->fresh()->cover_photo_id)->toBe($photo->id);

        $album->addPhotos([$photo->id, $photo->id]);

        expect($album->photos()->pluck('photos.id')->all())->toBe([$photo->id]);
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
    it('gives the same links, owners, covers, entries and counts as removing them one by one', function (int $seed, string $target) {
        ['albums' => $albums, 'collections' => $collections, 'photos' => $photos, 'random' => $random] = randomGallery($seed);
        $this->actingAs(User::factory()->create());
        mt_srand($seed + 2000);
        $album = $target === 'album' ? $albums[$random(0, 2)] : $collections[$random(0, 1)];
        shuffle($photos);
        $ids = array_map(fn (Photo $photo) => $photo->id, array_slice($photos, 0, $random(0, 8)));
        mt_srand();
        $selected = fn () => Photo::withTrashed()->whereKey($ids)->get();

        $oneByOne = outcomeOf(fn () => removePhotosOneByOne($album, $selected()));

        expect(outcomeOf(fn () => $album->removePhotos($selected())))->toEqual($oneByOne);
    })->with(range(1, 8))->with(['from an album' => 'album', 'from a collection' => 'collection']);

    it('gives the same result when letting go of one of them fails', function (int $seed, bool $refused) {
        ['photos' => $photos] = randomGallery($seed);
        $collection = Album::factory()->collection()->create();
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        addPhotosOneByOne($collection, $ids);
        CollectionPhoto::deleting(function (CollectionPhoto $link) use ($ids, $refused) {
            if ((int) $link->photo_id === $ids[2]) {
                return $refused ? false : throw new RuntimeException('Kept');
            }
        });
        $selected = fn () => Photo::query()->whereKey($ids)->get();

        $oneByOne = outcomeOf(fn () => removePhotosOneByOne($collection, $selected()));
        $together = outcomeOf(fn () => $collection->removePhotos($selected()));

        expect($oneByOne['exception'])->toBe($refused ? null : RuntimeException::class)
            ->and($together)->toEqual($oneByOne);
    })->with(range(1, 4))->with(['refused' => true, 'exception' => false]);

    it('gives the same result when a listener changes the collection itself', function (int $seed, Closure $listener) {
        ['photos' => $photos] = randomGallery($seed);
        $collection = Album::factory()->collection()->create();
        $ids = collect($photos)->reject(fn (Photo $photo) => $photo->trashed())->pluck('id')->all();
        addPhotosOneByOne($collection, $ids);
        $leaving = array_slice($ids, 0, -1);
        $listens = true;
        CollectionPhoto::deleted(function (CollectionPhoto $link) use ($collection, $ids, $listener, &$listens) {
            if ($listens && (int) $link->album_id === $collection->id && array_search((int) $link->photo_id, $ids, true) % 2 === 0) {
                $listens = false;
                $listener($collection, (int) $link->photo_id, $ids);
                $listens = true;
            }
        });
        $selected = fn () => Photo::query()->whereKey($leaving)->get();

        $oneByOne = outcomeOf(fn () => removePhotosOneByOne($collection, $selected()));

        expect(withoutPassingCovers(outcomeOf(fn () => $collection->removePhotos($selected()))))->toEqual(withoutPassingCovers($oneByOne));
    })->with(range(1, 2))->with([
        'puts it back' => fn (Album $collection, int $id) => addPhotosOneByOne($collection, [$id]),
        'trashes one that stays' => fn (Album $collection, int $id, array $ids) => Photo::find(end($ids))?->delete(),
        'picks another cover' => fn (Album $collection, int $id, array $ids) => $id < $ids[3] && Album::find($collection->id)->update(['cover_photo_id' => $ids[3]]),
        'clears the cover' => fn (Album $collection) => Album::find($collection->id)->update(['cover_photo_id' => null]),
        'takes the rest out too' => fn (Album $collection, int $id, array $ids) => $collection->photos()->detach(array_slice($ids, 4)),
        'adds other photos' => fn (Album $collection) => $collection->addPhotos(Photo::query()->orderByDesc('id')->limit(3)->pluck('id')->all()),
    ]);

    it('never shows a listener a cover that has left the collection', function () {
        $collection = Album::factory()->collection()->create();
        $photos = Photo::factory()->count(6)->create();
        $collection->addPhotos($photos->modelKeys());
        $covers = [];
        CollectionPhoto::deleted(function () use ($collection, &$covers) {
            $cover = $collection->fresh()->cover_photo_id;
            $covers[] = $cover === null || $collection->photos()->whereKey($cover)->exists();
        });

        $collection->removePhotos(Photo::query()->whereKey($photos->take(4)->modelKeys())->get());

        expect($covers)->toBe([true, true, true, true])
            ->and($collection->fresh()->cover_photo_id)->toBe($photos[4]->id);
    });

    it('passes on a collection cover another request chose meanwhile', function () {
        $collection = Album::factory()->collection()->create();
        $photos = Photo::factory()->count(5)->create();
        $collection->addPhotos($photos->modelKeys());
        $first = true;
        CollectionPhoto::deleted(function () use ($collection, $photos, &$first) {
            if ($first) {
                $first = false;
                DB::table('albums')->where('id', $collection->id)->update(['cover_photo_id' => $photos[3]->id]);
            }
        });

        $collection->removePhotos(Photo::query()->whereKey($photos->take(4)->modelKeys())->get());

        expect($collection->fresh()->cover_photo_id)->toBe($photos[4]->id);
    });

    it('keeps a collection cover another request chose meanwhile', function () {
        $collection = Album::factory()->collection()->create();
        $photos = Photo::factory()->count(5)->create();
        $collection->addPhotos($photos->modelKeys());
        $collection->fresh()->update(['cover_photo_id' => $photos[2]->id]);
        $first = true;
        CollectionPhoto::deleted(function () use ($collection, $photos, &$first) {
            if ($first) {
                $first = false;
                DB::table('albums')->where('id', $collection->id)->update(['cover_photo_id' => $photos[4]->id]);
            }
        });

        $collection->removePhotos(Photo::query()->whereKey($photos->take(3)->modelKeys())->get());

        expect($collection->fresh()->cover_photo_id)->toBe($photos[4]->id);
    });

    it('leaves a collection without a cover when its last photo goes, and the photos where they are', function () {
        $collection = Album::factory()->collection()->create();
        $photos = Photo::factory()->count(3)->create();
        $collection->addPhotos($photos->modelKeys());

        $collection->removePhotos($photos);

        expect($collection->fresh()->cover_photo_id)->toBeNull()
            ->and(Photo::query()->whereKey($photos->modelKeys())->whereIn('album_id', $photos->pluck('album_id'))->count())->toBe(3);
    });

    it('takes only the photos a collection shows out of it, not those in the trash', function () {
        $collection = Album::factory()->collection()->create();
        [$shown, $trashed] = Photo::factory()->count(2)->create()->all();
        $collection->addPhotos([$shown->id, $trashed->id]);
        $trashed->delete();

        $result = $collection->removePhotos(Photo::withTrashed()->whereKey([$shown->id, $trashed->id])->get());

        expect($result)->toBe(['removed' => 1, 'kept' => 0])
            ->and(DB::table('collection_photo')->where('album_id', $collection->id)->pluck('photo_id')->all())->toBe([$trashed->id]);
    });

    it('moves photos taken out of an album to the "Unsorted uploads" of their uploader, and passes on the cover', function () {
        $uploader = User::factory()->create();
        $album = Album::factory()->create();
        $photos = Photo::factory()->count(3)->inAlbum($album)->create(['uploader_id' => $uploader->id]);

        $result = $album->removePhotos($photos->take(2));

        expect($result)->toBe(['removed' => 2, 'kept' => 0])
            ->and(Album::inbox($uploader)->photos()->pluck('photos.id')->all())->toBe($photos->take(2)->modelKeys())
            ->and($album->photos()->pluck('photos.id')->all())->toBe([$photos[2]->id])
            ->and($album->fresh()->cover_photo_id)->toBe($photos[2]->id);

        $album->removePhotos($photos->skip(2));

        expect($album->fresh()->cover_photo_id)->toBeNull();
    });

    it('keeps photos in an album when there is nobody whose inbox could take them', function () {
        $album = Album::factory()->create(['owner_id' => null]);
        $photo = Photo::factory()->inAlbum($album)->create(['uploader_id' => null]);

        expect($album->removePhotos(Photo::query()->whereKey($photo->id)->get()))->toBe(['removed' => 0, 'kept' => 1])
            ->and($photo->fresh()->album_id)->toBe($album->id);
    });
});

describe('queries', function () {
    it('costs one for each photo moved into an album', function () {
        $perPhoto = queriesPerItem(function (int $count): Closure {
            $album = Album::factory()->create();
            $ids = Photo::factory()->inAlbum(Album::factory()->create())->count($count)->create()->modelKeys();

            return fn () => $album->addPhotos($ids);
        });

        expect($perPhoto)->toEqual(1);
    });

    it('costs a few for each photo added to a collection', function () {
        $perPhoto = queriesPerItem(function (int $count): Closure {
            $collection = Album::factory()->collection()->create();
            $ids = Photo::factory()->count($count)->create()->modelKeys();

            return fn () => $collection->addPhotos($ids);
        });

        expect($perPhoto)->toEqual(2);
    });

    it('costs one for each photo removed from an album, also when the cover is among them', function () {
        $perPhoto = queriesPerItem(function (int $count): Closure {
            $album = Album::factory()->create();
            $photos = Photo::factory()->count($count)->inAlbum($album)->create(['uploader_id' => $album->owner_id]);
            expect($album->fresh()->cover_photo_id)->toBe($photos[0]->id);

            return fn () => $album->removePhotos(Photo::query()->whereKey($photos->modelKeys())->get());
        });

        expect($perPhoto)->toEqual(1);
    });
});

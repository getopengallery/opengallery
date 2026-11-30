<?php

namespace App\Models\Pivots;

use App\Models\Album;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Adds or removes many photos of an album at once. Every link is still saved
 * or deleted as a model of its own, so its events (activity log, plugins) are
 * the same as one by one. What AlbumPhoto's hooks look up for each link is
 * read once instead: the album, and which of the photos wait in "Unsorted
 * uploads". A removed cover goes straight to the first photo that stays, not
 * from one leaving photo to the next.
 *
 * Listeners may change albums and links meanwhile, also through another
 * batch, which then joins this one. Covers are only overwritten while they
 * are what this batch believes, and checked once more at the end, because
 * other requests change them too.
 */
class AlbumPhotoBatch
{
    private const CHUNK = 200;

    private static ?self $running = null;

    /** @var array<int, Album|null> album id => the album as it is now, not the caller's instance */
    private array $albums = [];

    /** @var array<int, array<int, true>> album id => ids of photos about to leave it */
    private array $leaving = [];

    /** @var array<int, array<int, true>> album id => ids of photos that left it */
    private array $left = [];

    /** @var array<int, true> ids of albums photos were added to */
    private array $added = [];

    /** @var array<int, int|null> album id => the cover chosen after its cover left */
    private array $passedOn = [];

    /** @var array<int, array<int, array<string, mixed>>> photo id => its links to "Unsorted uploads" by album id, for photos about to be added */
    private array $waiting = [];

    public static function running(): ?self
    {
        return self::$running;
    }

    /**
     * Attaches photos that are not in the album yet, numbered from $sortOrder.
     *
     * @param  list<int>  $photoIds
     */
    public static function attach(Album $album, array $photoIds, int $sortOrder): void
    {
        $attach = fn (int $photoId, int $index) => $album->photos()->attach($photoId, ['sort_order' => $sortOrder + $index]);

        // A single photo (every upload) has nothing to share.
        if (count($photoIds) <= 1) {
            array_map($attach, $photoIds, array_keys($photoIds));

            return;
        }

        self::run(function (self $batch) use ($album, $photoIds, $attach): void {
            foreach (array_chunk($photoIds, self::CHUNK, preserve_keys: true) as $chunk) {
                if ($album->system_album !== Album::INBOX) {
                    $batch->findWaiting($chunk);
                }

                foreach ($chunk as $index => $photoId) {
                    $attach($photoId, $index);
                }

                $batch->waiting = array_diff_key($batch->waiting, array_flip($chunk));
            }
        });
    }

    /** @param list<int> $photoIds */
    public static function detach(Album $album, array $photoIds): void
    {
        sort($photoIds);

        if (count($photoIds) <= 1) {
            if ($photoIds !== []) {
                $album->photos()->detach($photoIds);
            }

            return;
        }

        self::run(function (self $batch) use ($album, $photoIds): void {
            foreach (array_chunk($photoIds, self::CHUNK) as $chunk) {
                $batch->leaving[$album->id] = array_fill_keys($chunk, true) + ($batch->leaving[$album->id] ?? []);
                $album->photos()->detach($chunk);
            }
        });
    }

    /** The album was changed outside this batch (by a listener): read it again when it is needed. */
    public static function forget(Album $album): void
    {
        if (self::$running) {
            unset(self::$running->albums[$album->id]);
        }
    }

    /** @param Closure(self): void $work */
    private static function run(Closure $work): void
    {
        if (self::$running) {
            $work(self::$running);

            return;
        }

        $batch = self::$running = new self;

        try {
            $work($batch);
        } catch (Throwable $e) {
            rescue(fn () => $batch->settleCovers());

            throw $e;
        } finally {
            self::$running = null;
        }

        $batch->settleCovers();
    }

    /** A photo was added: it becomes the cover of an album without one, and leaves "Unsorted uploads". */
    public function linkCreated(AlbumPhoto $link): void
    {
        [$albumId, $photoId] = [(int) $link->album_id, (int) $link->photo_id];
        $this->added[$albumId] = true;
        $album = $this->album($albumId);

        if ($album && $album->cover_photo_id === null) {
            $this->changeCover($album, $photoId);
        }

        if (! $album || $album->system_album === Album::INBOX) {
            unset($this->waiting[$photoId]);

            return;
        }

        if (! isset($this->waiting[$photoId])) {
            $link->takePhotoOutOfInboxes();

            return;
        }

        foreach ($this->waiting[$photoId] as $inboxId => $row) {
            // A listener may have taken it out with another inbox's link.
            if (isset($this->waiting[$photoId][$inboxId])) {
                $this->album($inboxId)?->photos()->newExistingPivot($row)->delete();
            }
        }
    }

    /** A photo was removed: if it was the cover, the first photo that stays takes over. */
    public function linkDeleted(AlbumPhoto $link): void
    {
        [$albumId, $photoId] = [(int) $link->album_id, (int) $link->photo_id];
        unset($this->leaving[$albumId][$photoId]);
        $this->left[$albumId][$photoId] = true;

        if (isset($this->waiting[$photoId])) {
            unset($this->waiting[$photoId][$albumId]);
        }

        $album = $this->album($albumId);

        if ($album && $album->cover_photo_id === $photoId) {
            $next = $this->firstPhoto($album, [$photoId, ...array_keys($this->leaving[$albumId] ?? [])]);

            if ($this->changeCover($album, $next)) {
                $this->passedOn[$albumId] = $next;
            }
        }
    }

    /**
     * Reads which of these photos, about to be added to an album, wait in
     * "Unsorted uploads": the same links AlbumPhoto::takePhotoOutOfInboxes()
     * looks up for one photo.
     *
     * @param  array<int, int>  $photoIds
     */
    private function findWaiting(array $photoIds): void
    {
        $this->waiting = array_fill_keys($photoIds, []) + $this->waiting;

        $links = DB::table('album_photo')
            ->join('albums', 'albums.id', '=', 'album_photo.album_id')
            ->join('photos', 'photos.id', '=', 'album_photo.photo_id')
            ->where('albums.system_album', Album::INBOX)
            ->whereNull('photos.deleted_at')
            ->whereIntegerInRaw('album_photo.photo_id', $photoIds)
            ->orderBy('albums.id')
            ->get('album_photo.*');

        foreach ($links as $row) {
            $this->waiting[$row->photo_id][$row->album_id] = (array) $row;
            $this->leaving[$row->album_id][$row->photo_id] = true;
        }
    }

    private function album(int $id): ?Album
    {
        return $this->albums[$id] ??= Album::withTrashed()->find($id);
    }

    /** @param list<int> $exceptIds */
    private function firstPhoto(Album $album, array $exceptIds = []): ?int
    {
        return $album->photos()->whereIntegerNotInRaw('photos.id', $exceptIds)->value('photos.id');
    }

    /** Only while the cover is the one $album was read with; another request's choice is kept. */
    private function changeCover(Album $album, ?int $photoId): bool
    {
        if ($album->cover_photo_id === $photoId) {
            return true;
        }

        $changed = Album::withTrashed()->whereKey($album->id)
            ->where('cover_photo_id', $album->cover_photo_id)
            ->update(['cover_photo_id' => $photoId]) > 0;

        if ($changed) {
            $album->setAttribute('cover_photo_id', $photoId)->syncOriginalAttribute('cover_photo_id');
        } else {
            unset($this->albums[$album->id]);
        }

        return $changed;
    }

    /**
     * Covers that are not valid after all: another request chose a photo that
     * then left or removed the one chosen here, or the cover was passed on and
     * a photo that was to leave stayed (refused by a listener, or an exception
     * ended the batch).
     */
    private function settleCovers(): void
    {
        $albums = Album::withTrashed()->whereIntegerInRaw('id', array_keys($this->left + $this->added))->get();

        foreach ($albums as $album) {
            $cover = $album->cover_photo_id;
            $known = $this->albums[$album->id] ?? null;

            $invalid = $cover === null
                ? isset($this->added[$album->id]) && $known?->cover_photo_id !== null
                : isset($this->left[$album->id][$cover]) && ! $album->photos()->whereKey($cover)->exists();

            $passedTooFar = ! empty($this->leaving[$album->id])
                && array_key_exists($album->id, $this->passedOn)
                && $cover === $this->passedOn[$album->id];

            if ($invalid || $passedTooFar) {
                $this->changeCover($album, $this->firstPhoto($album));
            }
        }
    }
}

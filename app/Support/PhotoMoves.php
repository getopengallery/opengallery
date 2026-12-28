<?php

namespace App\Support;

use App\Models\Album;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Moves photos into another album: the files go to the folder of the new
 * album (MediaFolders) and `photos.album_id` follows, a chunk at a time. A
 * collection cannot own photos, so it is refused.
 *
 * Covers stay valid: an album that loses its cover photo passes it on, one
 * without a cover takes the first photo that arrives. No activity entry is
 * written; the caller logs the action once.
 */
class PhotoMoves
{
    private const CHUNK = 200;

    /**
     * @param  list<int>  $photoIds  trashed photos count; photos already in $album are skipped
     * @return int how many photos moved
     */
    public static function move(Album $album, array $photoIds): int
    {
        if ($album->isCollection()) {
            throw new InvalidArgumentException('A collection does not own photos; add them with addPhotos() on an album.');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $moved = 0;
        $first = null;
        $start = $next = (int) Photo::withTrashed()->where('album_id', $album->id)->max('sort_order');
        $leftCovers = [];

        foreach (array_chunk(array_values(array_unique($photoIds)), self::CHUNK) as $chunk) {
            // In the order given: that is the order they take in the album.
            $order = array_flip($chunk);
            $photos = Photo::withTrashed()->whereIntegerInRaw('id', $chunk)->where('album_id', '!=', $album->id)
                ->with('media')->get()->sortBy(fn (Photo $photo) => $order[$photo->id])->values();

            $done = [];

            try {
                foreach ($photos as $photo) {
                    foreach ($photo->media as $media) {
                        MediaFolders::moveToAlbumFolder($media, $album->id, $photo->album_id);
                    }

                    $done[] = $photo;
                }

                DB::transaction(function () use ($photos, $album, &$next) {
                    foreach ($photos as $photo) {
                        Photo::withTrashed()->whereKey($photo->id)->update(['album_id' => $album->id, 'sort_order' => ++$next]);
                    }
                });
            } catch (Throwable $e) {
                // The files go back where the database still says they are.
                foreach ($done as $photo) {
                    foreach ($photo->media as $media) {
                        rescue(fn () => MediaFolders::moveToAlbumFolder($media, $photo->album_id, $album->id));
                    }
                }

                throw $e;
            }

            // Inside a caller's transaction (deleting an album or an account), a later
            // rollback puts album_id back: the files must follow, or they cannot be found.
            if ($photos->isNotEmpty() && DB::transactionLevel() > 0) {
                DB::afterRollBack(fn () => $photos->each(fn (Photo $photo) => $photo->media->each(
                    fn ($media) => rescue(fn () => MediaFolders::moveToAlbumFolder($media, $photo->album_id, $album->id)),
                )));
            }

            foreach ($photos as $photo) {
                $leftCovers[$photo->album_id][] = $photo->id;
            }

            $first ??= $photos->first()?->id;

            $moved += $photos->count();
        }

        if ($moved === 0) {
            return 0;
        }

        foreach ($leftCovers as $albumId => $ids) {
            $former = Album::withTrashed()->find($albumId);

            if ($former && in_array($former->cover_photo_id, $ids, true)) {
                $former->releaseCover($former->cover_photo_id);
            }
        }

        if ($album->cover_photo_id === null || ! $album->photos()->whereKey($album->cover_photo_id)->exists()) {
            // As if moved one at a time: the first of the photos it had (up to $start) and the
            // first to arrive, or else the first arrival not in the trash.
            $album->updateQuietly(['cover_photo_id' => $album->photos()
                ->where(fn ($query) => $query->where('photos.sort_order', '<=', $start)->orWhere('photos.id', $first))->value('photos.id')
                ?? Photo::where('album_id', $album->id)->where('sort_order', '>', $start)->orderBy('sort_order')->value('id')]);
        }

        return $moved;
    }
}

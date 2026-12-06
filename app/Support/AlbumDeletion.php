<?php

namespace App\Support;

use App\Models\Album;
use App\Models\Page;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes albums and collections permanently. A collection only lets go of its
 * references. An album owns its photos, and the database refuses to delete an
 * album that still owns any, so:
 *
 *  - albums inside it move up to its parent (with their tree path);
 *  - uploads by its collaborators move to their own "Unsorted uploads";
 *  - its other photos move to the album owner's "Unsorted uploads" (or the
 *    deleting person's for albums without an owner), or are deleted permanently
 *    on request, except photos used on a page or shown in another collection.
 */
class AlbumDeletion
{
    /**
     * Photos (trash included) the given albums own. Collections own none.
     *
     * @param  list<int>  $albumIds
     * @return list<int>
     */
    public static function photosOwnedBy(array $albumIds): array
    {
        return Photo::withTrashed()->whereIn('album_id', $albumIds)->pluck('id')->all();
    }

    public static function forceDelete(Album $album, bool $deletePhotos, User $actor): void
    {
        DB::transaction(fn () => ActivityLog::batch(function () use ($album, $deletePhotos, $actor): void {
            // In a bulk deletion an earlier album may have changed this one's parent.
            $album->refresh();
            AlbumCollaboration::keepCollaboratorUploads([$album->id]);
            $owned = self::photosOwnedBy([$album->id]);

            Album::withTrashed()->where('parent_id', $album->id)->get()
                ->each(fn (Album $child) => $child->update(['parent_id' => $album->parent_id]));

            $keep = $owned;

            if ($deletePhotos) {
                $shown = DB::table('collection_photo')->whereIn('photo_id', $owned)->where('album_id', '!=', $album->id)->pluck('photo_id')->all();
                $keep = array_values(array_intersect($owned, [...Page::usedPhotoIds(), ...$shown]));
            }

            Photo::withTrashed()->whereKey(array_diff($owned, $keep))->get()->each->forceDelete();

            if ($keep !== []) {
                $inbox = Album::inbox($album->owner ?? $actor);
                $inbox = $inbox->is($album) ? Album::inbox($actor) : $inbox;
                $inbox->addPhotos($keep);
                ActivityLog::photosAdded($inbox, count($keep));
            }

            $album->forceDelete();
            AlbumPreviewImage::forget($album);
        }));
    }
}

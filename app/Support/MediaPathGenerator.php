<?php

namespace App\Support;

use App\Models\Photo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\DefaultPathGenerator;

/**
 * Stores each photo file in the folder of the album that owns it:
 * `{prefix}/albums/{album id}/{media id}/` with `conversions/` and
 * `responsive-images/` below it (for example `albums/12/135/beach.jpg`).
 *
 * The album id never changes except when the photo is moved to another album,
 * and then Photo::moveToAlbum() moves the files with it (MediaFolders). The
 * path is worked out again on every read and never stored, so it must not
 * depend on anything else that can be edited (title, slug, taken date).
 *
 * Files of media that belong to no photo (or to a photo whose album is not
 * known yet, while the albums migration has not run) stay in the dated layout
 * `{prefix}/{year}/{month}/{media id}/` of earlier versions, and before that in
 * `{prefix}/{media id}/`. MediaFolders moves them.
 */
class MediaPathGenerator extends DefaultPathGenerator
{
    protected function getBasePath(Media $media): string
    {
        $albumId = $this->albumIdOf($media);

        return $albumId !== null ? $this->albumBasePath($media, $albumId) : $this->datedBasePath($media);
    }

    /** `{prefix}/albums/{album id}/{media id}`, without a trailing slash. */
    public function albumBasePath(Media $media, int $albumId): string
    {
        return $this->withPrefix('albums/'.$albumId.'/'.$media->getKey());
    }

    /** The folder of the album itself, which holds the folders of its media. */
    public function albumFolder(int $albumId): string
    {
        return $this->withPrefix('albums/'.$albumId);
    }

    /** `{prefix}/{year}/{month}/{id}`; the flat `{prefix}/{id}` for a media item that was never saved. */
    public function datedBasePath(Media $media): string
    {
        if (! $media->created_at) {
            return $this->legacyBasePath($media);
        }

        return $this->withPrefix($media->created_at->format('Y/m').'/'.$media->getKey());
    }

    /** The folder media was stored in before the dated layout: `{prefix}/{id}`, without a trailing slash. */
    public function legacyBasePath(Media $media): string
    {
        return (string) parent::getBasePath($media);
    }

    /** The folder of the media item as it is now, without a trailing slash. */
    public function basePath(Media $media): string
    {
        return $this->getBasePath($media);
    }

    /** The album that owns the photo this media item belongs to, or null (not a photo, not found, albums not migrated yet). */
    public function albumIdOf(Media $media): ?int
    {
        if ($media->model_type !== Photo::class || ! $media->model_id) {
            return null;
        }

        try {
            $albumId = DB::table('photos')->where('id', $media->model_id)->value('album_id');
        } catch (QueryException) {
            return null;
        }

        return $albumId === null ? null : (int) $albumId;
    }

    private function withPrefix(string $folder): string
    {
        $prefix = (string) config('media-library.prefix', '');

        return $prefix !== '' ? $prefix.'/'.$folder : $folder;
    }
}

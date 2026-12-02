<?php

namespace App\Support;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\DefaultPathGenerator;

/**
 * Stores each media item in a folder of the year and month it was uploaded:
 * `{prefix}/{year}/{month}/{media id}/` with `conversions/` and
 * `responsive-images/` below it (for example `2026/12/135/beach.jpg`).
 *
 * The date is the media's `created_at`, which never changes; the path is
 * worked out again on every read and never stored, so it must not depend on
 * anything that can be edited (like the photo's `taken_at`). Files stored
 * before this layout are moved by MediaFolders::moveToDatedFolder().
 */
class MediaPathGenerator extends DefaultPathGenerator
{
    /** `{prefix}/{year}/{month}/{id}`; the old `{prefix}/{id}` for a media item that was never saved. */
    protected function getBasePath(Media $media): string
    {
        if (! $media->created_at) {
            return $this->legacyBasePath($media);
        }

        $folder = $media->created_at->format('Y/m').'/'.$media->getKey();
        $prefix = (string) config('media-library.prefix', '');

        return $prefix !== '' ? $prefix.'/'.$folder : $folder;
    }

    /** The folder media was stored in before the dated layout: `{prefix}/{id}`, without a trailing slash. */
    public function legacyBasePath(Media $media): string
    {
        return (string) parent::getBasePath($media);
    }

    /** The folder of the media item in the dated layout, without a trailing slash. */
    public function basePath(Media $media): string
    {
        return $this->getBasePath($media);
    }
}

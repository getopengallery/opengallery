<?php

namespace App\Support;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\FileRemover\DefaultFileRemover;

/**
 * The media library's own remover, which also removes the year and month
 * folders of the dated layout (MediaPathGenerator) once they are empty.
 */
class MediaFileRemover extends DefaultFileRemover
{
    public function removeAllFiles(Media $media): void
    {
        parent::removeAllFiles($media);

        MediaFolders::removeEmptyParents($media);
    }
}

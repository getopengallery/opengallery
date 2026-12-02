<?php

use App\Support\MediaFolders;
use Illuminate\Database\Migrations\Migration;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Photo files used to be stored in one folder per media item
 * (`{prefix}/{id}/`); they now live in a folder of the month they were
 * uploaded (`{prefix}/{year}/{month}/{id}/`, App\Support\MediaPathGenerator).
 * Moves every existing media folder there, a few hundred rows at a time.
 *
 * An update's backup covers the database only, so this must be safe to run
 * again after it stopped halfway: moved files are skipped
 * (MediaFolders::moveToDatedFolder()).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        /** @var class-string<Media> $model */
        $model = config('media-library.media_model', Media::class);

        $model::query()->lazyById(200)->each(fn (Media $media) => MediaFolders::moveToDatedFolder($media));
    }

    public function down(): void
    {
        // The media library looks for files in the dated folders only; moving them back would lose every photo.
    }
};

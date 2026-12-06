<?php

use App\Models\Photo;
use App\Support\MediaFolders;
use App\Support\MediaPathGenerator;
use Illuminate\Database\Migrations\Migration;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Photo files used to be stored in dated folders (`{prefix}/{year}/{month}/{id}/`);
 * they now live in the folder of the album that owns the photo
 * (`{prefix}/albums/{album id}/{id}/`, App\Support\MediaPathGenerator). Moves
 * every photo's files there, a few hundred rows at a time.
 *
 * An update's backup covers the database only, so this must be safe to run
 * again after it stopped halfway: moved files are skipped
 * (MediaFolders::moveToAlbumFolder()).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $generator = app(MediaPathGenerator::class);

        /** @var class-string<Media> $model */
        $model = config('media-library.media_model', Media::class);

        $model::query()->where('model_type', Photo::class)->lazyById(200)->each(function (Media $media) use ($generator) {
            $albumId = $generator->albumIdOf($media);

            if ($albumId !== null) {
                MediaFolders::moveToAlbumFolder($media, $albumId);
            }
        });
    }

    /** Back to the dated folders, where the earlier version (without photos.album_id) looks for them. */
    public function down(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $generator = app(MediaPathGenerator::class);

        /** @var class-string<Media> $model */
        $model = config('media-library.media_model', Media::class);

        $model::query()->where('model_type', Photo::class)->lazyById(200)->each(function (Media $media) use ($generator) {
            $albumId = $generator->albumIdOf($media);

            if ($albumId !== null) {
                MediaFolders::moveBackToDatedFolder($media, $albumId);
            }
        });
    }
};

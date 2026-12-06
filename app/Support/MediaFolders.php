<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Housekeeping for the album folder layout (MediaPathGenerator): moving files
 * into the folder of the album that owns the photo, from the dated and flat
 * layouts of earlier versions or from another album, and removing folders
 * that are left empty.
 */
class MediaFolders
{
    /** Folders below a media folder that the media library writes into. */
    private const SUBFOLDERS = ['conversions', 'responsive-images'];

    /**
     * Moves the files of a media item from `{prefix}/{id}/` into its dated
     * folder (the layout before albums owned files). Used by the migration
     * that introduced it; see moveFolder() for the rules.
     *
     * @return int number of files moved
     */
    public static function moveToDatedFolder(Media $media): int
    {
        $generator = app(MediaPathGenerator::class);
        $from = $generator->legacyBasePath($media);
        $to = $generator->datedBasePath($media);

        return $from === $to ? 0 : self::moveFolder($media, $from, $to);
    }

    /**
     * Moves the files of a media item from the folder of album $albumId back
     * into its dated folder (rolling back the migration to album folders).
     *
     * @return int number of files moved
     */
    public static function moveBackToDatedFolder(Media $media, int $albumId): int
    {
        $generator = app(MediaPathGenerator::class);
        $moved = self::moveFolder($media, $generator->albumBasePath($media, $albumId), $generator->datedBasePath($media));
        self::removeEmptyFolders($media, [$generator->albumFolder($albumId)]);

        return $moved;
    }

    /**
     * Moves the files of a media item into the folder of album $toAlbumId,
     * from wherever they are: the folder of album $fromAlbumId, the dated
     * folder or the flat one. Safe to run again, see moveFolder().
     *
     * @return int number of files moved
     */
    public static function moveToAlbumFolder(Media $media, int $toAlbumId, ?int $fromAlbumId = null): int
    {
        $generator = app(MediaPathGenerator::class);
        $to = $generator->albumBasePath($media, $toAlbumId);
        $sources = array_unique(array_filter([
            $fromAlbumId !== null ? $generator->albumBasePath($media, $fromAlbumId) : null,
            $generator->datedBasePath($media),
            $generator->legacyBasePath($media),
        ]));

        $moved = 0;

        foreach ($sources as $from) {
            if ($from !== $to) {
                $moved += self::moveFolder($media, $from, $to);
            }
        }

        if ($fromAlbumId !== null && $fromAlbumId !== $toAlbumId) {
            self::removeEmptyFolders($media, [$generator->albumFolder($fromAlbumId)]);
        }

        return $moved;
    }

    /**
     * Moves the files of a media item from folder $from into $to, original,
     * conversions and responsive images alike. Safe to run again: files
     * already moved are skipped, a file whose target exists stays where it
     * is, and nothing happens when the old folder is gone.
     *
     * Only the files directly in the old folder and those in its own
     * subfolders are moved: without a prefix the flat folder of media 2026 is
     * also the year folder `2026/`, whose month folders must stay put.
     */
    private static function moveFolder(Media $media, string $from, string $to): int
    {
        $moved = 0;

        foreach (self::disksOf($media) as $diskName) {
            $disk = Storage::disk($diskName);
            $files = $disk->files($from);

            foreach (self::SUBFOLDERS as $subfolder) {
                $files = [...$files, ...$disk->allFiles($from.'/'.$subfolder)];
            }

            foreach ($files as $file) {
                $target = $to.substr($file, strlen($from));

                if (! $disk->exists($target) && $disk->move($file, $target)) {
                    $moved++;
                }
            }

            self::removeEmpty($diskName, [
                ...array_map(fn (string $subfolder) => $from.'/'.$subfolder, self::SUBFOLDERS),
                $from,
            ]);
        }

        return $moved;
    }

    /**
     * Removes the folders above the media item once nothing else is in them
     * (after the media library removed its own folder): the album's folder, or
     * the month and year folders of the dated layout.
     */
    public static function removeEmptyParents(Media $media): void
    {
        $generator = app(MediaPathGenerator::class);
        $albumId = $generator->albumIdOf($media);

        if ($albumId !== null) {
            self::removeEmptyFolders($media, [$generator->albumFolder($albumId)]);

            return;
        }

        $month = dirname($generator->basePath($media));
        $year = dirname($month);
        $prefix = (string) config('media-library.prefix', '');

        self::removeEmptyFolders($media, array_filter([$month, $year], fn (string $folder) => $folder !== '.' && $folder !== '' && $folder !== $prefix));
    }

    /** @param  list<string>  $folders */
    private static function removeEmptyFolders(Media $media, array $folders): void
    {
        foreach (self::disksOf($media) as $diskName) {
            self::removeEmpty($diskName, $folders);
        }
    }

    /**
     * Removes each folder, in order, only if it is empty. On a local disk
     * rmdir() refuses a folder that has anything in it, so an upload landing
     * at the same moment is never deleted; other disks have no real folders.
     *
     * @param  list<string>  $folders
     */
    private static function removeEmpty(string $diskName, array $folders): void
    {
        $disk = Storage::disk($diskName);

        if (! $disk->getAdapter() instanceof LocalFilesystemAdapter) {
            return;
        }

        foreach ($folders as $folder) {
            $path = $disk->path($folder);

            if (is_dir($path)) {
                @rmdir($path);
            }
        }
    }

    /** @return list<string> */
    private static function disksOf(Media $media): array
    {
        return array_values(array_unique(array_filter([$media->disk, $media->conversions_disk])));
    }
}

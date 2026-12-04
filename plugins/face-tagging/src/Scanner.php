<?php

namespace Plugins\FaceTagging;

use App\Enums\Permission;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Plugins\FaceTagging\Models\Face;

/**
 * Which photos still wait to be looked at, and what to do with what the browser
 * found. The waiting list is the database itself (a photo without a row in
 * face_tagging_scans), so scanning can stop and go on at any time.
 */
class Scanner
{
    public const MAX_FACES = 50;

    /** How much two boxes must overlap (intersection over union) to be the same face again. */
    private const SAME_FACE = 0.5;

    /** @return Builder<Photo> the photos of $user's library that wait; only those whose preview exists */
    public static function pending(User $user): Builder
    {
        return FaceTagging::photosFor($user)
            ->when(FaceTagging::isGlobal(), fn (Builder $photos) => self::onlyLoadable($photos, $user))
            ->whereNotIn('photos.id', DB::table('face_tagging_scans')->select('photo_id'))
            ->whereHas('media', fn (Builder $media) => $media
                ->where('collection_name', Photo::COLLECTION)
                ->where('generated_conversions->preview', true));
    }

    /**
     * The shared library reaches further than the files do (albums behind a
     * password or in the trash). Such a photo waits for someone who can load it,
     * instead of being noted as failed for everyone.
     *
     * @param  Builder<Photo>  $photos
     */
    private static function onlyLoadable(Builder $photos, User $user): void
    {
        $albums = Album::query()
            ->when(! $user->can(Permission::ViewAnyAlbum->value), fn (Builder $open) => $open->listableFor($user, false)->whereNull('password'))
            ->select('albums.id');

        $photos->where(fn (Builder $loadable) => $loadable
            ->where('photos.uploader_id', $user->id)
            ->orWhereIn('photos.id', DB::table('album_photo')->select('photo_id')->whereIn('album_id', $albums)));
    }

    /**
     * Saves what was found on a photo. Faces already known (same place) keep
     * their person, so scanning again changes nothing someone decided.
     *
     * @param  int  $imageWidth  the size of the image that was looked at
     * @param  list<array{box: array{int, int, int, int}, score: float, embedding: string}>  $detections  box as x, y, width, height; embedding as Embedding::normalize() returns it
     * @return int the number of faces on the photo
     */
    public static function store(User $user, Photo $photo, int $imageWidth, int $imageHeight, array $detections): int
    {
        return DB::transaction(function () use ($user, $photo, $imageWidth, $imageHeight, $detections): int {
            // One scan of a photo at a time: two browsers may look at it together.
            Photo::withTrashed()->whereKey($photo->id)->lockForUpdate()->first();

            $known = Face::query()->where('photo_id', $photo->id)->get();

            foreach ($detections as $detection) {
                [$x, $y, $width, $height] = $detection['box'];
                $place = ['x' => $x, 'y' => $y, 'width' => $width, 'height' => $height, 'image_width' => $imageWidth, 'image_height' => $imageHeight, 'score' => $detection['score']];
                $new = new Face($place);
                $same = $known->sortByDesc(fn (Face $face) => self::overlap($face, $new))->first();

                if ($same !== null && self::overlap($same, $new) > self::SAME_FACE) {
                    $known = $known->except([$same->id]);
                    $same->update([...$place, 'embedding' => $same->dismissed ? null : $detection['embedding']]);
                } else {
                    Face::create([...$place, 'photo_id' => $photo->id, 'embedding' => $detection['embedding']]);
                }
            }

            // Gone now, and nobody decided anything about them.
            $known->filter(fn (Face $face) => $face->persona_id === null && ! $face->locked && ! $face->dismissed)->each->delete();

            self::recognise($user, $photo);
            self::note($photo, Face::query()->where('photo_id', $photo->id)->where('dismissed', false)->count());

            return count($detections);
        });
    }

    /** Remembers that a photo could not be looked at, so the waiting list moves on. */
    public static function fail(Photo $photo, string $error): void
    {
        self::note($photo, 0, Str::limit($error, 190));
    }

    /** Puts every photo back on the waiting list; known faces keep their people. */
    public static function rescanAll(): void
    {
        DB::table('face_tagging_scans')->delete();
    }

    private static function recognise(User $user, Photo $photo): void
    {
        $unnamed = Face::query()
            ->where('photo_id', $photo->id)
            ->whereNull('persona_id')
            ->where('locked', false)
            ->whereNotNull('embedding')
            ->get(['id', 'embedding']);

        $vectors = $unnamed->mapWithKeys(fn (Face $face) => [$face->id => Embedding::decode($face->embedding)])->all();

        foreach (Matcher::match($vectors, FaceTagging::personasFor($user)) as $faceId => $personaId) {
            Face::query()->whereKey($faceId)->update(['persona_id' => $personaId]);
        }

        PersonaTags::sync([$photo->id], $user);
    }

    private static function note(Photo $photo, int $faces, ?string $error = null): void
    {
        DB::table('face_tagging_scans')->updateOrInsert(
            ['photo_id' => $photo->id],
            ['faces' => $faces, 'error' => $error, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    /** Intersection over union of two boxes, compared relative to their images' sizes. */
    private static function overlap(Face $a, Face $b): float
    {
        $box = fn (Face $face): array => [
            $face->x / $face->image_width,
            $face->y / $face->image_height,
            ($face->x + $face->width) / $face->image_width,
            ($face->y + $face->height) / $face->image_height,
        ];

        [$a, $b] = [$box($a), $box($b)];
        $shared = max(0, min($a[2], $b[2]) - max($a[0], $b[0])) * max(0, min($a[3], $b[3]) - max($a[1], $b[1]));
        $total = ($a[2] - $a[0]) * ($a[3] - $a[1]) + ($b[2] - $b[0]) * ($b[3] - $b[1]) - $shared;

        return $total > 0 ? $shared / $total : 0.0;
    }
}

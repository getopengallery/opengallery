<?php

namespace Plugins\FaceTagging;

use App\Models\Photo;
use App\Models\Tag;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\SiteSettings;
use App\Support\Tagging;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;

/**
 * Keeps photo tags in line with the people on the photos. Every tag it adds is
 * noted (face_tagging_tag_links), and only noted tags are ever taken off, so
 * tags people added by hand stay. A noted tag someone removed by hand is not
 * added again. Admin → Settings → Tags applies as everywhere else.
 */
class PersonaTags
{
    private const LINKS = 'face_tagging_tag_links';

    private const CHUNK = 200;

    /**
     * Adds a person's tag where they have a face and $actor may edit the photo,
     * renames it after a rename or merge, and takes it off where they have no
     * face left.
     *
     * @param  array<int, int>  $photoIds
     */
    public static function sync(array $photoIds, User $actor): void
    {
        ActivityLog::batch(function () use ($photoIds, $actor): void {
            foreach (array_chunk(array_values(array_unique($photoIds)), self::CHUNK) as $chunk) {
                self::syncChunk($chunk, $actor);
            }
        });
    }

    /** Takes off every tag that was added for this person, or for anyone. */
    public static function remove(?Persona $persona = null): void
    {
        ActivityLog::batch(function () use ($persona): void {
            $links = fn (): Builder => DB::table(self::LINKS)->when($persona, fn (Builder $query) => $query->where('persona_id', $persona->id));

            foreach ($links()->distinct()->pluck('tag') as $tag) {
                foreach ($links()->where('tag', $tag)->pluck('photo_id')->chunk(self::CHUNK) as $ids) {
                    Tagging::removeFromAll(Photo::withTrashed()->findMany($ids), [$tag]);
                }
            }

            $links()->delete();
        });
    }

    /** @param  list<int>  $photoIds */
    private static function syncChunk(array $photoIds, User $actor): void
    {
        $photos = Photo::withTrashed()->with(['album', 'collections'])->findMany($photoIds)->keyBy('id');
        $present = Face::query()
            ->whereIntegerInRaw('photo_id', $photoIds)
            ->whereNotNull('persona_id')
            ->where('dismissed', false)
            ->toBase()
            ->distinct()
            ->get(['photo_id', 'persona_id'])
            ->keyBy(fn (object $face): string => $face->photo_id.':'.$face->persona_id);
        $links = DB::table(self::LINKS)->whereIntegerInRaw('photo_id', $photoIds)->get()
            ->keyBy(fn (object $link): string => $link->photo_id.':'.$link->persona_id);
        $personas = Persona::findMany($present->merge($links)->pluck('persona_id')->unique())->keyBy('id');
        $writes = SiteSettings::taggingEnabled();
        $add = [];

        // First every tag that has to go, so a name that moves between people is free again.
        foreach ($links as $key => $link) {
            $photo = $photos->get($link->photo_id);
            $persona = $personas->get($link->persona_id);
            $row = fn (): Builder => DB::table(self::LINKS)->where('photo_id', $link->photo_id)->where('persona_id', $link->persona_id);

            if (! $present->has($key)) {
                Tagging::remove($photo, [$link->tag]);
                $row()->delete();
            } elseif ($link->tag !== $persona->label && $writes && self::mayWrite($persona->label)) {
                // Renamed or merged: the photo was tagged for this person before, so no edit right is asked for.
                if (Tagging::remove($photo, [$link->tag])) {
                    $row()->delete();
                    $add[$persona->id][] = $photo;
                } else {
                    // Someone took the old name off by hand; the new one stays off too.
                    $row()->update(['tag' => $persona->label]);
                }
            }
        }

        foreach ($present->diffKeys($links) as $face) {
            $photo = $photos->get($face->photo_id);

            if ($writes && $actor->can('update', $photo)) {
                $add[$face->persona_id][] = $photo;
            }
        }

        foreach ($add as $personaId => $without) {
            self::putOn($personas->get($personaId), new Collection($without), $actor);
        }
    }

    /** @param  Collection<int, Photo>  $photos */
    private static function putOn(Persona $persona, Collection $photos, User $actor): void
    {
        // A photo that already has the tag got it by hand: it stays theirs.
        $photos = $photos->except(self::tagged($photos->modelKeys(), $persona->label));

        if ($photos->isEmpty()) {
            return;
        }

        Tagging::addToAll($photos, [$persona->label], $actor);

        // Not every photo may have got it: no new tags allowed, or no room left.
        DB::table(self::LINKS)->insertOrIgnore(array_map(
            fn (int $photoId): array => ['photo_id' => $photoId, 'persona_id' => $persona->id, 'tag' => $persona->label],
            self::tagged($photos->modelKeys(), $persona->label),
        ));
    }

    /**
     * @param  array<int, int>  $photoIds
     * @return list<int> which of these photos have this tag themselves
     */
    private static function tagged(array $photoIds, string $name): array
    {
        return Photo::withTrashed()
            ->whereIntegerInRaw('photos.id', $photoIds)
            ->whereHas('tags', fn ($tags) => $tags->where('normalized', Tag::normalize($name)))
            ->pluck('id')
            ->map(intval(...))
            ->all();
    }

    /** Whether a photo may get this tag at all; when not, an old name is better than none. */
    private static function mayWrite(string $name): bool
    {
        return SiteSettings::allowsCustomTags()
            || in_array(Tag::normalize($name), array_map(Tag::normalize(...), SiteSettings::predefinedTags()), true);
    }
}

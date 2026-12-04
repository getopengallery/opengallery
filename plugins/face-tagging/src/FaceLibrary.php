<?php

namespace Plugins\FaceTagging;

use App\Models\Tag;
use App\Models\User;
use App\Support\Tagging;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;

/**
 * Everything people do with faces and persons. Each method acts for $actor and
 * only on what their library holds (FaceTagging::facesFor(), personasFor()),
 * then brings the photo tags up to date.
 */
class FaceLibrary
{
    private const CHUNK = 500;

    /**
     * Names these faces: a new person, even when another one has the same name.
     * Faces taken from another person are split off from them.
     *
     * @param  array<int, int|string>  $faceIds
     */
    public static function createPersona(User $actor, array $faceIds, string $name): Persona
    {
        $faces = self::faces($actor, $faceIds);
        $name = self::validName($name);

        // Retried because someone else may take the same tag at the same moment.
        $persona = retry(3, fn () => Persona::create(['owner_id' => $actor->id, 'name' => $name, ...self::labelFor($name)]), 0, fn ($e) => $e instanceof UniqueConstraintViolationException);

        self::move($actor, $faces, $persona, 'split');

        return $persona;
    }

    /** @param  array<int, int|string>  $faceIds */
    public static function assign(User $actor, array $faceIds, Persona $persona): void
    {
        self::guard($actor, $persona);
        self::move($actor, self::faces($actor, $faceIds), $persona, 'move');
    }

    /**
     * Takes faces out of their person; they are never assigned automatically again.
     *
     * @param  array<int, int|string>  $faceIds
     */
    public static function unassign(User $actor, array $faceIds): void
    {
        $faces = self::faces($actor, $faceIds);
        Face::query()->whereKey($faces->modelKeys())->update(['persona_id' => null, 'confirmed' => false, 'locked' => true]);
        PersonaTags::sync($faces->pluck('photo_id')->all(), $actor);
    }

    /**
     * "This is not a face (or nobody I want to sort)": hidden for good and its descriptor deleted.
     *
     * @param  array<int, int|string>  $faceIds
     */
    public static function dismiss(User $actor, array $faceIds): void
    {
        $faces = self::faces($actor, $faceIds);
        Face::query()->whereKey($faces->modelKeys())->update(['persona_id' => null, 'confirmed' => false, 'dismissed' => true, 'embedding' => null]);
        PersonaTags::sync($faces->pluck('photo_id')->all(), $actor);
    }

    public static function rename(User $actor, Persona $persona, string $name): void
    {
        self::guard($actor, $persona);
        $name = self::validName($name);

        if ($name === $persona->name) {
            return;
        }

        $before = $persona->label;
        $persona->update(['name' => $name, ...self::labelFor($name, $persona)]);
        self::audit($actor, 'rename', "{$before} → {$persona->label}");
        self::applyTags($actor, $persona);
    }

    /** Everything of $source becomes $target's; $source is deleted. */
    public static function merge(User $actor, Persona $source, Persona $target): void
    {
        self::guard($actor, $source);
        self::guard($actor, $target);

        if ($source->is($target)) {
            return;
        }

        $links = fn () => DB::table('face_tagging_tag_links');
        $photoIds = $source->faces()->pluck('photo_id')->merge($links()->where('persona_id', $source->id)->pluck('photo_id'))->all();

        DB::transaction(function () use ($actor, $source, $target, $links): void {
            $source->faces()->update(['persona_id' => $target->id]);

            // The source's tags become the target's, so the sync below renames them.
            $taken = $links()->where('persona_id', $target->id)->pluck('photo_id')->all();
            $links()->where('persona_id', $source->id)->whereNotIn('photo_id', $taken)->update(['persona_id' => $target->id]);
            PersonaTags::remove($source);

            if ($target->user_id === null && $source->user_id !== null) {
                $target->update(['user_id' => $source->user_id]);
            }

            self::audit($actor, 'merge', "{$source->label} → {$target->label}");
            $source->delete();
        });

        PersonaTags::sync($photoIds, $actor);
    }

    /** Deletes a person with all their faces and descriptors, and the tags added for them. */
    public static function delete(User $actor, Persona $persona): void
    {
        self::guard($actor, $persona);
        self::audit($actor, 'delete', $persona->label);
        self::purge($persona);
    }

    /** delete() without an actor, for when the owner's account goes. */
    public static function purge(Persona $persona): void
    {
        PersonaTags::remove($persona);
        // The database deletes the faces, and with them the descriptors.
        $persona->delete();
    }

    /** Says which account is this person, or none. It gives that account no right to see anything. */
    public static function link(User $actor, Persona $persona, ?User $account): void
    {
        self::guard($actor, $persona);

        if ($persona->user_id === $account?->id) {
            return;
        }

        $persona->update(['user_id' => $account?->id]);
        self::audit($actor, $account ? 'link' : 'unlink', $account ? "{$persona->label}: {$account->name}" : $persona->label);
    }

    /** Adds the person's tag to every photo of theirs that $actor may edit and that is missing it. */
    public static function applyTags(User $actor, Persona $persona): void
    {
        self::guard($actor, $persona);
        PersonaTags::sync($persona->faces()->pluck('photo_id')->all(), $actor);
    }

    /** @param  Collection<int, Face>  $faces */
    private static function move(User $actor, Collection $faces, Persona $persona, string $action): void
    {
        $from = Persona::query()->whereKey($faces->pluck('persona_id')->filter()->unique()->all())->whereKeyNot($persona->id)->pluck('label');

        Face::query()->whereKey($faces->modelKeys())->update(['persona_id' => $persona->id, 'confirmed' => true, 'locked' => false]);

        if ($from->isNotEmpty()) {
            self::audit($actor, $action, $from->implode(', ')." → {$persona->label}");
        }

        PersonaTags::sync([...$faces->pluck('photo_id')->all(), ...self::findMore($actor, $persona)], $actor);
    }

    /**
     * Gives the person the unnamed faces in $actor's library that look like them.
     *
     * @return list<int> the photos of the faces found
     */
    private static function findMore(User $actor, Persona $persona): array
    {
        $photoIds = [];

        FaceTagging::facesFor($actor)
            ->whereNull('persona_id')
            ->where('locked', false)
            ->whereNotNull('embedding')
            ->select(['id', 'photo_id', 'embedding'])
            ->chunkById(self::CHUNK, function (Collection $faces) use ($persona, &$photoIds): void {
                $vectors = $faces->mapWithKeys(fn (Face $face) => [$face->id => Embedding::decode($face->embedding)])->all();
                $found = array_keys(Matcher::match($vectors, Persona::query()->whereKey($persona->id)));

                if ($found !== []) {
                    Face::query()->whereKey($found)->update(['persona_id' => $persona->id]);
                    array_push($photoIds, ...$faces->only($found)->pluck('photo_id')->all());
                }
            });

        return $photoIds;
    }

    /**
     * @param  array<int, int|string>  $faceIds
     * @return Collection<int, Face> those of these faces that are in $actor's library
     */
    private static function faces(User $actor, array $faceIds): Collection
    {
        self::guard($actor);

        $faces = FaceTagging::facesFor($actor)->whereKey($faceIds)->get(['id', 'photo_id', 'persona_id']);
        abort_if($faces->isEmpty(), 403);

        return $faces;
    }

    private static function guard(User $actor, ?Persona $persona = null): void
    {
        abort_unless(FaceTagging::allows($actor) && FaceTagging::isSetUp(), 403);
        abort_if($persona !== null && ! FaceTagging::personasFor($actor)->whereKey($persona->getKey())->exists(), 403);
    }

    private static function validName(string $name): string
    {
        if (($problem = Tagging::nameProblem($name)) !== null) {
            throw ValidationException::withMessages(['name' => $problem]);
        }

        return Tag::clean($name);
    }

    /**
     * The tag for a person of this name: the name itself, or "Anna (2)" when
     * another person already has it.
     *
     * @return array{label: string, label_key: string}
     */
    private static function labelFor(string $name, ?Persona $except = null): array
    {
        $label = $name;

        for ($number = 2; Persona::query()->where('label_key', Tag::normalize($label))->when($except, fn ($query) => $query->whereKeyNot($except->id))->exists(); $number++) {
            $suffix = " ({$number})";
            $label = rtrim(mb_substr($name, 0, Tag::MAX_LENGTH - mb_strlen($suffix))).$suffix;
        }

        return ['label' => $label, 'label_key' => Tag::normalize($label)];
    }

    private static function audit(User $actor, string $action, string $details): void
    {
        DB::table('face_tagging_audit')->insert([
            'actor_id' => $actor->id,
            'action' => $action,
            'details' => Str::limit($details, 250),
            'created_at' => now(),
        ]);
    }
}

<?php

namespace App\Support;

use App\Enums\Permission;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The rules for tags on albums and photos: which names are valid, which
 * tags someone is offered, and saving a record's tags. Whether tagging is on
 * and who may create tags comes from Admin → Settings → Tags (SiteSettings).
 *
 * Photos get the tags of their albums when read, and albums the tags of
 * albums above them that pass theirs on (`tags_apply_to_sub_albums`). These
 * are never copied, so removing a tag or moving a photo or album takes effect
 * at once.
 */
class Tagging
{
    public const MAX_PER_ITEM = 30;

    public const MAX_PREDEFINED = 200;

    /** How many records of a bulk action have their tags read together. */
    private const BULK_CHUNK = 100;

    private const MAX_SUGGESTIONS = 500;

    /** Upper bound of tags one search looks through, so a one-letter search stays cheap. */
    private const MAX_SEARCH_TAGS = 200;

    /** @return list<string> the tags set on this album or photo itself */
    public static function namesOf(Album|Photo $record): array
    {
        return $record->tags()->orderBy('name')->pluck('name')->all();
    }

    /**
     * Tags offered while editing: always the predefined ones. While new tags
     * are allowed also every tag in use (global suggestions) or only the ones
     * $user can reach: their own and those on albums and photos they may open.
     *
     * @return list<string>
     */
    public static function suggestionsFor(User $user): array
    {
        $predefined = SiteSettings::predefinedTags();

        if (! SiteSettings::allowsCustomTags()) {
            return $predefined;
        }

        $inUse = fn (Builder $query) => $query->has('albums')->orHas('photos');

        $names = Tag::query()
            ->when(
                SiteSettings::globalTagSuggestions(),
                fn (Builder $query) => $query->where($inUse),
                fn (Builder $query) => self::reachableBy($query, $user, $inUse),
            )
            ->orderBy('name')
            ->limit(self::MAX_SUGGESTIONS)
            ->pluck('name')
            ->all();

        $suggestions = self::uniqueNames([...$predefined, ...$names]);
        sort($suggestions, SORT_NATURAL | SORT_FLAG_CASE);

        return $suggestions;
    }

    /**
     * Valid names, cleaned, one per tag (the first spelling wins).
     *
     * @param  array<int, mixed>  $names
     * @return list<string>
     */
    public static function uniqueNames(array $names): array
    {
        $unique = [];

        foreach ($names as $name) {
            if (! is_string($name)) {
                continue;
            }

            $clean = Tag::clean($name);
            $key = Tag::normalize($clean);

            if (Tag::searchKey($clean) !== '' && mb_strlen($clean) <= Tag::MAX_LENGTH) {
                $unique[$key] ??= $clean;
            }
        }

        return array_values($unique);
    }

    /**
     * What is wrong with these names for $record, or null. While only
     * predefined tags are allowed, tags it already has may stay.
     *
     * @param  array<int, mixed>  $names
     */
    public static function problemWith(array $names, Album|Photo|null $record): ?string
    {
        if (count($names) > self::MAX_PER_ITEM) {
            return __('Use at most :count tags.', ['count' => self::MAX_PER_ITEM]);
        }

        $allowed = SiteSettings::allowsCustomTags() ? null : [
            ...array_map(Tag::normalize(...), SiteSettings::predefinedTags()),
            ...($record?->tags()->pluck('normalized')->all() ?? []),
        ];

        foreach ($names as $name) {
            $problem = self::nameProblem($name);

            if ($problem !== null) {
                return $problem;
            }

            if ($allowed !== null && ! in_array(Tag::normalize($name), $allowed, true)) {
                return __('":tag" is not one of the predefined tags.', ['tag' => Tag::clean($name)]);
            }
        }

        return null;
    }

    /** What is wrong with one name, or null. */
    public static function nameProblem(mixed $name): ?string
    {
        $clean = is_string($name) ? Tag::clean($name) : '';

        if (Tag::searchKey($clean) === '') {
            return __('":tag" is not a valid tag. Tags need at least one letter or number.', ['tag' => is_string($name) ? $name : '']);
        }

        return mb_strlen($clean) > Tag::MAX_LENGTH
            ? __('Tags can have at most :count characters.', ['count' => Tag::MAX_LENGTH])
            : null;
    }

    /**
     * Makes these the record's own tags, creating new ones where allowed.
     * Names that may not be used are left out; the form reports them first.
     *
     * @param  array<int, mixed>  $names
     */
    public static function sync(Album|Photo $record, array $names, User $user): void
    {
        $current = $record->tags()->pluck('normalized')->all();
        $allowsCustom = SiteSettings::allowsCustomTags();
        $predefined = [];

        foreach (SiteSettings::predefinedTags() as $name) {
            $predefined[Tag::normalize($name)] = $name;
        }

        $ids = [];

        foreach (array_slice(self::uniqueNames($names), 0, self::MAX_PER_ITEM) as $name) {
            $key = Tag::normalize($name);

            if ($allowsCustom || isset($predefined[$key]) || in_array($key, $current, true)) {
                $ids[] = Tag::firstOrCreate(['normalized' => $key], ['name' => $predefined[$key] ?? $name, 'created_by' => $user->id])->id;
            }
        }

        $changes = $record->tags()->sync($ids);

        self::deleteUnused($changes['detached']);
    }

    /**
     * Adds these tags to the record's own tags (bulk tagging), keeping the
     * ones it has. Names that may not be used are left out, and so are tags
     * past the limit per item.
     *
     * @param  array<int, mixed>  $names
     * @return bool whether every tag fit within the limit
     */
    public static function add(Album|Photo $record, array $names, User $user): bool
    {
        return self::addToAll([$record], $names, $user) === 0;
    }

    /**
     * Adds these tags to each record, like add(), reading the tags the
     * records have together. Every link is still saved on its own.
     *
     * @param  iterable<Album>|iterable<Photo>  $records
     * @param  array<int, mixed>  $names
     * @return int how many records had no room for every tag
     */
    public static function addToAll(iterable $records, array $names, User $user): int
    {
        $allowsCustom = SiteSettings::allowsCustomTags();
        $predefined = [];

        foreach (SiteSettings::predefinedTags() as $name) {
            $predefined[Tag::normalize($name)] = $name;
        }

        $wanted = [];

        foreach (self::uniqueNames($names) as $name) {
            $key = Tag::normalize($name);

            if ($allowsCustom || isset($predefined[$key])) {
                $wanted[$key] = $predefined[$key] ?? $name;
            }
        }

        $ids = [];
        $full = 0;

        foreach (collect($records)->chunk(self::BULK_CHUNK) as $chunk) {
            $tagsOf = self::tagsOf($chunk);

            foreach ($chunk as $record) {
                $current = $tagsOf[$record->getKey()] ?? [];
                $missing = array_diff_key($wanted, $current);
                $fitting = array_slice($missing, 0, max(0, self::MAX_PER_ITEM - count($current)), preserve_keys: true);
                $full += count($fitting) < count($missing) ? 1 : 0;

                // All tags exist before the first one is added.
                foreach ($fitting as $key => $name) {
                    $ids[$key] ??= self::tagId($key, $name, $user);
                }

                $linked = array_column($current, 'tag_id', 'tag_id');

                foreach ($fitting as $key => $name) {
                    // The database may take two names for the same tag.
                    if (! isset($linked[$ids[$key]])) {
                        $ids[$key] = self::attach($record, $ids[$key], fn (): int => self::tagId($key, $name, $user));
                        $linked[$ids[$key]] = true;
                    }
                }
            }
        }

        return $full;
    }

    /** Array keys made of digits only are integers. */
    private static function tagId(string|int $key, string $name, User $user): int
    {
        return Tag::firstOrCreate(['normalized' => (string) $key], ['name' => $name, 'created_by' => $user->id])->id;
    }

    /**
     * Links one tag to $record. The tags of a bulk action were read when it
     * began: another request may have added this one meanwhile, or deleted the
     * tag because nothing used it ($tagId creates it again).
     *
     * @param  Closure(): int  $findAgain
     * @return int the id of the linked tag
     */
    private static function attach(Album|Photo $record, int $tagId, Closure $findAgain): int
    {
        try {
            $record->tags()->attach($tagId);
        } catch (UniqueConstraintViolationException) {
            return $tagId;
        } catch (QueryException $e) {
            $newId = $findAgain();

            if ($newId === $tagId) {
                throw $e;
            }

            $record->tags()->syncWithoutDetaching([$newId]);

            return $newId;
        }

        return $tagId;
    }

    /**
     * The links of the records' own tags.
     *
     * @param  Collection<int, Album>|Collection<int, Photo>  $records
     * @param  list<string>|null  $keys  only these tags
     * @return array<int, array<string|int, array<string, mixed>>> record id => the tag's normalized name => the pivot row
     */
    private static function tagsOf(Collection $records, ?array $keys = null): array
    {
        $tags = $records->first()->tags();
        $pivot = $tags->getTable();
        $links = [];

        $rows = DB::table($pivot)
            ->join('tags', 'tags.id', '=', $tags->getQualifiedRelatedPivotKeyName())
            ->whereIntegerInRaw($tags->getQualifiedForeignPivotKeyName(), $records->map->getKey()->all())
            ->when($keys !== null, fn ($query) => $query->whereIn('tags.normalized', $keys))
            ->orderBy('tags.id')
            ->get([$pivot.'.*', 'tags.normalized as tag_key']);

        foreach ($rows as $row) {
            $link = (array) $row;
            $key = $link['tag_key'];
            unset($link['tag_key']);
            $links[$link[$tags->getForeignPivotKeyName()]][$key] = $link;
        }

        return $links;
    }

    /**
     * Takes these tags off the record's own tags (bulk tagging); tags it
     * gets from its albums stay.
     *
     * @param  array<int, mixed>  $names
     * @return bool whether the record had any of them
     */
    public static function remove(Album|Photo $record, array $names): bool
    {
        return self::removeFromAll([$record], $names) > 0;
    }

    /**
     * Takes these tags off each record, like remove(), reading the tags the
     * records have together. Every link is still deleted on its own.
     *
     * @param  iterable<Album>|iterable<Photo>  $records
     * @param  array<int, mixed>  $names
     * @return int how many records had any of them
     */
    public static function removeFromAll(iterable $records, array $names): int
    {
        $keys = array_map(Tag::normalize(...), self::uniqueNames($names));
        $changed = 0;

        foreach (collect($records)->chunk(self::BULK_CHUNK) as $chunk) {
            $tagsOf = self::tagsOf($chunk, $keys);
            $changed += count($tagsOf);

            try {
                foreach ($chunk as $record) {
                    foreach ($tagsOf[$record->getKey()] ?? [] as $link) {
                        $record->tags()->newExistingPivot($link)->delete();
                    }
                }
            } finally {
                self::deleteUnused(array_values(array_unique(array_merge(...array_map(fn (array $links) => array_column($links, 'tag_id'), array_values($tagsOf))))));
            }
        }

        return $changed;
    }

    /**
     * A tag nothing uses any more is gone, so a typo is not suggested to the next person.
     *
     * @param  array<int, int>  $ids
     */
    private static function deleteUnused(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        Tag::query()->whereKey($ids)->doesntHave('albums')->doesntHave('photos')->delete();
    }

    /**
     * Tags $photo gets from its albums and from albums above them that pass
     * their tags on, limited to albums $user may open: a tag on someone's
     * private album says nothing to people who cannot see it.
     *
     * @return list<string>
     */
    public static function inheritedNames(Photo $photo, User $user): array
    {
        $albums = DB::table('albums')
            ->where(fn ($query) => $query->where('albums.id', $photo->album_id)
                ->orWhereIn('albums.id', DB::table('collection_photo')->select('album_id')->where('photo_id', $photo->id)))
            ->get(['albums.id', 'albums.parent_id', 'albums.tree_path']);

        return self::namesFrom($albums->map(fn (object $album) => (int) $album->id)->all(), self::idsAbove($albums), $user);
    }

    /**
     * Tags $album gets from albums above it that pass their tags on, limited
     * to albums $user may open.
     *
     * @return list<string>
     */
    public static function namesFromParents(Album $album, User $user): array
    {
        // Read again: $album may have been loaded before it or an album above it moved.
        $albums = DB::table('albums')->where('id', $album->id)->get(['id', 'parent_id', 'tree_path']);

        return self::namesFrom([], self::idsAbove($albums), $user);
    }

    /**
     * Ids of all albums below these, at every level (not in the trash).
     *
     * @param  list<int>  $albumIds
     * @return list<int>
     */
    public static function idsBelow(array $albumIds): array
    {
        $below = [];
        $pending = $albumIds;

        while ($pending !== []) {
            $children = Album::query()->whereIntegerInRaw('parent_id', $pending)->pluck('id')->all();
            $pending = array_values(array_diff($children, $below));
            $below = [...$below, ...$pending];
        }

        return $below;
    }

    /**
     * Ids of all albums above these, whether in the trash or not. `parent_id`
     * decides; the tree path only says which albums to read together, and what
     * it misses is read level by level.
     *
     * @param  Collection<int, object{id: int, parent_id: int|null, tree_path: string|null}>  $albums
     * @return list<int>
     */
    private static function idsAbove(Collection $albums): array
    {
        $above = [];
        $parentIds = [];
        $read = $albums;
        $pending = $albums->map(fn (object $album) => (int) $album->id)->all();

        while ($pending !== []) {
            $hints = [];

            foreach ($read as $album) {
                $parentIds[(int) $album->id] = (int) $album->parent_id;
                $hints = [...$hints, ...Album::idsInTreePath($album->tree_path)];
            }

            $missing = [];

            foreach ($pending as $id) {
                while (($id = $parentIds[$id] ?? 0) !== 0 && ! isset($above[$id])) {
                    $above[$id] = $id;

                    if (! isset($parentIds[$id])) {
                        $missing[] = $id;
                    }
                }
            }

            $pending = $missing;

            if ($pending !== []) {
                $ids = array_diff(array_unique([...$pending, ...$hints]), array_keys($parentIds));
                $read = DB::table('albums')->whereIntegerInRaw('id', $ids)->get(['id', 'parent_id', 'tree_path']);
            }
        }

        return array_values($above);
    }

    /**
     * Names of the tags on $albumIds and on those of $parentIds that pass
     * their tags on, counting only albums $user may open.
     *
     * @param  list<int>  $albumIds
     * @param  list<int>  $parentIds
     * @return list<string>
     */
    private static function namesFrom(array $albumIds, array $parentIds, User $user): array
    {
        $sources = self::openAlbums($user)->where(fn (Builder $albums) => $albums
            ->whereIntegerInRaw('albums.id', $albumIds)
            ->orWhere(fn (Builder $parents) => $parents
                ->whereIntegerInRaw('albums.id', $parentIds)
                ->where('albums.tags_apply_to_sub_albums', true)));

        return Tag::query()
            ->whereIn('tags.id', DB::table('album_tag')->select('tag_id')->whereIn('album_id', $sources))
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    /**
     * Ids of the tags a search term finds, compared like tags are: searching
     * "pet 1" finds "PET-1". Nothing while tagging is off.
     *
     * @return list<int>
     */
    public static function idsMatching(string $term): array
    {
        $key = Tag::searchKey($term);

        if ($key === '' || ! SiteSettings::taggingEnabled()) {
            return [];
        }

        return Tag::query()->where('search_key', 'like', '%'.$key.'%')->limit(self::MAX_SEARCH_TAGS)->pluck('id')->all();
    }

    /** Existing tags take the spelling the administrator chose for them. */
    public static function applyPredefinedSpelling(): void
    {
        $spelling = [];

        foreach (SiteSettings::predefinedTags() as $name) {
            $spelling[Tag::normalize($name)] = $name;
        }

        Tag::query()->whereIn('normalized', array_map('strval', array_keys($spelling)))->get()
            ->each(fn (Tag $tag) => $tag->update(['name' => $spelling[$tag->normalized] ?? $tag->name]));
    }

    /**
     * Limits $query to tags $user created that are still in use, and tags on
     * albums and photos they may open.
     *
     * @param  Builder<Tag>  $query
     */
    private static function reachableBy(Builder $query, User $user, callable $inUse): void
    {
        $albums = self::openAlbums($user);

        $photosInAlbums = DB::table('photos')->select('id')->whereIn('album_id', $albums)
            ->union(DB::table('collection_photo')->select('photo_id')->whereIn('album_id', $albums));
        $ownPhotos = DB::table('photos')->select('id')->where('uploader_id', $user->id);

        $query->where(fn (Builder $tags) => $tags
            ->where(fn (Builder $own) => $own->where('created_by', $user->id)->where($inUse))
            ->orWhereIn('tags.id', DB::table('album_tag')->select('tag_id')->whereIn('album_id', $albums))
            ->orWhereIn('tags.id', DB::table('photo_tag')->select('tag_id')->whereIn('photo_id', $photosInAlbums))
            ->orWhereIn('tags.id', DB::table('photo_tag')->select('tag_id')->whereIn('photo_id', $ownPhotos)));
    }

    /**
     * Albums $user may open without entering anything: listed for them, and
     * without a password unless they have direct access.
     *
     * @return Builder<Album>
     */
    private static function openAlbums(User $user): Builder
    {
        $albums = Album::query()->listableFor($user)->select('albums.id');

        if ($user->can(Permission::ViewAnyAlbum->value)) {
            return $albums;
        }

        return $albums->where(fn (Builder $open) => $open
            ->whereNull('albums.password')
            ->orWhere('albums.owner_id', $user->id)
            ->orWhereIntegerInRaw('albums.id', AlbumCollaboration::albumIdsFor($user))
            ->orWhere(fn (Builder $shared) => $shared
                ->where('albums.visibility', Visibility::Restricted)
                ->whereIntegerInRaw('albums.id', Album::idsSharedWith($user))));
    }
}

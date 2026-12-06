<?php

use App\Enums\ActivityType;
use App\Models\ActivityEvent;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\SiteSettings;
use App\Support\Tagging;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * What $work leaves behind: the links, covers, tags and activity entries in
 * the database, the pivot events it fired (in order, with the photo's owner
 * album and collections and, when added, the album's cover as a listener sees them), its result and the class
 * of an exception it ends with. Everything is rolled back, so two ways of
 * doing the same thing can be compared. Freeze the time first.
 *
 * @return array<string, mixed>
 */
function outcomeOf(Closure $work): array
{
    $events = [];
    Event::listen('eloquent.*: App\Models\Pivots\*', function (string $name, array $payload) use (&$events) {
        [$pivot] = $payload;
        $event = explode(':', $name)[0];

        if (! $pivot instanceof Pivot || $event === 'eloquent.booting' || $event === 'eloquent.booted') {
            return;
        }

        $entry = ['event' => $event, 'class' => $pivot::class, 'keys' => array_map('intval', collect($pivot->getAttributes())->only(['album_id', 'photo_id', 'tag_id', 'sort_order'])->sortKeys()->all())];

        if (isset($entry['keys']['album_id'], $entry['keys']['photo_id']) && str_ends_with($event, 'ed')) {
            // Between two removals a listener sees one valid cover or another, or none.
            if ($event === 'eloquent.created') {
                $entry['cover'] = DB::table('albums')->where('id', $entry['keys']['album_id'])->value('cover_photo_id');
            }

            $entry['albums'] = [
                DB::table('photos')->where('id', $entry['keys']['photo_id'])->value('album_id'),
                ...DB::table('collection_photo')->where('photo_id', $entry['keys']['photo_id'])->orderBy('album_id')->pluck('album_id')->all(),
            ];
        }

        $events[] = $entry;
    });

    DB::beginTransaction();

    try {
        $result = null;
        $exception = null;

        try {
            // Later than the rows were made, so a new `updated_at` shows.
            $result = Carbon::withTestNow(now()->addHour(), $work);
        } catch (Throwable $e) {
            $exception = $e::class;
        }

        $rows = fn (string $table, array $columns, string ...$order): array => collect($order)
            ->reduce(fn ($query, string $column) => $query->orderBy($column), DB::table($table))
            ->get($columns)->map(fn (object $row) => (array) $row)->all();

        return [
            'result' => $result,
            'exception' => $exception,
            'links' => $rows('collection_photo', ['album_id', 'photo_id', 'sort_order'], 'album_id', 'photo_id'),
            'albums' => $rows('albums', ['id', 'title', 'owner_id', 'system_album', 'cover_photo_id', 'updated_at', 'deleted_at'], 'id'),
            'photos' => $rows('photos', ['id', 'album_id', 'sort_order', 'uploader_id', 'title', 'deleted_at'], 'id'),
            'tags' => $rows('tags', ['name', 'normalized', 'search_key', 'created_by'], 'normalized'),
            'photo_tags' => DB::table('photo_tag')->join('tags', 'tags.id', '=', 'photo_tag.tag_id')->orderBy('photo_id')->orderBy('normalized')->get(['photo_id', 'normalized'])->map(fn (object $row) => (array) $row)->all(),
            'activity' => ActivityEvent::query()->orderBy('id')->get()->map(fn (ActivityEvent $entry) => $entry->only(['type', 'user_id', 'album_id', 'subject_type', 'subject_id', 'properties']))->all(),
            'events' => $events,
        ];
    } finally {
        DB::rollBack();
        Event::forget('eloquent.*: App\Models\Pivots\*');
    }
}

/**
 * Albums, collections and photos in a random state that is always the same for
 * $seed: every photo owned by one album (any order), listed in some
 * collections, albums and collections with any cover or none, two people's
 * "Unsorted uploads", "Page images", trashed photos and albums.
 *
 * @return array{albums: list<Album>, collections: list<Album>, photos: list<Photo>, random: Closure(int, int): int}
 */
function randomGallery(int $seed): array
{
    mt_srand($seed);
    $random = fn (int $min, int $max): int => mt_rand($min, $max);

    [$anna, $ben] = [User::factory()->create(), User::factory()->create()];
    $albums = [
        Album::factory()->for($anna, 'owner')->create(['photo_order' => 'manual']),
        Album::factory()->for($ben, 'owner')->create(['photo_order' => 'title_desc']),
        Album::factory()->for($anna, 'owner')->create(['photo_order' => 'taken_asc']),
        Album::inbox($anna),
        Album::inbox($ben),
        Album::pageImages($anna),
    ];
    $collections = [
        Album::factory()->collection()->for($anna, 'owner')->create(['photo_order' => 'manual']),
        Album::factory()->collection()->for($ben, 'owner')->create(['photo_order' => 'title_desc']),
    ];

    $photos = [];
    for ($i = 0; $i < 8; $i++) {
        $photos[] = $photo = Photo::factory()->create([
            'album_id' => $albums[$random(0, 5)]->id,
            'sort_order' => $random(0, 6),
            'title' => 'Photo '.$random(1, 9),
            'taken_at' => $random(0, 2) === 0 ? null : now()->startOfDay()->subDays($random(1, 5)),
            'uploader_id' => [null, $anna->id, $ben->id][$random(0, 2)],
        ]);

        foreach ($collections as $collection) {
            if ($random(0, 2) === 0) {
                DB::table('collection_photo')->insert(['album_id' => $collection->id, 'photo_id' => $photo->id, 'sort_order' => $random(0, 6)]);
            }
        }

        // Some in the trash, without passing covers on.
        if ($random(0, 6) === 0) {
            DB::table('photos')->where('id', $photo->id)->update(['deleted_at' => now()]);
        }
    }

    foreach ([...$albums, ...$collections] as $album) {
        $inAlbum = $album->isCollection()
            ? DB::table('collection_photo')->where('album_id', $album->id)->orderBy('photo_id')->pluck('photo_id')->all()
            : DB::table('photos')->where('album_id', $album->id)->orderBy('id')->pluck('id')->all();
        $cover = $inAlbum !== [] && $random(0, 2) > 0 ? $inAlbum[$random(0, count($inAlbum) - 1)] : null;
        DB::table('albums')->where('id', $album->id)->update(['cover_photo_id' => $cover, 'deleted_at' => $random(0, 7) === 0 ? now() : null]);
    }

    mt_srand();

    return [
        'albums' => array_map(fn (Album $album) => Album::withTrashed()->find($album->id), $albums),
        'collections' => array_map(fn (Album $album) => Album::withTrashed()->find($album->id), $collections),
        'photos' => array_map(fn (Photo $photo) => Photo::withTrashed()->find($photo->id), $photos),
        'random' => $random,
    ];
}

/**
 * What Album::addPhotos() does, photo by photo: a collection refers to each
 * one, an album takes each one over.
 *
 * @param  list<int>  $ids
 */
function addPhotosOneByOne(Album $album, array $ids): void
{
    if (! $album->isCollection()) {
        foreach (array_unique($ids) as $id) {
            Photo::withTrashed()->findOrFail($id)->moveToAlbum($album);
        }

        return;
    }

    $ids = array_values(array_diff($ids, $album->photos()->pluck('photos.id')->all()));
    $next = (int) $album->photos()->max('collection_photo.sort_order');

    foreach ($ids as $i => $id) {
        $album->photos()->attach($id, ['sort_order' => $next + $i + 1]);
    }
}

/**
 * What Album::removePhotos() does, photo by photo: a collection lets go of
 * them, an album sends each to the "Unsorted uploads" of its uploader.
 *
 * @param  Collection<int, Photo>  $photos
 * @return array{removed: int, kept: int}
 */
function removePhotosOneByOne(Album $album, Collection $photos): array
{
    if ($album->isCollection()) {
        $removable = $photos->filter(fn (Photo $photo) => $album->photos()->whereKey($photo->id)->exists());
        $album->photos()->detach($removable->modelKeys());
        ActivityLog::photosRemoved($album, $removable->count());

        return ['removed' => $removable->count(), 'kept' => 0];
    }

    $here = $photos->filter(fn (Photo $photo) => $photo->album_id === $album->id)->load('uploader');
    [$movable, $kept] = $here->partition(fn (Photo $photo) => ($photo->uploader ?? $album->owner) !== null);

    foreach ($movable as $photo) {
        $photo->moveToAlbum(Album::inbox($photo->uploader ?? $album->owner));
    }

    ActivityLog::photosRemoved($album, $movable->count());

    return ['removed' => $movable->count(), 'kept' => $kept->count()];
}

/**
 * Bulk tagging, photo by photo: how many photos had no room for every tag.
 *
 * @param  iterable<Photo>  $photos
 * @param  list<mixed>  $names
 */
function addTagsOneByOne(iterable $photos, array $names, User $user): int
{
    $full = 0;

    foreach ($photos as $photo) {
        $current = $photo->tags()->pluck('normalized')->all();
        $predefined = collect(SiteSettings::predefinedTags())->mapWithKeys(fn (string $name) => [Tag::normalize($name) => $name])->all();
        $ids = [];
        $fits = true;

        foreach (Tagging::uniqueNames($names) as $name) {
            $key = Tag::normalize($name);

            if (in_array($key, $current, true) || ! (SiteSettings::allowsCustomTags() || isset($predefined[$key]))) {
                continue;
            }

            if (count($current) >= Tagging::MAX_PER_ITEM) {
                $fits = false;

                continue;
            }

            $current[] = $key;
            $ids[] = Tag::firstOrCreate(['normalized' => $key], ['name' => $predefined[$key] ?? $name, 'created_by' => $user->id])->id;
        }

        $photo->tags()->syncWithoutDetaching($ids);
        $full += $fits ? 0 : 1;
    }

    return $full;
}

/**
 * Bulk untagging, photo by photo: how many photos had any of the tags.
 *
 * @param  iterable<Photo>  $photos
 * @param  list<mixed>  $names
 */
function removeTagsOneByOne(iterable $photos, array $names): int
{
    $changed = 0;

    foreach ($photos as $photo) {
        $keys = array_map(Tag::normalize(...), Tagging::uniqueNames($names));
        $ids = $photo->tags()->whereIn('normalized', $keys)->pluck('tags.id')->all();

        if ($ids !== []) {
            $photo->tags()->detach($ids);
            Tag::query()->whereKey($ids)->doesntHave('albums')->doesntHave('photos')->delete();
            $changed++;
        }
    }

    return $changed;
}

/**
 * How many queries each further item costs $work, which makes its own items:
 * called with a number of them, it returns the closure to count.
 */
function queriesPerItem(Closure $work): float
{
    // What is read once per process is read here.
    $work(5)();
    $few = countQueries($work(5));

    return (countQueries($work(25)) - $few) / 20;
}

/**
 * An outcome without the covers an album has between two photos, which a
 * batch skips: what listeners that change albums themselves saw and logged.
 *
 * @param  array<string, mixed>  $outcome
 * @return array<string, mixed>
 */
function withoutPassingCovers(array $outcome): array
{
    $outcome['events'] = array_map(fn (array $event) => collect($event)->except('cover')->all(), $outcome['events']);
    $outcome['activity'] = array_values(array_filter($outcome['activity'], fn (array $entry) => $entry['type'] !== ActivityType::Updated));

    return $outcome;
}

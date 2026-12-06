<?php

use App\Models\Album;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A photo belongs to exactly one album (`photos.album_id`), the album that
 * owns its file. Albums that only grouped photos owned elsewhere become
 * collections, which keep the old many-to-many table under a new name
 * (`collection_photo`).
 *
 * For every photo that was in several albums:
 *  - the owner is the first of: a real album before a system album ("Unsorted
 *    uploads", "Page images"), a live album before a trashed one, the album it
 *    was added to first, the lowest album id;
 *  - its other memberships in real albums become collection memberships;
 *  - memberships in system albums are dropped (a system album is only a
 *    waiting room; pages show photos by id, not through the album).
 *
 * An album left owning no photos, but with members, turns into a collection
 * in place: same id, slug, share link, guests, collaborators and password. An
 * album that owns photos and also had members gets a companion collection
 * inside it, with a copy of its settings, shares, collaborators and tags (not
 * its guests: their links are single-use hashes) for the photos it only
 * referenced. The album's share link opens the companion too
 * (Album::COMPANION_TOKEN_SUFFIX), so links sent earlier still show every photo.
 *
 * Photos in no album at all move to their uploader's "Unsorted uploads". The
 * migration stops with an error, and the schema stays as it is, if a photo is
 * left without an album or a membership is unaccounted for. It can be run
 * again after it stopped halfway. Files are moved by the next migration.
 *
 * Not run in one transaction: on SQLite, changing `photos` rebuilds the table,
 * and only with foreign keys off (which SQLite ignores inside a transaction)
 * does dropping the old table leave the rows that point at photos alone.
 */
return new class extends Migration
{
    private const CHUNK = 500;

    public $withinTransaction = false;

    public function up(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        if (Schema::hasTable('album_photo')) {
            Schema::withoutForeignKeyConstraints(fn () => $this->addSchema());
            $this->convert();

            Schema::drop('album_photo');
        }

        // Also when an earlier run stopped right after dropping album_photo.
        if ($this->albumIdIsNullable()) {
            Schema::withoutForeignKeyConstraints(fn () => Schema::table('photos', fn (Blueprint $table) => $table->foreignId('album_id')->nullable(false)->change()));
        }
    }

    private function albumIdIsNullable(): bool
    {
        $column = collect(Schema::getColumns('photos'))->firstWhere('name', 'album_id');

        return $column !== null && $column['nullable'];
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => $this->restoreSchema());
    }

    private function restoreSchema(): void
    {
        Schema::create('album_photo', function (Blueprint $table) {
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['album_id', 'photo_id']);
            $table->index('photo_id');
            $table->index(['album_id', 'sort_order']);
        });

        DB::table('photos')->orderBy('id')->chunkById(self::CHUNK, function ($photos) {
            DB::table('album_photo')->insert($photos->map(fn ($photo) => [
                'album_id' => $photo->album_id,
                'photo_id' => $photo->id,
                'sort_order' => $photo->sort_order,
                'created_at' => $photo->created_at ?? now(),
            ])->all());
        });

        DB::table('collection_photo')->orderBy('photo_id')->orderBy('album_id')->chunk(self::CHUNK, function ($rows) {
            DB::table('album_photo')->insertOrIgnore($rows->map(fn ($row) => (array) $row)->all());
        });

        Schema::dropIfExists('collection_photo');

        Schema::table('photos', function (Blueprint $table) {
            $table->dropIndex(['album_id', 'sort_order']);
            $table->dropConstrainedForeignId('album_id');
            $table->dropColumn('sort_order');
        });

        Schema::table('albums', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }

    private function addSchema(): void
    {
        if (! Schema::hasColumn('albums', 'kind')) {
            Schema::table('albums', function (Blueprint $table) {
                $table->string('kind', 16)->default('album')->index();
            });
        }

        if (! Schema::hasColumn('photos', 'album_id')) {
            Schema::table('photos', function (Blueprint $table) {
                // Never cascades: deleting an album must not delete its photos (and their files) silently.
                $table->foreignId('album_id')->nullable()->after('id')->constrained()->restrictOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->index(['album_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('collection_photo')) {
            Schema::create('collection_photo', function (Blueprint $table) {
                $table->foreignId('album_id')->constrained()->cascadeOnDelete();
                $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamp('created_at')->useCurrent();
                $table->primary(['album_id', 'photo_id']);
                $table->index('photo_id');
                $table->index(['album_id', 'sort_order']);
            });
        }
    }

    private function convert(): void
    {
        $albums = DB::table('albums')->get(['id', 'system_album', 'deleted_at'])->keyBy('id');
        $links = ['owners' => 0, 'collections' => 0, 'dropped' => 0];

        $this->assignOwners($albums, $links);

        $this->placeOrphans();
        $this->sortOutAlbums($albums);

        if (DB::table('photos')->whereNull('album_id')->exists()) {
            throw new RuntimeException('Some photos are in no album after the migration; nothing was removed. Fix the data and run it again.');
        }

        // Each membership must survive in the same album (turned collection) or in its companion.
        $missing = DB::table('album_photo')
            ->join('photos', 'photos.id', '=', 'album_photo.photo_id')
            ->whereColumn('album_photo.album_id', '!=', 'photos.album_id')
            ->whereNotExists(fn ($query) => $query->from('collection_photo')
                ->whereColumn('collection_photo.photo_id', 'album_photo.photo_id')
                ->where(fn ($in) => $in
                    ->whereColumn('collection_photo.album_id', 'album_photo.album_id')
                    ->orWhereIn('collection_photo.album_id', fn ($companions) => $companions->from('albums as companions')
                        ->select('companions.id')
                        ->whereColumn('companions.parent_id', 'album_photo.album_id')
                        ->where('companions.kind', 'collection'))))
            ->whereExists(fn ($query) => $query->from('albums')
                ->whereColumn('albums.id', 'album_photo.album_id')
                ->whereNull('albums.system_album'))
            ->count();

        if ($missing > 0) {
            throw new RuntimeException("{$missing} album memberships would be lost; nothing was removed.");
        }

        Log::info('Photos moved into one album each.', $links);
    }

    /**
     * Gives every photo that has memberships its owner album and sort order,
     * and copies its other memberships in real albums to collection_photo
     * (still under the old album id, see sortOutAlbums()).
     *
     * @param  Collection<array-key, stdClass>  $albums
     * @param  array<string, int>  $links
     */
    private function assignOwners($albums, array &$links): void
    {
        $rows = DB::table('album_photo')
            ->join('photos', 'photos.id', '=', 'album_photo.photo_id')
            ->whereNull('photos.album_id')
            ->orderBy('album_photo.photo_id')
            ->select('album_photo.*')
            ->cursor();

        $group = [];

        foreach ($rows as $row) {
            if ($group !== [] && $group[0]->photo_id !== $row->photo_id) {
                $this->ownOnePhoto($group, $albums, $links);
                $group = [];
            }

            $group[] = $row;
        }

        if ($group !== []) {
            $this->ownOnePhoto($group, $albums, $links);
        }
    }

    /**
     * The first real, live album of one photo's links (oldest first) becomes its owner;
     * its other real albums become collection links.
     *
     * @param  non-empty-list<object>  $group
     * @param  Collection<array-key, stdClass>  $albums
     * @param  array<string, int>  $links
     */
    private function ownOnePhoto(array $group, Collection $albums, array &$links): void
    {
        usort($group, fn ($a, $b) => [
            $albums[$a->album_id]->system_album !== null,
            $albums[$a->album_id]->deleted_at !== null,
            (string) $a->created_at,
            $a->album_id,
        ] <=> [
            $albums[$b->album_id]->system_album !== null,
            $albums[$b->album_id]->deleted_at !== null,
            (string) $b->created_at,
            $b->album_id,
        ]);

        $owner = array_shift($group);

        DB::table('photos')->where('id', $owner->photo_id)->update(['album_id' => $owner->album_id, 'sort_order' => $owner->sort_order]);
        $links['owners']++;

        foreach ($group as $link) {
            if ($albums[$link->album_id]->system_album !== null) {
                $links['dropped']++;

                continue;
            }

            DB::table('collection_photo')->insertOrIgnore((array) $link);
            $links['collections']++;
        }
    }

    /** Photos that were in no album (they should not exist) wait in their uploader's "Unsorted uploads". */
    private function placeOrphans(): void
    {
        $inboxes = [];

        // By id, not by page: each update takes the photo out of the query.
        DB::table('photos')->whereNull('album_id')->eachById(function ($photo) use (&$inboxes) {
            $inboxes[$photo->uploader_id ?? 0] ??= $this->inboxFor($photo->uploader_id);

            DB::table('photos')->where('id', $photo->id)->update(['album_id' => $inboxes[$photo->uploader_id ?? 0]]);
        }, self::CHUNK);
    }

    private function inboxFor(?int $ownerId): int
    {
        $existing = DB::table('albums')->where('system_album', 'inbox')
            ->when($ownerId === null, fn ($query) => $query->whereNull('owner_id'), fn ($query) => $query->where('owner_id', $ownerId))
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        $id = DB::table('albums')->insertGetId([
            'owner_id' => $ownerId,
            'title' => __('Unsorted uploads'),
            'slug' => 'unsorted-uploads-'.Str::lower(Str::random(6)),
            'description' => __('Photos uploaded before they were added to an album. Add them to an album, then they leave this one.'),
            'visibility' => 'private',
            'system_album' => 'inbox',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->refreshTreePath($id);

        return $id;
    }

    /**
     * Albums that kept members but own nothing (and have no sub-albums) become collections; albums that
     * own photos and kept members hand the members to a companion collection.
     * Covers of albums that point at photos owned elsewhere are reset.
     *
     * @param  Collection<array-key, stdClass>  $albums
     */
    private function sortOutAlbums($albums): void
    {
        $memberAlbums = DB::table('collection_photo')->distinct()->pluck('album_id');

        foreach ($memberAlbums as $albumId) {
            $owns = DB::table('photos')->where('album_id', $albumId)->exists();

            // An album with sub-albums stays an album (nothing sits inside a collection): its members go to a companion.
            if (! $owns && ! DB::table('albums')->where('parent_id', $albumId)->exists()) {
                DB::table('albums')->where('id', $albumId)->update(['kind' => 'collection']);

                continue;
            }

            if (DB::table('albums')->where('id', $albumId)->value('kind') === 'collection') {
                continue;
            }

            DB::transaction(function () use ($albumId) {
                $companionId = $this->createCompanion($albumId);

                DB::table('collection_photo')->where('album_id', $albumId)->update(['album_id' => $companionId]);

                DB::table('albums')->where('id', $companionId)->update([
                    'cover_photo_id' => DB::table('collection_photo')->where('album_id', $companionId)->orderBy('sort_order')->orderBy('photo_id')->value('photo_id'),
                ]);
            });
        }

        // An album's cover must be one of its own photos.
        DB::table('albums')->where('kind', 'album')->whereNotNull('cover_photo_id')->eachById(function ($album) {
            $owned = DB::table('photos')->where('id', $album->cover_photo_id)->where('album_id', $album->id)->exists();

            if (! $owned) {
                DB::table('albums')->where('id', $album->id)->update([
                    'cover_photo_id' => DB::table('photos')->where('album_id', $album->id)->whereNull('deleted_at')->orderBy('sort_order')->orderBy('id')->value('id'),
                ]);
            }
        }, self::CHUNK);
    }

    private function createCompanion(int $albumId): int
    {
        $album = (array) DB::table('albums')->where('id', $albumId)->first();

        $companion = array_intersect_key($album, array_flip([
            'owner_id', 'created_by', 'description', 'visibility', 'password', 'access_expires_at',
            'allow_downloads', 'tags_apply_to_sub_albums', 'photo_order', 'sort_order',
        ])) + [
            // Inside the album, so its page still leads to these photos.
            'parent_id' => $albumId,
            'title' => $album['title'].' ('.__('Collection').')',
            'slug' => Str::slug($album['title']).'-'.Str::lower(Str::random(6)),
            'kind' => 'collection',
            'share_token' => $album['share_token'] !== null ? $album['share_token'].Album::COMPANION_TOKEN_SUFFIX : null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $id = DB::table('albums')->insertGetId($companion);
        $this->refreshTreePath($id);

        foreach (['album_user', 'album_group', 'album_collaborators', 'album_group_collaborators', 'album_tag'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            DB::table($table)->where('album_id', $albumId)->get()->each(
                fn ($row) => DB::table($table)->insertOrIgnore(['album_id' => $id] + (array) $row),
            );
        }

        return $id;
    }

    /** The same position in the tree as Album::refreshTreePath() would give it. */
    private function refreshTreePath(int $id): void
    {
        $album = DB::table('albums')->where('id', $id)->first();
        $parentPath = $album->parent_id ? (string) DB::table('albums')->where('id', $album->parent_id)->value('tree_path') : '';

        DB::table('albums')->where('id', $id)->update([
            'tree_path' => $parentPath.Album::treeSegment((int) $album->sort_order, (string) $album->title, $id),
        ]);
    }
};

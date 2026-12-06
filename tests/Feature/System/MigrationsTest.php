<?php

use App\Enums\Role as BuiltInRole;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SearchEngines;
use App\Support\SiteSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission as PermissionModel;

beforeEach(fn () => Storage::fake('gallery'));

it('keeps downloads on where an album allowed them before the switch existed, and respects an earlier choice', function (bool $albumAllows, ?bool $chosen, bool $expected, bool $stored) {
    Album::factory()->create(['allow_downloads' => $albumAllows]);
    $chosen === null ? Setting::where('key', SiteSettings::DOWNLOADS_ENABLED)->delete() : Setting::put(SiteSettings::DOWNLOADS_ENABLED, $chosen);

    (require database_path('migrations/2026_11_26_194554_keep_downloads_on_where_albums_allow_them.php'))->up();

    expect(SiteSettings::downloadsEnabled())->toBe($expected)
        ->and(Setting::where('key', SiteSettings::DOWNLOADS_ENABLED)->exists())->toBe($stored);
})->with([
    'an album allows downloads' => [true, null, true, true],
    'no album allows downloads' => [false, null, false, false],
    'the admin already chose off' => [true, false, false, true],
]);

describe('giving every photo one album', function () {
    afterEach(fn () => restoreTestDatabase());

    beforeEach(function () {
        useFileDatabase();
        $this->anna = User::factory()->create();
        $album = fn (string $title, array $attributes = []): Album => Album::factory()->for($this->anna, 'owner')->create(['title' => $title] + $attributes);
        $photo = fn (?User $uploader = null): Photo => Photo::factory()->inAlbum($album('Spare '.fake()->unique()->word()))->create(['uploader_id' => $uploader?->id]);

        $this->shared = User::factory()->create();
        $this->alpha = $album('Alpha', ['visibility' => Visibility::Public, 'allow_downloads' => true]);
        $this->bravo = $album('Bravo');
        $this->charlie = $album('Charlie', ['visibility' => Visibility::Unlisted]);
        $this->trashed = $album('Trashed');
        $this->live = $album('Live');
        $this->delta = $album('Delta', ['visibility' => Visibility::Restricted]);
        $this->delta->sharedUsers()->attach($this->shared);
        $this->child = $album('Child', ['parent_id' => $this->delta->id]);
        $this->echo = $album('Echo');
        $this->inbox = Album::inbox($this->anna);
        $this->trashed->delete();

        [$this->p1, $this->p2, $this->p3, $this->p4, $this->p5, $this->p6, $this->p7, $this->p8] = [$photo(), $photo(), $photo(), $photo(), $photo(), $photo(), $photo($this->anna), $photo()];

        $this->p9 = $photo();
        tagged($this->p1, 'Beach');
        tagged($this->alpha, 'Family');
        DB::table('photo_favorites')->insert(['user_id' => $this->anna->id, 'photo_id' => $this->p1->id, 'created_at' => now(), 'updated_at' => now()]);
        $albumIds = DB::table('albums')->pluck('id')->all();
        // The albums made by the migration copy their shares and tags; these are the rows that were there before.
        $this->childRows = fn (): array => collect(['photo_tag', 'photo_favorites', 'album_tag', 'album_user'])->mapWithKeys(fn (string $table) => [
            $table => DB::table($table)->when(str_starts_with($table, 'album_'), fn ($query) => $query->whereIn('album_id', $albumIds))->count(),
        ])->all();

        $this->migration = photoOwnershipMigration();
        $this->legacy = [
            // Only in one album.
            ['album_id' => $this->alpha->id, 'photo_id' => $this->p1->id, 'sort_order' => 3, 'created_at' => '2026-01-01 10:00:00'],
            // Two albums: the one it was added to first owns it, the other is left with a reference.
            ['album_id' => $this->bravo->id, 'photo_id' => $this->p2->id, 'sort_order' => 1, 'created_at' => '2026-01-01 10:00:00'],
            ['album_id' => $this->charlie->id, 'photo_id' => $this->p2->id, 'sort_order' => 7, 'created_at' => '2026-01-01 11:00:00'],
            // A real album owns before "Unsorted uploads", even when it was added later.
            ['album_id' => $this->inbox->id, 'photo_id' => $this->p3->id, 'sort_order' => 2, 'created_at' => '2026-01-01 09:00:00'],
            ['album_id' => $this->alpha->id, 'photo_id' => $this->p3->id, 'sort_order' => 1, 'created_at' => '2026-01-01 12:00:00'],
            // A live album owns before one in the trash.
            ['album_id' => $this->trashed->id, 'photo_id' => $this->p4->id, 'sort_order' => 1, 'created_at' => '2026-01-01 08:00:00'],
            ['album_id' => $this->live->id, 'photo_id' => $this->p4->id, 'sort_order' => 5, 'created_at' => '2026-01-01 13:00:00'],
            // An album with sub-albums that only refers to a photo.
            ['album_id' => $this->echo->id, 'photo_id' => $this->p5->id, 'sort_order' => 1, 'created_at' => '2026-01-01 10:00:00'],
            ['album_id' => $this->delta->id, 'photo_id' => $this->p5->id, 'sort_order' => 1, 'created_at' => '2026-01-01 11:00:00'],
            // An album that owns photos and also refers to one.
            ['album_id' => $this->bravo->id, 'photo_id' => $this->p6->id, 'sort_order' => 4, 'created_at' => '2026-01-01 09:00:00'],
            ['album_id' => $this->alpha->id, 'photo_id' => $this->p6->id, 'sort_order' => 4, 'created_at' => '2026-01-01 14:00:00'],
            // The album that owns p9 is not the one that comes first in alpha's references (sort order 1).
            ['album_id' => $this->echo->id, 'photo_id' => $this->p9->id, 'sort_order' => 1, 'created_at' => '2026-01-01 08:00:00'],
            ['album_id' => $this->alpha->id, 'photo_id' => $this->p9->id, 'sort_order' => 1, 'created_at' => '2026-01-01 15:00:00'],
            // p7 and p8 are in no album at all.
        ];
        downgradeToAlbumPhotoLinks($this->migration, $this->legacy);

        // Alpha and Bravo show p2, which only Bravo owns after the upgrade.
        foreach ([$this->alpha->id => $this->p2->id, $this->bravo->id => $this->p2->id] as $album => $cover) {
            DB::table('albums')->where('id', $album)->update(['cover_photo_id' => $cover]);
        }

        $this->kindOf = fn (Album $album): string => DB::table('albums')->where('id', $album->id)->value('kind');
        $this->ownerOf = fn (Photo $photo): int => DB::table('photos')->where('id', $photo->id)->value('album_id');
        $this->collectionsOf = fn (Photo $photo): array => DB::table('collection_photo')->where('photo_id', $photo->id)->orderBy('album_id')->pluck('album_id')->all();
        $this->companionOf = fn (Album $album): ?object => DB::table('albums')->where('kind', 'collection')->where('title', $album->title.' (Collection)')->first();
    });

    it('keeps a photo in the one album it was in, in its place', function () {
        $this->migration->up();

        expect(($this->ownerOf)($this->p1))->toBe($this->alpha->id)
            ->and(DB::table('photos')->where('id', $this->p1->id)->value('sort_order'))->toBe(3)
            ->and(($this->collectionsOf)($this->p1))->toBe([])
            ->and(Schema::hasTable('album_photo'))->toBeFalse();
    });

    it('lets the album a photo was added to first own it, a real album before a system album, a live one before one in the trash', function () {
        $this->migration->up();

        expect(($this->ownerOf)($this->p2))->toBe($this->bravo->id)
            ->and(DB::table('photos')->where('id', $this->p2->id)->value('sort_order'))->toBe(1)
            ->and(($this->ownerOf)($this->p3))->toBe($this->alpha->id)
            ->and(DB::table('photos')->where('id', $this->p3->id)->value('sort_order'))->toBe(1)
            ->and(($this->ownerOf)($this->p4))->toBe($this->live->id);
    });

    it('drops the membership in "Unsorted uploads", which is only a waiting room', function () {
        $this->migration->up();

        expect(($this->collectionsOf)($this->p3))->toBe([])
            ->and(($this->kindOf)($this->inbox))->toBe('album')
            ->and(DB::table('collection_photo')->where('album_id', $this->inbox->id)->exists())->toBeFalse();
    });

    it('turns an album that owns nothing but still refers to photos into a collection in place', function () {
        $before = (array) DB::table('albums')->where('id', $this->charlie->id)->first();

        $this->migration->up();

        $after = (array) DB::table('albums')->where('id', $this->charlie->id)->first();

        expect($after['kind'])->toBe('collection')
            ->and(array_diff_assoc($after, $before))->toBe(['kind' => 'collection'])
            ->and(($this->collectionsOf)($this->p2))->toBe([$this->charlie->id])
            ->and(($this->kindOf)($this->trashed))->toBe('collection')
            ->and(($this->collectionsOf)($this->p4))->toBe([$this->trashed->id])
            ->and(DB::table('albums')->where('id', $this->trashed->id)->value('deleted_at'))->not->toBeNull()
            // A collection keeps its cover: it shows photos of other albums.
            ->and(DB::table('albums')->where('id', $this->bravo->id)->value('cover_photo_id'))->toBe($this->p2->id);
    });

    it('gives an album that owns photos and also referred to others a companion collection for the references', function () {
        $this->migration->up();

        $companion = ($this->companionOf)($this->alpha);

        expect(($this->kindOf)($this->alpha))->toBe('album')
            ->and($companion)->not->toBeNull()
            ->and($companion->owner_id)->toBe($this->anna->id)
            ->and($companion->visibility)->toBe('public')
            ->and((bool) $companion->allow_downloads)->toBeTrue()
            ->and($companion->tree_path)->not->toBeNull()
            ->and(($this->ownerOf)($this->p6))->toBe($this->bravo->id)
            ->and(($this->collectionsOf)($this->p6))->toBe([$companion->id])
            ->and(DB::table('collection_photo')->where('album_id', $this->alpha->id)->exists())->toBeFalse();
    });

    it('keeps an album with sub-albums an album and gives its references to a companion collection', function () {
        $this->migration->up();

        $companion = ($this->companionOf)($this->delta);

        expect(($this->kindOf)($this->delta))->toBe('album')
            ->and(DB::table('albums')->where('id', $this->child->id)->value('parent_id'))->toBe($this->delta->id)
            ->and(($this->ownerOf)($this->p5))->toBe($this->echo->id)
            ->and(($this->collectionsOf)($this->p5))->toBe([$companion->id])
            ->and($companion->visibility)->toBe('restricted')
            ->and(DB::table('album_user')->where('album_id', $companion->id)->pluck('user_id')->all())->toBe([$this->shared->id]);
    });

    it('moves photos in no album to the "Unsorted uploads" of their uploader, made when needed', function () {
        $this->migration->up();

        $nobodys = DB::table('albums')->where('system_album', 'inbox')->whereNull('owner_id')->first();

        expect(($this->ownerOf)($this->p7))->toBe($this->inbox->id)
            ->and($nobodys)->not->toBeNull()
            ->and($nobodys->tree_path)->not->toBeNull()
            ->and(($this->ownerOf)($this->p8))->toBe($nobodys->id);
    });

    it('resets a cover to a photo the album owns', function () {
        $this->migration->up();

        // Alpha showed p2, which Bravo owns now; its own photos are p3 (first) and p1.
        expect(DB::table('albums')->where('id', $this->alpha->id)->value('cover_photo_id'))->toBe($this->p3->id);
    });

    it('loses no membership in a real album', function () {
        $this->migration->up();

        $systemAlbumIds = DB::table('albums')->whereNotNull('system_album')->pluck('id')->all();
        $lost = collect($this->legacy)->reject(fn (array $link): bool => in_array($link['album_id'], $systemAlbumIds, true))->filter(function (array $link): bool {
            $album = Album::withTrashed()->find($link['album_id']);
            $companion = ($this->companionOf)($album);
            $owns = DB::table('photos')->where('id', $link['photo_id'])->value('album_id') === $link['album_id'];
            $refers = DB::table('collection_photo')->where('photo_id', $link['photo_id'])->whereIn('album_id', array_filter([$link['album_id'], $companion?->id]))->exists();

            return ! $owns && ! $refers;
        });

        expect($lost)->toHaveCount(0)
            ->and(DB::table('photos')->whereNull('album_id')->count())->toBe(0);
    });

    it('keeps every row that points at a photo or an album, with the foreign keys on', function () {
        $rows = ($this->childRows)();

        expect(DB::selectOne('PRAGMA foreign_keys')->foreign_keys)->toBe(1)
            ->and($rows)->each->toBeGreaterThan(0);

        $this->migration->up();

        expect(Schema::hasTable('album_photo'))->toBeFalse()
            ->and(($this->childRows)())->toBe($rows)
            ->and(DB::table('albums')->where('id', $this->alpha->id)->value('cover_photo_id'))->not->toBeNull();
    });

    it('makes the owner album required, and does so again after a run that stopped when album_photo was dropped', function () {
        $isRequired = fn (): bool => ! collect(Schema::getColumns('photos'))->firstWhere('name', 'album_id')['nullable'];
        $this->migration->up();
        $rows = ($this->childRows)();

        Schema::withoutForeignKeyConstraints(fn () => Schema::table('photos', fn (Blueprint $table) => $table->foreignId('album_id')->nullable()->change()));
        expect($isRequired())->toBeFalse();

        $this->migration->up();

        expect($isRequired())->toBeTrue()
            ->and(($this->childRows)())->toBe($rows)
            ->and(DB::table('photos')->whereNull('album_id')->count())->toBe(0);
    });

    it('counts a membership as lost per album, not per photo, and stops without removing anything', function () {
        // A run that stopped halfway: p2 already belongs to bravo, and a collection of echo shows it, but charlie's link was never copied.
        interruptAfterOwners($this->migration, [$this->p2->id => $this->bravo->id]);
        DB::table('collection_photo')->insert(['album_id' => $this->echo->id, 'photo_id' => $this->p2->id, 'sort_order' => 0]);

        expect(fn () => $this->migration->up())->toThrow(RuntimeException::class, 'album memberships would be lost')
            ->and(Schema::hasTable('album_photo'))->toBeTrue();
    });

    it('accepts a membership that a collection inside the album keeps', function () {
        interruptAfterOwners($this->migration, [$this->p2->id => $this->bravo->id]);
        $inside = Album::factory()->collection()->for($this->anna, 'owner')->create(['parent_id' => $this->charlie->id]);
        DB::table('collection_photo')->insert(['album_id' => $inside->id, 'photo_id' => $this->p2->id, 'sort_order' => 0]);

        $this->migration->up();

        expect(Schema::hasTable('album_photo'))->toBeFalse();
    });

    it('puts the companion collection inside its album, derives its share link and makes the first photo its cover', function () {
        DB::table('albums')->where('id', $this->alpha->id)->update(['share_token' => 'alpha-token']);

        $this->migration->up();

        $companion = ($this->companionOf)($this->alpha);

        expect($companion->parent_id)->toBe($this->alpha->id)
            ->and($companion->share_token)->toBe('alpha-token'.Album::COMPANION_TOKEN_SUFFIX)
            ->and($companion->share_token)->toBe('alpha-token-c')
            // p9 comes before p6 in the order alpha kept them in.
            ->and(DB::table('collection_photo')->where('album_id', $companion->id)->orderBy('sort_order')->pluck('photo_id')->all())->toBe([$this->p9->id, $this->p6->id])
            ->and($companion->cover_photo_id)->toBe($this->p9->id)
            ->and(DB::table('albums')->where('id', $this->alpha->id)->value('share_token'))->toBe('alpha-token')
            ->and(($this->companionOf)($this->bravo))->toBeNull()
            ->and(DB::table('albums')->where('id', $this->bravo->id)->value('share_token'))->toBeNull();
    });

    it('places orphans and resets covers in more rows than one chunk, skipping none', function () {
        $chunk = (new ReflectionClassConstant($this->migration, 'CHUNK'))->getValue();
        $rows = $chunk * 2 + 1;
        $stray = fn (int $number): array => ['title' => "Stray {$number}", 'slug' => "stray-{$number}", 'visibility' => 'private', 'cover_photo_id' => $this->p2->id, 'created_at' => now(), 'updated_at' => now()];

        foreach (array_chunk(range(1, $rows), 100) as $numbers) {
            DB::table('photos')->insert(array_map(fn (int $number): array => ['title' => "Orphan {$number}", 'created_at' => now(), 'updated_at' => now()], $numbers));
            DB::table('albums')->insert(array_map($stray, $numbers));
        }

        $this->migration->up();

        expect(DB::table('photos')->whereNull('album_id')->count())->toBe(0)
            ->and(DB::table('photos')->where('title', 'like', 'Orphan %')->where('album_id', ($this->ownerOf)($this->p8))->count())->toBe($rows)
            ->and(DB::table('albums')->where('slug', 'like', 'stray-%')->where('cover_photo_id', $this->p2->id)->count())->toBe(0);
    });

    it('can be run again without changing anything', function () {
        $this->migration->up();
        $state = fn (): array => [
            DB::table('photos')->orderBy('id')->pluck('album_id', 'id')->all(),
            DB::table('collection_photo')->orderBy('album_id')->orderBy('photo_id')->get()->map(fn (object $row): array => [$row->album_id, $row->photo_id])->all(),
            DB::table('albums')->orderBy('id')->pluck('kind', 'id')->all(),
        ];
        $upgraded = $state();

        $this->migration->up();
        expect($state())->toBe($upgraded);
    });
});

it('moves other people\'s photos out of a former site-wide system album when upgrading', function () {
    [$anna, $ben] = [User::factory()->create(), User::factory()->create()];
    $shared = Album::inbox($anna); // the old site-wide album, owned by whoever needed it first
    $annas = Photo::factory()->inAlbum($shared)->create(['uploader_id' => $anna->id]);
    $bens = Photo::factory()->inAlbum($shared)->create(['uploader_id' => $ben->id]);
    $shared->updateQuietly(['cover_photo_id' => $bens->id]);
    $ownership = photoOwnershipMigration();
    downgradeToAlbumPhotoLinks($ownership, [
        ['album_id' => $shared->id, 'photo_id' => $annas->id, 'sort_order' => 1],
        ['album_id' => $shared->id, 'photo_id' => $bens->id, 'sort_order' => 2],
    ]);

    (require database_path('migrations/2026_11_14_215133_give_everyone_their_own_system_albums.php'))->splitSystemAlbums();

    $bensInbox = DB::table('albums')->where('owner_id', $ben->id)->where('system_album', Album::INBOX)->sole();

    expect(DB::table('album_photo')->where('photo_id', $annas->id)->pluck('album_id')->all())->toBe([$shared->id])
        ->and(DB::table('album_photo')->where('photo_id', $bens->id)->pluck('album_id')->all())->toBe([$bensInbox->id])
        ->and(DB::table('albums')->where('id', $shared->id)->value('cover_photo_id'))->toBe($annas->id)
        ->and($bensInbox->cover_photo_id)->toBe($bens->id)
        ->and($bensInbox->tree_path)->not->toBeNull();

    $ownership->up();

    expect($annas->fresh()->album_id)->toBe($shared->id)
        ->and($bens->fresh()->album_id)->toBe($bensInbox->id)
        ->and(Album::inbox($ben)->id)->toBe($bensInbox->id);
});

it('goes on from album columns that an interrupted installation left behind', function () {
    $migration = require database_path('migrations/2026_11_14_100000_add_access_and_ordering_to_albums_table.php');
    $index = fn () => collect(Schema::getIndexes('albums'))->firstWhere('name', 'albums_tree_path_index');
    $album = Album::factory()->create();
    $path = $album->fresh()->tree_path;
    DB::table('albums')->update(['tree_path' => null]);
    Schema::table('albums', fn ($table) => $table->dropIndex('albums_tree_path_index'));

    $migration->up();

    expect($index()['columns'])->toBe(['tree_path'])
        ->and($album->fresh()->tree_path)->toBe($path);

    $migration->up();
    expect($index())->not->toBeNull();
});

it('clears IP addresses and user agents that older versions stored', function () {
    DB::table('sessions')->insert([
        'id' => 'old-session',
        'ip_address' => '203.0.113.7',
        'user_agent' => 'TestBrowser/1.0',
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);

    (require database_path('migrations/2026_11_14_213203_clear_ip_addresses_and_user_agents_from_sessions.php'))->up();

    expect(DB::table('sessions')->sole())
        ->ip_address->toBeNull()
        ->user_agent->toBeNull();
});

it('removes the former comment permissions from existing installations', function () {
    $legacy = collect(['comment', 'moderate comments'])->map(fn (string $name) => PermissionModel::findOrCreate($name));
    Role::findByName(BuiltInRole::User->value)->givePermissionTo($legacy);

    (require database_path('migrations/2026_11_14_224213_remove_unused_tags_favorites_and_comment_permissions.php'))->up();

    expect(PermissionModel::whereIn('name', ['comment', 'moderate comments'])->exists())->toBeFalse()
        ->and(roleGrants(BuiltInRole::User))->toBe([]);
});

it('removes the old static robots.txt on upgrade, unless it was changed', function () {
    $public = sys_get_temp_dir().'/og-public-'.uniqid();
    mkdir($public);

    file_put_contents($public.'/robots.txt', SearchEngines::LEGACY_ROBOTS_FILE);
    expect(SearchEngines::removeLegacyRobotsFile($public))->toBeFalse()
        ->and(file_exists($public.'/robots.txt'))->toBeFalse();

    file_put_contents($public.'/robots.txt', "User-agent: *\nDisallow: /private\n");
    expect(SearchEngines::removeLegacyRobotsFile($public))->toBeTrue()
        ->and(file_exists($public.'/robots.txt'))->toBeTrue();

    unlink($public.'/robots.txt');
    rmdir($public);
});

it('gives every existing account unlimited storage when upgrading, but not accounts made after', function () {
    $migration = require database_path('migrations/2026_11_27_135241_add_storage_quota_to_users_table.php');
    $existing = User::factory()->create();

    $migration->down();
    $migration->up();
    $new = User::factory()->create();

    expect(DB::table('users')->where('id', $existing->id)->value('storage_unlimited'))->toBe(1)
        ->and($existing->fresh()->storage_unlimited)->toBeTrue()
        ->and($existing->fresh()->storage_quota_bytes)->toBeNull()
        ->and($new->fresh()->storage_unlimited)->toBeFalse()
        ->and($new->fresh()->storage_quota_bytes)->toBeNull();
});

it('indexes photos by upload date, and can be run again after an interrupted upgrade or undone', function () {
    $migration = require database_path('migrations/2026_11_30_233835_add_created_at_index_to_photos_table.php');
    $indexes = fn (): int => collect(Schema::getIndexes('photos'))->where('columns', ['created_at', 'deleted_at'])->count();

    expect($indexes())->toBe(1);

    $migration->up();
    expect($indexes())->toBe(1);

    $migration->down();
    expect($indexes())->toBe(0);

    $migration->down();
    expect($indexes())->toBe(0);

    $migration->up();
    expect($indexes())->toBe(1);
});

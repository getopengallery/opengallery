<?php

namespace Tests\Support;

use App\Enums\ActivityType;
use App\Enums\AlbumKind;
use App\Enums\CollaboratorRole;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\AlbumGuest;
use App\Models\Group;
use App\Models\Page;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\AlbumShared;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A gallery for the performance audit. `large()` is big enough to show scaling
 * problems, `small()` has the same shape with less in it, so the growth of a
 * page between the two is visible. Albums and people come from the factories;
 * photos, media rows, pivots and log rows are inserted in bulk, without files:
 * the media rows say that their conversions exist.
 */
final class PerformanceGallery
{
    /** @var Collection<int, Album> */
    public Collection $albums;

    /** A public top-level album with sub-albums and most of the photos. */
    public Album $topAlbum;

    /** A public album four levels down. */
    public Album $deepAlbum;

    public Album $sharedByLinkAlbum;

    public Album $guestAlbum;

    public AlbumGuest $guest;

    /** Restricted to a group of `member`. */
    public Album $restrictedAlbum;

    public User $superAdmin;

    public User $admin;

    public User $moderator;

    public User $uploader;

    /** A plain member with shares, groups, collaborator roles, favorites and notifications. */
    public User $member;

    public Page $page;

    /** @var list<int> */
    public array $photoIds = [];

    private function __construct(
        public readonly string $size,
        private readonly int $topLevel,
        private readonly int $perTop,
        private readonly int $photos,
        private readonly int $topAlbumPhotos,
        private readonly int $tags,
        private readonly int $groups,
        private readonly int $usersPerRole,
        private readonly int $events,
        private readonly int $notifications,
        private readonly int $favorites,
    ) {}

    public static function ofSize(string $size): self
    {
        return $size === 'large' ? self::large() : self::small();
    }

    /** About 50 albums and 2,000 photos. */
    public static function large(): self
    {
        return (new self('large', topLevel: 12, perTop: 3, photos: 2000, topAlbumPhotos: 600, tags: 80, groups: 12, usersPerRole: 8, events: 8000, notifications: 120, favorites: 250))->build();
    }

    /** About 8 albums and 50 photos. */
    public static function small(): self
    {
        return (new self('small', topLevel: 3, perTop: 1, photos: 50, topAlbumPhotos: 15, tags: 8, groups: 2, usersPerRole: 1, events: 200, notifications: 5, favorites: 8))->build();
    }

    private function build(): self
    {
        mt_srand(20261130);

        $this->people();
        $this->buildAlbums();
        $this->buildPhotos();
        $this->buildTags();
        $this->buildAccess();
        $this->buildActivity();
        $this->buildPersonal();
        $this->buildPages();

        return $this;
    }

    private function people(): void
    {
        foreach (Role::cases() as $role) {
            $users = User::factory()->count($this->usersPerRole)->create();
            $users->each(fn (User $user) => $user->assignRole($role->value));

            match ($role) {
                Role::SuperAdmin => $this->superAdmin = $users->first(),
                Role::Admin => $this->admin = $users->first(),
                Role::Moderator => $this->moderator = $users->first(),
                Role::Uploader => $this->uploader = $users->first(),
                Role::User => $this->member = $users->first(),
                default => null,
            };
        }
    }

    private function buildAlbums(): void
    {
        $owners = [$this->admin, $this->moderator, $this->uploader, $this->superAdmin];
        $levels = [Visibility::Public, Visibility::Registered, Visibility::Public, Visibility::Restricted, Visibility::Private, Visibility::Public, Visibility::Unlisted];
        $this->albums = new Collection;

        for ($i = 0; $i < $this->topLevel; $i++) {
            $top = $this->album("Album {$i}", null, $owners[$i % 4], $i === 0 ? Visibility::Public : $levels[$i % 7], $i);

            for ($j = 0; $j < $this->perTop; $j++) {
                $this->album("Album {$i}.{$j}", $top, $owners[($i + $j) % 4], $i === 0 ? Visibility::Public : $levels[($i + $j) % 7], $j);
            }

            $i === 0 ? $this->topAlbum = $top : null;
        }

        $parent = $this->topAlbum;

        foreach (range(1, 3) as $level) {
            $parent = $this->album("Deep {$level}", $parent, $this->admin, Visibility::Public, 90 + $level);
        }

        $this->deepAlbum = $parent;
        $this->sharedByLinkAlbum = $this->album('Shared by link', null, $this->uploader, Visibility::Unlisted, 200);
        $this->restrictedAlbum = $this->album('Restricted', null, $this->uploader, Visibility::Restricted, 201);
        $this->guestAlbum = $this->album('Guests', null, $this->uploader, Visibility::Restricted, 202);
        $this->albums->push(Album::inbox($this->uploader), Album::inbox($this->admin), Album::pageImages($this->admin));
    }

    private function album(string $title, ?Album $parent, User $owner, Visibility $visibility, int $sort): Album
    {
        $album = Album::factory()->visibility($visibility)->create([
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'parent_id' => $parent?->id,
            'owner_id' => $owner->id,
            'sort_order' => $sort,
            'description' => 'A few words about this album, as people write them.',
        ]);
        $this->albums->push($album);

        return $album;
    }

    private function buildPhotos(): void
    {
        $uploaders = [$this->admin->id, $this->uploader->id, $this->moderator->id];
        $start = now()->subDays(400);
        $first = (int) DB::table('photos')->max('id') + 1;
        $photos = [];
        $media = [];
        $links = [];
        $sortable = $this->albums->reject(fn (Album $album) => $album->is($this->topAlbum))->values();

        $collection = $this->album('Showcase', null, $this->admin, Visibility::Public, 203);
        $collection->update(['kind' => AlbumKind::Collection]);

        for ($i = 0; $i < $this->photos; $i++) {
            $id = $first + $i;
            $this->photoIds[] = $id;
            [$width, $height] = [[4032, 3024], [3024, 4032], [6000, 4000], [5472, 3078]][$i % 4];
            $created = $start->copy()->addMinutes($i * 280 * (int) (2000 / $this->photos));
            $album = $i < $this->topAlbumPhotos ? $this->topAlbum : $sortable[$i % $sortable->count()];
            $photos[] = [
                'id' => $id, 'album_id' => $album->id, 'sort_order' => $i, 'uploader_id' => $uploaders[$i % 3], 'title' => "Photo {$i} by the lake", 'description' => $i % 5 === 0 ? 'Early in the morning.' : null,
                'taken_at' => $created->copy()->subDays(3), 'width' => $width, 'height' => $height,
                'exif' => json_encode(['Make' => 'FUJIFILM', 'Model' => 'X-T'.($i % 5), 'FNumber' => '28/10', 'ISOSpeedRatings' => 200, 'ExposureTime' => '1/250', 'FocalLength' => '350/10', 'LensModel' => 'XF35mmF2 R WR', 'DateTimeOriginal' => '2025:10:24 09:30:00']),
                'created_at' => $created, 'updated_at' => $created,
            ];
            $media[] = [
                'model_type' => Photo::class, 'model_id' => $id, 'uuid' => (string) Str::uuid(), 'collection_name' => Photo::COLLECTION,
                'name' => "photo-{$i}", 'file_name' => "photo-{$i}.jpg", 'mime_type' => $i % 10 === 0 ? 'image/png' : 'image/jpeg',
                'disk' => 'gallery', 'conversions_disk' => 'gallery', 'size' => 3_000_000 + ($i * 7919) % 5_000_000,
                'manipulations' => '[]', 'custom_properties' => json_encode(['conversion_sizes' => ['preview' => 320000, 'thumb' => 60000, 'small' => 18000]]),
                'generated_conversions' => json_encode(['preview' => true, 'thumb' => true, 'small' => true]), 'responsive_images' => '[]',
                'order_column' => 1, 'created_at' => $created, 'updated_at' => $created,
            ];

            if ($i % 7 === 0) {
                $links[] = ['album_id' => $collection->id, 'photo_id' => $id, 'sort_order' => $i, 'created_at' => $created];
            }
        }

        $this->insert('photos', $photos);
        $this->insert('media', $media);
        $this->insert('collection_photo', $links);

        $covers = [...array_map(fn (array $photo): array => [$photo['album_id'], $photo['id']], $photos), ...array_map(fn (array $link): array => [$link['album_id'], $link['photo_id']], $links)];

        foreach (collect($covers)->unique(0) as [$albumId, $photoId]) {
            if ($albumId % 3 !== 0) {
                DB::table('albums')->where('id', $albumId)->update(['cover_photo_id' => $photoId]);
            }
        }

        // A few photos and albums in the trash.
        DB::table('photos')->whereIn('id', array_slice($this->photoIds, -max(2, intdiv($this->photos, 100))))->update(['deleted_at' => now()->subDays(2)]);
        $this->topAlbum->refresh();
        $this->deepAlbum->refresh();
    }

    private function buildTags(): void
    {
        $tags = Tag::factory()->count($this->tags)->sequence(fn ($sequence) => ['name' => 'Tag '.$sequence->index])->create()->pluck('id')->all();
        $rows = [];

        foreach ($this->photoIds as $index => $id) {
            foreach ([$index % $this->tags, ($index * 3 + 1) % $this->tags] as $tag) {
                $rows[$id.'-'.$tag] = ['photo_id' => $id, 'tag_id' => $tags[$tag]];
            }
        }

        $this->insert('photo_tag', array_values($rows));
        $this->insert('album_tag', $this->albums->map(fn (Album $album, int $index) => ['album_id' => $album->id, 'tag_id' => $tags[$index % $this->tags]])->all());
    }

    private function buildAccess(): void
    {
        $everyone = User::query()->pluck('id')->all();
        $groups = Group::factory()->count($this->groups)->create();
        $restricted = $this->albums->filter(fn (Album $album) => $album->visibility === Visibility::Restricted)->values();
        $members = [];
        $shares = [];

        foreach ($groups as $index => $group) {
            foreach ($everyone as $position => $id) {
                if (($position + $index) % 2 === 0 || $id === $this->member->id) {
                    $members[] = ['group_id' => $group->id, 'user_id' => $id];
                }
            }

            foreach ($restricted as $position => $album) {
                if (($position + $index) % 3 === 0 || $album->is($this->restrictedAlbum)) {
                    $shares[] = ['album_id' => $album->id, 'group_id' => $group->id];
                }
            }
        }

        $this->insert('group_user', $members);
        $this->insert('album_group', $shares);
        $this->insert('album_user', $restricted->filter(fn (Album $album, int $index) => $index % 2 === 0)->map(fn (Album $album) => ['album_id' => $album->id, 'user_id' => $this->member->id])->values()->all());

        $private = $this->albums->filter(fn (Album $album) => $album->visibility === Visibility::Private && ! $album->isSystem())->values();
        $roles = [CollaboratorRole::Contributor, CollaboratorRole::Organizer, CollaboratorRole::Editor];
        $this->insert('album_collaborators', $private->map(fn (Album $album, int $index) => [
            'album_id' => $album->id, 'user_id' => $this->member->id, 'role' => $roles[$index % 3]->value, 'added_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ])->all());

        $this->guest = AlbumGuest::factory()->for($this->guestAlbum, 'album')->create();
    }

    private function buildActivity(): void
    {
        $users = User::query()->pluck('id')->all();
        $albums = $this->albums->reject(fn (Album $album) => $album->isSystem())->pluck('id')->values()->all();
        $types = [ActivityType::AlbumView, ActivityType::AlbumView, ActivityType::AlbumView, ActivityType::PhotoDownload, ActivityType::Login, ActivityType::Updated, ActivityType::ZipDownload, ActivityType::PhotosUploaded];
        $rows = [];

        for ($i = 0; $i < $this->events; $i++) {
            $type = $types[$i % 8];
            $album = $albums[$i % count($albums)];
            $photo = $this->photoIds[$i % count($this->photoIds)];
            $onPhoto = in_array($type, [ActivityType::PhotoDownload, ActivityType::Updated], true);
            $at = now()->subMinutes((int) ($i * 60 * 24 * 90 / $this->events));
            $rows[] = [
                'type' => $type->value,
                'user_id' => $i % 3 === 0 ? null : $users[$i % count($users)],
                'album_id' => $type === ActivityType::Login || $type === ActivityType::Updated ? null : $album,
                'visitor' => substr(hash('sha256', (string) ($i % 60)), 0, 16),
                'subject_type' => $onPhoto ? Photo::class : null,
                'subject_id' => $onPhoto ? $photo : null,
                'properties' => $type === ActivityType::Updated ? json_encode(['name' => "Photo {$photo}", 'fields' => ['title']]) : json_encode(['count' => 3]),
                'created_at' => $at,
            ];
        }

        $this->insert('activity_events', $rows);
        DB::table('users')->update(['last_login_at' => now()->subDays(2)]);
    }

    private function buildPersonal(): void
    {
        $favorites = [];

        foreach ([$this->member, $this->admin] as $user) {
            foreach (array_slice($this->photoIds, 0, $this->favorites) as $id) {
                $favorites[] = ['user_id' => $user->id, 'photo_id' => $id, 'created_at' => now(), 'updated_at' => now()];
            }
        }

        $this->insert('photo_favorites', $favorites);
        $albums = $this->albums->reject(fn (Album $album) => $album->isSystem())->values();
        $rows = [];

        foreach ([$this->member, $this->admin] as $user) {
            for ($i = 0; $i < $this->notifications; $i++) {
                $album = $albums[$i % $albums->count()];
                $rows[] = [
                    'id' => (string) Str::uuid(), 'type' => AlbumShared::class, 'notifiable_type' => User::class, 'notifiable_id' => $user->id,
                    'data' => json_encode(['format' => 'filament', 'title' => 'Shared', 'data' => ['album' => $album->id, 'slug' => $album->slug, 'title' => $album->title, 'by' => 'Anna']]),
                    'read_at' => $i % 3 === 0 ? null : now(), 'created_at' => now()->subHours($i), 'updated_at' => now()->subHours($i),
                ];
            }
        }

        $this->insert('notifications', $rows);
    }

    private function buildPages(): void
    {
        $this->page = Page::factory()->create(['title' => 'About', 'is_published' => true]);
        Page::factory()->count(max(1, intdiv($this->topLevel, 2)))->create(['is_published' => true]);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}

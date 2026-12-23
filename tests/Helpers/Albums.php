<?php

use App\Enums\AlbumKind;
use App\Enums\CollaboratorRole;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Filament\Resources\Albums\Pages\EditAlbum;
use App\Filament\Resources\Albums\RelationManagers\PhotosRelationManager;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\MembersRelationManager;
use App\Models\Album;
use App\Models\Group;
use App\Models\Photo;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Gives $user (a new member without admin access by default) a direct role on $album. */
function addCollaborator(Album $album, CollaboratorRole $role, ?User $user = null): User
{
    $user ??= User::factory()->create();
    $album->collaborators()->attach($user, ['role' => $role->value]);

    return $user;
}

/** Gives a new group a role on $album; $members join it. */
function addGroupCollaborator(Album $album, CollaboratorRole $role, User ...$members): Group
{
    $group = Group::factory()->create();
    $group->users()->attach(array_map(fn (User $member) => $member->id, $members));
    $album->collaboratorGroups()->attach($group, ['role' => $role->value]);

    return $group;
}

/**
 * A tagged public parent, an album two levels below it and a photo there.
 *
 * @param  array<string, mixed>  $parent
 * @return array{0: Album, 1: Album, 2: Photo}
 */
function albumTree(bool $passesOn, array $parent = []): array
{
    $top = tagged(Album::factory()->visibility(Visibility::Public)->create([...$parent, 'tags_apply_to_sub_albums' => $passesOn]), 'Family');
    $middle = Album::factory()->visibility(Visibility::Public)->create(['parent_id' => $top->id]);
    $bottom = Album::factory()->visibility(Visibility::Public)->create(['parent_id' => $middle->id]);

    return [$top, $bottom, Photo::factory()->inAlbum($bottom)->create()];
}

/** The Livewire test of the album edit page for $album, on its Settings tab (the form); the page opens on Photos without ?relation=settings. */
function albumPage(Album $album): mixed
{
    return Livewire::withQueryParams(['relation' => 'settings'])->test(EditAlbum::class, ['record' => $album->getRouteKey()]);
}

/** The Livewire test of the Photos section on the edit page of $album. */
function albumPhotosSection(Album $album): mixed
{
    return Livewire::test(PhotosRelationManager::class, ['ownerRecord' => $album, 'pageClass' => EditAlbum::class]);
}

/** Creates a sub-album "Day 1" of $parent while signed in as $creator. */
function subAlbumCreatedBy(User $creator, Album $parent): Album
{
    test()->actingAs($creator);

    return Album::create(['title' => 'Day 1', 'parent_id' => $parent->id, 'owner_id' => $parent->owner_id]);
}

/**
 * A signed-in super admin "Ada", a group and a restricted album shared with the group.
 *
 * @return array{0: User, 1: Group, 2: Album}
 */
function groupWithAlbum(): array
{
    $ada = userWithRole(Role::SuperAdmin, ['name' => 'Ada']);
    $group = Group::factory()->create();
    $album = Album::factory()->visibility(Visibility::Restricted)->create();
    $album->sharedGroups()->attach($group);
    test()->actingAs($ada);

    return [$ada, $group, $album];
}

/**
 * Attaches $people to $group through the group's Members section; $tell sends the access notice.
 *
 * @param  list<User>  $people
 */
function addMembers(Group $group, array $people, bool $tell = true): void
{
    Livewire::test(MembersRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])
        ->callAction(TestAction::make('attach')->table(), data: [
            'recordId' => collect($people)->pluck('id')->all(),
            'notify_group_access' => $tell,
        ])
        ->assertHasNoFormErrors();
}

/**
 * A chain of albums, each inside the one before: ["Level 1", "Level 2", ...].
 *
 * @param  array<string, mixed>  $attributes
 * @return list<Album>
 */
function albumChain(int $levels, array $attributes = []): array
{
    $chain = [];

    foreach (range(1, $levels) as $level) {
        $chain[] = Album::factory()->create([...$attributes, 'title' => "Level {$level}", 'parent_id' => $level === 1 ? null : $chain[$level - 2]->id]);
    }

    return $chain;
}

/** What Album::path() has to say: climbs one parent at a time, asking the database for each. */
function climbedPath(Album $album): string
{
    $titles = [$album->title];
    $parentId = $album->parent_id;

    while (count($titles) < 6 && ($parent = Album::query()->whereKey($parentId)->first()) !== null) {
        array_unshift($titles, $parent->title);
        $parentId = $parent->parent_id;
    }

    return implode(' › ', $titles);
}

/** A photo that every album there is contains (all but a new one that owns it are made collections), so that its albums are read as one list. */
function photoInEveryAlbum(): Photo
{
    $owner = Album::factory()->create();
    Album::withTrashed()->whereKeyNot($owner->id)->update(['kind' => AlbumKind::Collection->value]);
    $photo = Photo::factory()->create(['album_id' => $owner->id]);
    $photo->collections()->attach(Album::withTrashed()->whereKeyNot($owner->id)->pluck('id')->all());

    return $photo->fresh();
}

/**
 * The albums above $album, at every level and whether in the trash or not: climbs
 * one parent at a time, asking the database for each.
 *
 * @return list<int>
 */
function climbedIdsAbove(int $albumId): array
{
    $above = [];

    while (($albumId = (int) DB::table('albums')->where('id', $albumId)->value('parent_id')) !== 0 && ! in_array($albumId, $above, true)) {
        $above[] = $albumId;
    }

    return $above;
}

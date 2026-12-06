<?php

use App\Enums\AlbumKind;
use App\Enums\CollaboratorRole;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\AlbumGuest;
use App\Models\Group;
use App\Models\Photo;
use App\Models\User;
use App\Support\AlbumAccess;
use App\Support\Favorites;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** A photo with its files in a new public album. */
function favoritesPublicPhoto(): Photo
{
    return galleryPhoto(Album::factory()->visibility(Visibility::Public)->create());
}

/**
 * Every way a photo can be open or closed to $user (no role, no permissions),
 * and whether they may see it on the site.
 *
 * @return array<string, bool>
 */
function favoriteSituations(): array
{
    return [
        'a public album' => true,
        'a registered album' => true,
        'a private album' => false,
        'a private album that still has a share' => false,
        'an unlisted album' => false,
        'an unlisted album whose link was opened' => true,
        'an unlisted album whose link changed after it was opened' => false,
        'an unlisted album past its end date whose link was opened' => false,
        'a restricted album' => false,
        'a restricted album shared with them' => true,
        'a restricted album shared with their group' => true,
        'a restricted album whose guest code was entered' => true,
        'a restricted album whose guest was removed after the code was entered' => false,
        'a public album with a password' => false,
        'a public album with a password that was entered' => true,
        'a public album with a password that changed after it was entered' => false,
        'a private album with a password that was entered' => false,
        'a restricted album with a password shared with them' => true,
        'a public album past its end date' => false,
        'a restricted album past its end date shared with them' => true,
        'a public album before its end date' => true,
        'an album they work on' => true,
        'an album their group works on' => true,
        'an album below one they work on' => true,
        'a trashed album they work on' => false,
        'their own private album' => true,
        'their own album with a password, past its end date' => true,
        'their own trashed album' => true,
        'a trashed public album' => false,
        'a trashed restricted album shared with them' => false,
        'their upload in a private album' => true,
        'their upload in a trashed album' => true,
        'their upload in no album' => true,
        'no album' => false,
        'a private and a public album' => true,
        'two private albums' => false,
        'a private and a trashed public album' => false,
        'a private and their own trashed album' => true,
        'the trash, from a public album' => false,
        'the trash, from their own album' => false,
        'the trash, uploaded by them' => false,
    ];
}

/** A photo in the situation (a key of favoriteSituations()), seen from $user. */
function favoriteInSituation(string $situation, User $user): Photo
{
    $album = fn (Visibility $visibility, array $attributes = []): Album => Album::factory()->visibility($visibility)->create($attributes);
    $trashed = fn (Album $album): Album => tap($album)->delete();
    $shared = fn (Album $album): Album => tap($album, fn (Album $album) => $album->sharedUsers()->attach($user));
    $own = fn (array $attributes = []): Album => $album(Visibility::Private, ['owner_id' => $user->id, ...$attributes]);
    $group = fn (): Group => tap(Group::factory()->create(), fn (Group $group) => $group->users()->attach($user));
    $workedOn = fn (array $attributes = []): Album => tap($album(Visibility::Private, $attributes), fn (Album $album) => addCollaborator($album, CollaboratorRole::Contributor, $user));
    $opened = fn (Album $album): Album => tap($album, AlbumAccess::unlock(...));
    $unlocked = fn (Visibility $visibility): Album => tap($album($visibility, ['password' => 'secret']), AlbumAccess::rememberPassword(...));
    $guest = fn (Album $album): AlbumGuest => tap(AlbumGuest::factory()->for($album)->create(), AlbumAccess::rememberGuest(...));

    $albums = match ($situation) {
        'a public album', 'the trash, from a public album', 'the trash, uploaded by them' => [$album(Visibility::Public)],
        'a registered album' => [$album(Visibility::Registered)],
        'a private album', 'their upload in a private album' => [$album(Visibility::Private)],
        'a private album that still has a share' => [$shared($album(Visibility::Private))],
        'an unlisted album' => [$album(Visibility::Unlisted)],
        'an unlisted album whose link was opened' => [$opened($album(Visibility::Unlisted))],
        'an unlisted album whose link changed after it was opened' => [tap($opened($album(Visibility::Unlisted)), fn (Album $album) => $album->forceFill(['share_token' => Str::random(40)])->save())],
        'an unlisted album past its end date whose link was opened' => [$opened($album(Visibility::Unlisted, ['access_expires_at' => now()->subDay()]))],
        'a restricted album' => [$album(Visibility::Restricted)],
        'a restricted album shared with them' => [$shared($album(Visibility::Restricted))],
        'a restricted album shared with their group' => [tap($album(Visibility::Restricted), fn (Album $album) => $album->sharedGroups()->attach($group()))],
        'a restricted album whose guest code was entered' => [$guest($album(Visibility::Restricted))->album],
        'a restricted album whose guest was removed after the code was entered' => [tap($guest($album(Visibility::Restricted)), fn (AlbumGuest $guest) => $guest->delete())->album],
        'a public album with a password' => [$album(Visibility::Public, ['password' => 'secret'])],
        'a public album with a password that was entered' => [$unlocked(Visibility::Public)],
        'a public album with a password that changed after it was entered' => [tap($unlocked(Visibility::Public), fn (Album $album) => $album->update(['password' => 'changed']))],
        'a private album with a password that was entered' => [$unlocked(Visibility::Private)],
        'a restricted album with a password shared with them' => [$shared($album(Visibility::Restricted, ['password' => 'secret']))],
        'a public album past its end date' => [$album(Visibility::Public, ['access_expires_at' => now()->subDay()])],
        'a restricted album past its end date shared with them' => [$shared($album(Visibility::Restricted, ['access_expires_at' => now()->subDay()]))],
        'a public album before its end date' => [$album(Visibility::Public, ['access_expires_at' => now()->addDay()])],
        'an album they work on' => [$workedOn()],
        'an album their group works on' => [tap($album(Visibility::Private), fn (Album $album) => addGroupCollaborator($album, CollaboratorRole::Editor, $user))],
        'an album below one they work on' => [$album(Visibility::Private, ['parent_id' => $workedOn()->id])],
        'a trashed album they work on' => [$trashed($workedOn())],
        'their own private album', 'the trash, from their own album' => [$own()],
        'their own album with a password, past its end date' => [$own(['password' => 'secret', 'access_expires_at' => now()->subDay()])],
        'their own trashed album' => [$trashed($own())],
        'a trashed public album' => [$trashed($album(Visibility::Public))],
        'a trashed restricted album shared with them' => [$trashed($shared($album(Visibility::Restricted)))],
        'their upload in a trashed album' => [$trashed($album(Visibility::Private))],
        'their upload in no album', 'no album' => [],
        'a private and a public album' => [$album(Visibility::Private), $album(Visibility::Public)],
        'two private albums' => [$album(Visibility::Private), $album(Visibility::Private)],
        'a private and a trashed public album' => [$album(Visibility::Private), $trashed($album(Visibility::Public))],
        'a private and their own trashed album' => [$trashed($own()), $album(Visibility::Private)],
    };

    $uploader = str_starts_with($situation, 'their upload') || str_ends_with($situation, 'uploaded by them') ? $user->id : null;
    // The first album owns the photo and the others refer to it; a photo "in no album" waits in a private album of its uploader.
    $owner = array_shift($albums) ?? ($uploader ? Album::inbox($user) : Album::factory()->visibility(Visibility::Private)->create());
    $photo = Photo::factory()->create(['title' => $situation, 'uploader_id' => $uploader, 'album_id' => $owner->id]);
    foreach ($albums as $collection) {
        $collection->update(['kind' => AlbumKind::Collection]);
        $collection->addPhotos($photo);
    }

    if (str_starts_with($situation, 'the trash')) {
        $photo->delete();
    }

    return $photo;
}

/**
 * What Favorites::page() has to show, the slow way: every favourite asked for on its own.
 *
 * @return list<int>
 */
function favoritesOneByOne(User $user): array
{
    app()->forgetScopedInstances();

    return $user->favoritePhotos()
        ->orderByPivot('created_at', 'desc')
        ->orderByPivot('id', 'desc')
        ->get()
        ->filter(fn (Photo $photo) => AlbumAccess::canViewPhoto($user, Photo::withTrashed()->findOrFail($photo->id)))
        ->modelKeys();
}

/** Page $page of $user's favourites, as a request of its own. */
function favoritesPage(User $user, int $perPage, int $page = 1): LengthAwarePaginator
{
    app()->forgetScopedInstances();
    request()->merge(['page' => $page]);

    return Favorites::page($user, $perPage);
}

/**
 * Expects the pages of $user's favourites, up to an empty one past the end, to show
 * what asking for every photo on its own gives. Returns the titles they show, in order.
 *
 * @return list<string>
 */
function favoriteTitles(User $user, int $perPage = 4): array
{
    $expected = favoritesOneByOne($user);
    $pages = (int) ceil(count($expected) / $perPage);
    $titles = [];

    for ($number = 1; $number <= $pages + 1; $number++) {
        $page = favoritesPage($user, $perPage, $number);
        $titles = [...$titles, ...$page->getCollection()->pluck('title')->all()];

        expect($page->getCollection()->modelKeys())->toBe(array_slice($expected, ($number - 1) * $perPage, $perPage))
            ->and($page->total())->toBe(count($expected))
            ->and($page->currentPage())->toBe($number)
            ->and($page->perPage())->toBe($perPage)
            ->and($page->lastPage())->toBe(max(1, $pages));
    }

    return $titles;
}

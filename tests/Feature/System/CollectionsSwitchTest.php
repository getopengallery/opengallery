<?php

use App\Actions\AddPhotoToAlbum;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Filament\Resources\Collections\CollectionResource;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Support\AlbumGuests;
use App\Support\PhotoUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('gallery');
    $this->album = frontendPublicAlbum('Summer camp');
    $this->collection = Album::factory()->collection()->visibility(Visibility::Public)->create(['title' => 'Best of']);
    $this->photo = Photo::factory()->inAlbum($this->album)->create();
    $this->collection->addPhotos($this->photo);
});

it('shows collections while they are on', function () {
    $this->get(route('home'))->assertSee('Best of');
    $this->get(route('albums.show', $this->collection))->assertOk();
});

it('hides collections everywhere while they are off, but keeps the photos in their albums', function () {
    config(['gallery.collections_enabled' => false]);

    $this->get(route('home'))->assertDontSee('Best of')->assertSee('Summer camp');
    $this->get(route('albums.show', $this->collection))->assertNotFound();

    actingAsRole(Role::Admin);
    expect(CollectionResource::canAccess())->toBeFalse()
        ->and(Album::listableFor(auth()->user())->whereKey($this->collection->id)->exists())->toBeFalse()
        ->and(Album::listableFor(auth()->user())->whereKey($this->album->id)->exists())->toBeTrue();
});

it('hides a collection from its owner, its share link, its guests and the files only it shows while they are off', function () {
    $owner = User::factory()->create();
    $private = Album::factory()->visibility(Visibility::Private)->create();
    $photo = galleryPhoto($private, name: 'Harbour.jpg', width: 800, height: 600);
    $media = $photo->original();
    $unlisted = Album::factory()->collection()->for($owner, 'owner')->visibility(Visibility::Unlisted)->create(['title' => 'Our trip']);
    $unlisted->addPhotos($photo);
    deliverToMemory();
    $guestToken = basename(AlbumGuests::invite($unlisted, 'guest@example.com'));
    $reachable = fn (): array => [
        $unlisted->fresh()->isVisibleTo($owner),
        $this->get(route('albums.shared', $unlisted->share_token))->getStatusCode(),
        $this->get(route('albums.shared.cover', $unlisted->share_token))->getStatusCode(),
        AlbumGuests::findByToken($unlisted, $guestToken)?->email,
        $this->get(route('media.show', [$media, 'thumb']))->getStatusCode(),
        $photo->fresh()->activeAlbums()->modelKeys(),
    ];

    expect($reachable())->toBe([true, 200, 200, 'guest@example.com', 200, [$private->id, $unlisted->id]]);

    config(['gallery.collections_enabled' => false]);

    expect($reachable())->toBe([false, 404, 404, null, 404, [$private->id]]);
});

it('shows a photo through a collection it is in when its own album is private, until the collection is trashed', function () {
    $private = Album::factory()->create(['visibility' => Visibility::Private]);
    $hidden = Photo::factory()->inAlbum($private)->create();
    $shown = Photo::factory()->inAlbum($private)->create();
    $this->collection->addPhotos($shown);
    $member = frontendMember();

    expect($member->can('view', $hidden))->toBeFalse()
        ->and($member->can('view', $shown))->toBeTrue()
        ->and($member->can('update', $shown))->toBeFalse();

    $this->collection->delete();
    expect($member->can('view', $shown->fresh()))->toBeFalse();
});

it('does not show a photo through a collection nobody may see', function () {
    $private = Album::factory()->create(['visibility' => Visibility::Private]);
    $photo = Photo::factory()->inAlbum($private)->create();
    Album::factory()->collection()->visibility(Visibility::Private)->create()->addPhotos($photo);

    expect(frontendMember()->can('view', $photo))->toBeFalse();
});

it('refuses uploads to a collection, but not to an album', function () {
    $admin = actingAsRole(Role::SuperAdmin);

    expect(PhotoUploads::allows("album:{$this->collection->id}", $admin))->toBeFalse()
        ->and(PhotoUploads::allows("album:{$this->album->id}", $admin))->toBeTrue()
        ->and(fn () => app(AddPhotoToAlbum::class)->handle($this->collection, UploadedFile::fake()->image('lake.jpg')->getPathname(), 'lake.jpg', $admin))
        ->toThrow(InvalidArgumentException::class);

    uploadPhotoInChunks("album:{$this->collection->id}", 'lake.jpg')->assertForbidden();

    expect(Photo::count())->toBe(1);
});

it('lets nobody create an album inside a collection', function () {
    $admin = actingAsRole(Role::Admin);

    expect($admin->can('createSubAlbum', $this->collection))->toBeFalse()
        ->and($admin->can('createSubAlbum', $this->album))->toBeTrue();
});

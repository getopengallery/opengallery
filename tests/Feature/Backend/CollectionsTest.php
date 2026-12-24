<?php

use App\Enums\AlbumKind;
use App\Enums\Role;
use App\Filament\Resources\Albums\AlbumResource;
use App\Filament\Resources\Albums\Pages\CreateAlbum;
use App\Filament\Resources\Albums\Pages\EditAlbum;
use App\Filament\Resources\Albums\Pages\ListAlbums;
use App\Filament\Resources\Collections\CollectionResource;
use App\Filament\Resources\Collections\Pages\CreateCollection;
use App\Filament\Resources\Collections\Pages\EditCollection;
use App\Filament\Resources\Collections\Pages\ListCollections;
use App\Filament\Resources\Collections\Pages\ListTrashedCollections;
use App\Models\Album;
use App\Models\Photo;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('gallery');
    actingAsRole(Role::SuperAdmin);
    $this->album = Album::factory()->create(['title' => 'Summer camp']);
    $this->collection = Album::factory()->collection()->create(['title' => 'Best of']);
});

it('lists collections on their own page and keeps them out of the albums list', function () {
    Livewire::test(ListCollections::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$this->collection])
        ->assertCanNotSeeTableRecords([$this->album]);
    Livewire::test(ListAlbums::class)
        ->assertCanSeeTableRecords([$this->album])
        ->assertCanNotSeeTableRecords([$this->collection]);

    $this->get(CollectionResource::getUrl('index'))->assertOk()->assertSee('Best of');
    $this->get(CollectionResource::getUrl('edit', ['record' => $this->collection]))->assertOk();
    $this->get(CollectionResource::getUrl('create'))->assertOk();
});

it('filters collections without photos, ignoring trashed photos', function () {
    $showing = Album::factory()->collection()->create(['title' => 'Showing']);
    $showing->addPhotos(Photo::factory()->inAlbum($this->album)->create());
    $trashedOnly = Album::factory()->collection()->create(['title' => 'Trashed only']);
    $trashedOnly->addPhotos(Photo::factory()->inAlbum($this->album)->create(['deleted_at' => now()]));

    Livewire::test(ListCollections::class)
        ->filterTable('empty', true)
        ->assertCanSeeTableRecords([$this->collection, $trashedOnly])
        ->assertCanNotSeeTableRecords([$showing]);
});

it('links a collection from the albums resource to the collections pages', function () {
    expect(AlbumResource::getUrl('edit', ['record' => $this->collection]))->toBe(CollectionResource::getUrl('edit', ['record' => $this->collection]))
        ->and(AlbumResource::getUrl('edit', ['record' => $this->album]))->not->toBe(CollectionResource::getUrl('edit', ['record' => $this->album]));
});

it('creates a collection of the kind collection, not an album', function () {
    Livewire::test(CreateCollection::class)
        ->fillForm(['title' => 'Highlights'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Album::where('title', 'Highlights')->sole()->kind)->toBe(AlbumKind::Collection);
});

it('offers no upload in the photo and cover pickers of a collection\'s forms, but does for an album\'s', function () {
    $target = fn (string $page, string $field, array $parameters = []): ?string => Livewire::test($page, $parameters)
        ->mountAction(TestAction::make('pick')->schemaComponent($field, schema: 'form'))
        ->instance()->getMountedAction()->getModalContent()->getData()['uploadTo'];

    expect($target(CreateCollection::class, 'photo_ids'))->toBeNull()
        ->and($target(CreateAlbum::class, 'photo_ids'))->toBe('inbox')
        ->and($target(EditCollection::class, 'cover_photo_id', ['record' => $this->collection->getRouteKey()]))->toBeNull()
        ->and($target(EditAlbum::class, 'cover_photo_id', ['record' => $this->album->getRouteKey()]))->toBe('inbox');
});

it('offers no upload in the picker of a collection\'s photos, and uploads straight into an album\'s', function () {
    $target = fn (Album $album): ?string => albumPhotosSection($album)
        ->mountAction(TestAction::make('addFromLibrary')->table())
        ->instance()->getMountedAction()->getModalContent()->getData()['uploadTo'];

    expect($target($this->collection))->toBeNull()
        ->and($target($this->album))->toBe("album:{$this->album->id}");
});

it('does not offer a collection as the album to put an album inside', function () {
    Livewire::test(CreateAlbum::class)
        ->fillForm(['title' => 'Inside a collection', 'parent_id' => $this->collection->id])
        ->call('create')
        ->assertHasFormErrors(['parent_id']);

    Livewire::test(CreateAlbum::class)
        ->fillForm(['title' => 'Inside an album', 'parent_id' => $this->album->id])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Album::where('title', 'Inside a collection')->exists())->toBeFalse();
});

it('deletes a collection for good without touching the photos it showed', function () {
    $photo = Photo::factory()->inAlbum($this->album)->create();
    $this->collection->addPhotos($photo);
    $this->collection->delete();

    Livewire::test(ListTrashedCollections::class)
        ->assertCanSeeTableRecords([$this->collection])
        ->callAction(TestAction::make('forceDelete')->table($this->collection));

    expect(Album::withTrashed()->find($this->collection->id))->toBeNull()
        ->and($photo->fresh())->album_id->toBe($this->album->id)->deleted_at->toBeNull()
        ->and(Album::find($this->album->id))->not->toBeNull();
});

it('explains the collections trash, and what goes there when it is empty', function () {
    Livewire::test(ListTrashedCollections::class)
        ->assertSee('Collections in the trash are hidden on the site. The photos in them stay in their albums.')
        ->assertSee('Collections you move to the trash appear here until you restore or delete them.');

    $this->collection->delete();

    Livewire::test(ListTrashedCollections::class)
        ->assertSee('Collections in the trash are hidden on the site. The photos in them stay in their albums.')
        ->assertDontSee('Collections you move to the trash appear here');
});

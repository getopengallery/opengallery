<?php

use App\Enums\Role;
use App\Enums\Visibility;
use App\Filament\Resources\Collections\CollectionResource;
use App\Models\Album;
use App\Models\Photo;

beforeEach(function () {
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

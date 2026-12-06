<?php

use App\Enums\CollaboratorRole;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Support\AccountDeletion;
use App\Support\AlbumDeletion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('gallery'));

it('keeps a user\'s albums when the user row is deleted directly', function () {
    $album = Album::factory()->create();

    $album->owner->delete();

    expect($album->fresh())->not->toBeNull()
        ->and($album->fresh()->owner_id)->toBeNull();
});

it('moves a removed photo to its uploader\'s unsorted uploads', function () {
    $album = Album::factory()->create();
    $uploader = addCollaborator($album, CollaboratorRole::Contributor);
    $photo = Photo::factory()->inAlbum($album)->create(['uploader_id' => $uploader->id]);

    $result = $album->removePhotos(Photo::whereKey($photo->id)->get());

    expect($result)->toBe(['removed' => 1, 'kept' => 0])
        ->and($photo->fresh()->trashed())->toBeFalse()
        ->and($photo->fresh()->album_id)->toBe(Album::inbox($uploader)->id);
});

it('falls back to the owner\'s unsorted uploads when the uploader is gone', function () {
    $album = Album::factory()->create();
    $photo = Photo::factory()->inAlbum($album)->create(['uploader_id' => null]);

    $album->removePhotos(Photo::whereKey($photo->id)->get());

    expect($photo->fresh()->album_id)->toBe(Album::inbox($album->owner)->id);
});

it('keeps a photo in place when neither its uploader nor the album\'s owner is left to receive it', function () {
    $album = Album::factory()->create(['owner_id' => null]);
    $photo = Photo::factory()->inAlbum($album)->create(['uploader_id' => null]);

    expect($album->removePhotos(Photo::whereKey($photo->id)->get()))->toBe(['removed' => 0, 'kept' => 1])
        ->and($photo->fresh()->album_id)->toBe($album->id);
});

it('keeps collaborators\' uploads when the owner deletes their account with all data', function () {
    $album = Album::factory()->create();
    $collaborator = addCollaborator($album, CollaboratorRole::Contributor);
    $theirs = galleryPhoto($album, $collaborator);
    $ownersPhoto = galleryPhoto($album, $album->owner);

    AccountDeletion::deleteWithAllData($album->owner);

    expect($theirs->fresh()->album_id)->toBe(Album::inbox($collaborator)->id)
        ->and(Photo::withTrashed()->find($ownersPhoto->id))->toBeNull();
});

it('keeps the photos of a deleted account that another person\'s collection shows, in that person\'s unsorted uploads', function () {
    $album = Album::factory()->create();
    $other = User::factory()->create();
    $theirs = Album::factory()->collection()->for($other, 'owner')->create();
    $own = Album::factory()->collection()->for($album->owner, 'owner')->create();
    $shown = galleryPhoto($album, $album->owner);
    $onlyOwn = galleryPhoto($album, $album->owner);
    $plain = galleryPhoto($album, $album->owner);
    $theirs->addPhotos($shown);
    $own->addPhotos([$shown, $onlyOwn]);

    AccountDeletion::deleteWithAllData($album->owner);

    $inbox = Album::inbox($other);
    expect($shown->fresh()->album_id)->toBe($inbox->id)
        ->and($shown->fresh()->original()->getPathRelativeToRoot())->toContain('albums/'.$inbox->id.'/')
        ->and(Storage::disk('gallery')->exists($shown->fresh()->original()->getPathRelativeToRoot()))->toBeTrue()
        ->and($theirs->photos()->pluck('photos.id')->all())->toBe([$shown->id])
        ->and(Photo::withTrashed()->find($onlyOwn->id))->toBeNull()
        ->and(Photo::withTrashed()->find($plain->id))->toBeNull()
        ->and(Album::withTrashed()->find($own->id))->toBeNull();
});

it('keeps collaborators\' uploads when an album is deleted with its photos', function () {
    $album = Album::factory()->create();
    $child = Album::factory()->for($album->owner, 'owner')->create(['parent_id' => $album->id]);
    $collaborator = addCollaborator($album, CollaboratorRole::Contributor);
    $inChild = galleryPhoto($child, $collaborator);
    $album->delete();

    AlbumDeletion::forceDelete($child->fresh(), true, $album->owner);

    expect($inChild->fresh()->album_id)->toBe(Album::inbox($collaborator)->id);
});

it('keeps the album tree when a collaborator deletes their account', function () {
    $album = Album::factory()->create();
    $collaborator = addCollaborator($album, CollaboratorRole::Organizer);
    $subAlbum = Album::factory()->for($album->owner, 'owner')->create(['parent_id' => $album->id]);
    $upload = galleryPhoto($subAlbum, $collaborator);

    AccountDeletion::deleteWithAllData($collaborator);

    expect($subAlbum->fresh())->not->toBeNull()
        ->and($subAlbum->fresh()->owner_id)->toBe($album->owner_id)
        ->and($upload->fresh()->album_id)->toBe($subAlbum->id)
        ->and($upload->fresh()->uploader_id)->toBeNull()
        ->and(DB::table('album_collaborators')->count())->toBe(0);
});

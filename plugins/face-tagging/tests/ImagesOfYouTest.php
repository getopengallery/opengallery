<?php

use App\Enums\Role;
use App\Enums\Visibility;
use Illuminate\Support\Facades\Storage;
use Plugins\FaceTagging\FaceTagging;

it('sends guests to the login page', function () {
    $this->get(route('face-tagging.images-of-you'))->assertRedirect(route('login'));
});

it('returns 404 to an account no person is linked to', function () {
    $owner = userWithRole(Role::Admin);
    faceTaggingFace(faceTaggingPhoto($owner, Visibility::Public), faceTaggingPersona($owner, 'Anna', userWithRole(Role::User)));

    $this->actingAs(userWithRole(Role::User))->get(route('face-tagging.images-of-you'))->assertNotFound();
});

it('returns 404 while the database is not set up', function () {
    FaceTagging::removeData();

    $this->actingAs(userWithRole(Role::User))->get(route('face-tagging.images-of-you'))->assertNotFound();
});

it('lists only the photos the linked account may open, newest first', function () {
    $owner = userWithRole(Role::Admin);
    $viewer = userWithRole(Role::User);
    $anna = faceTaggingPersona($owner, 'Anna', $viewer);
    $old = faceTaggingPhoto($owner, Visibility::Public, ['taken_at' => '2020-05-01 12:00:00']);
    $new = faceTaggingPhoto($owner, Visibility::Public, ['taken_at' => '2024-05-01 12:00:00']);
    $private = faceTaggingPhoto($owner);
    $trashed = faceTaggingPhoto($owner, Visibility::Public);
    $ignored = faceTaggingPhoto($owner, Visibility::Public);
    $someoneElse = faceTaggingPhoto($owner, Visibility::Public);

    foreach ([$old, $new, $private, $trashed] as $photo) {
        faceTaggingFace($photo, $anna);
    }

    faceTaggingFace($ignored, $anna, attributes: ['dismissed' => true]);
    faceTaggingFace($someoneElse, faceTaggingPersona($owner, 'Ben'));
    $trashed->delete();

    $response = $this->actingAs($viewer)->get(route('face-tagging.images-of-you'))->assertOk();

    expect(foundPhotos($response))->toBe([$new->id, $old->id])
        ->and($viewer->can('view', $private))->toBeFalse();
});

describe('on My albums', function () {
    beforeEach(fn () => Storage::fake('gallery'));

    it('pins a tile with the number of photos the account may open', function () {
        $owner = userWithRole(Role::Admin);
        $viewer = userWithRole(Role::User);
        $photo = faceTaggingPhoto($owner, Visibility::Public);
        $anna = faceTaggingPersona($owner, 'Anna', $viewer);
        faceTaggingFace($photo, $anna);
        faceTaggingFace(faceTaggingPhoto($owner), $anna);

        $this->actingAs($viewer)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('face-tagging.images-of-you').'"', false)
            ->assertSee(__('face-tagging::faces.images_of_you'))
            ->assertSee('1 photo');
    });

    it('pins nothing while the account may open none of the photos', function () {
        $owner = userWithRole(Role::Admin);
        $viewer = userWithRole(Role::User);
        faceTaggingFace(faceTaggingPhoto($owner), faceTaggingPersona($owner, 'Anna', $viewer));

        $this->actingAs($viewer)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('face-tagging.images-of-you'));
    });
});

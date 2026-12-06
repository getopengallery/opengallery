<?php

use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Plugins\FaceTagging\Embedding;
use Plugins\FaceTagging\FaceLibrary;
use Plugins\FaceTagging\FaceTagging;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Scanner;

describe('who may scan', function () {
    it('returns 401 to guests on both requests', function () {
        $photo = faceTaggingPhoto(userWithRole(Role::Admin));

        $this->getJson(route('face-tagging.scan.index'))->assertUnauthorized();
        faceTaggingScan($photo, faceTaggingDetection())->assertUnauthorized();

        $this->assertDatabaseCount('face_tagging_faces', 0);
    });

    it('returns 403 on both requests to people without access, even for their own photo', function (Role $role, array $chosen) {
        faceTaggingSettings(['roles' => $chosen]);
        $user = actingAsRole($role);
        $photo = faceTaggingPhoto($user);

        $this->getJson(route('face-tagging.scan.index'))->assertForbidden();
        faceTaggingScan($photo, faceTaggingDetection())->assertForbidden();

        $this->assertDatabaseCount('face_tagging_faces', 0);
        $this->assertDatabaseCount('face_tagging_scans', 0);
    })->with([
        'an uploader whose role was not chosen' => [Role::Uploader, []],
        'a moderator while only uploaders were chosen' => [Role::Moderator, ['uploader']],
        'a chosen role that cannot open the admin' => [Role::User, ['user']],
    ]);

    it('returns 403 while the database is not set up', function () {
        actingAsRole(Role::Admin);
        FaceTagging::removeData();

        $this->getJson(route('face-tagging.scan.index'))->assertForbidden();
    });

    it('returns 404 for a photo outside the library and stores nothing', function () {
        actingAsRole(Role::Admin);
        $theirs = faceTaggingPhoto(userWithRole(Role::Uploader), Visibility::Public);

        faceTaggingScan($theirs, faceTaggingDetection())->assertNotFound();

        $this->assertDatabaseCount('face_tagging_faces', 0);
        $this->assertDatabaseCount('face_tagging_scans', 0);
    });
});

describe('the waiting list', function () {
    beforeEach(fn () => Storage::fake('gallery'));

    it('hands out five of the own photos that have a preview and were not scanned, oldest first', function () {
        $user = actingAsRole(Role::Admin);
        $album = Album::factory()->for($user, 'owner')->create();
        $scanned = galleryPhoto($album, $user);
        Scanner::fail($scanned, 'broken');
        faceTaggingPhoto($user); // No preview yet.
        galleryPhoto($album, userWithRole(Role::Uploader));
        $waiting = collect(range(1, 6))->map(fn () => galleryPhoto($album, $user));

        $response = $this->getJson(route('face-tagging.scan.index'))->assertOk();

        $response->assertJsonPath('remaining', 6)
            ->assertJsonPath('photos.*.id', $waiting->take(5)->pluck('id')->all())
            ->assertJsonPath('photos.0.url', $waiting->first()->mediaUrl('preview'));
    });

    it('hands out from the shared library only photos this browser can load, so no other is noted as failed for everyone', function () {
        faceTaggingSettings(['scope' => FaceTagging::GLOBAL]);
        [$other, $me, $admin] = [userWithRole(Role::Uploader), faceTaggingUploader(), userWithRole(Role::Admin)];
        $album = fn (array $attributes = []) => Album::factory()->visibility(Visibility::Public)->for($other, 'owner')->create($attributes);
        [$open, $locked, $trashed] = [$album(), $album(['password' => 'secret']), $album()];
        $mine = galleryPhoto($locked, $me);
        $mineTrashed = galleryPhoto($trashed, $me);
        $inOpen = galleryPhoto($open, $other);
        $inLocked = galleryPhoto($locked, $other);
        $inBoth = galleryPhoto($locked, $other);
        // Owned by the locked album, but also shown in an open collection.
        Album::factory()->collection()->visibility(Visibility::Public)->for($other, 'owner')->create()->addPhotos([$inBoth->id]);
        $inTrashed = galleryPhoto($trashed, $other);
        $trashed->delete();

        $waiting = $this->actingAs($me)->getJson(route('face-tagging.scan.index'))
            ->assertJsonPath('photos.*.id', [$mine->id, $mineTrashed->id, $inOpen->id, $inBoth->id]);

        foreach ($waiting->json('photos.*.url') as $url) {
            $this->get($url)->assertOk();
        }

        $this->get($inLocked->mediaUrl('preview'))->assertNotFound();
        $this->get($inTrashed->mediaUrl('preview'))->assertNotFound();

        // Whoever may view any album gets what the others could not load, but nothing that is only in the trash.
        $this->actingAs($admin)->getJson(route('face-tagging.scan.index'))
            ->assertJsonPath('photos.*.id', [$mine->id, $inOpen->id, $inLocked->id, $inBoth->id]);

        faceTaggingSettings(['scope' => FaceTagging::PER_USER]);

        $this->actingAs($me)->getJson(route('face-tagging.scan.index'))
            ->assertJsonPath('photos.*.id', [$mine->id, $mineTrashed->id]);
    });

    it('does not slow an upload down: nothing is scanned yet and the photo is waiting', function () {
        actingAsRole(Role::Admin);

        $photoId = uploadPhotoInChunks('inbox')->assertOk()->json('photo');

        $this->assertDatabaseCount('face_tagging_faces', 0);
        $this->assertDatabaseCount('face_tagging_scans', 0);
        $this->getJson(route('face-tagging.scan.index'))->assertJsonPath('photos.*.id', [$photoId]);
    });
});

describe('storing what was found', function () {
    beforeEach(fn () => $this->user = actingAsRole(Role::Admin));

    it('keeps boxes within the image and descriptors with length 1', function () {
        $photo = faceTaggingPhoto($this->user);

        faceTaggingScan($photo, faceTaggingDetection(faceTaggingDescriptor(length: 5), [-10, 150, 50, 40]))
            ->assertOk()
            ->assertExactJson(['faces' => 1]);

        $face = Face::query()->sole();
        expect($face->only(['x', 'y', 'width', 'height']))->toBe(['x' => 0, 'y' => 150, 'width' => 40, 'height' => 10])
            ->and(Embedding::decode($face->embedding)[1])->toEqualWithDelta(1.0, 0.0001);
        $this->assertDatabaseHas('face_tagging_scans', ['photo_id' => $photo->id, 'faces' => 1, 'error' => null]);
    });

    it('drops a box lying wholly beyond an edge and clips one that only reaches past it', function (array $outside) {
        $photo = faceTaggingPhoto($this->user);

        faceTaggingScan($photo, faceTaggingDetection(box: $outside), faceTaggingDetection(box: [220, 140, 40, 40]))
            ->assertOk()
            ->assertExactJson(['faces' => 1]);

        expect(Face::query()->sole()->only(['x', 'y', 'width', 'height']))->toBe(['x' => 220, 'y' => 140, 'width' => 20, 'height' => 20]);
    })->with([
        'left' => [[-100, 10, 40, 40]],
        'top' => [[10, -100, 40, 40]],
        'right' => [[300, 10, 40, 40]],
        'bottom' => [[10, 200, 40, 40]],
        'starting on the right edge' => [[240, 10, 40, 40]],
    ]);

    it('remembers a photo the browser could not look at, so it stops waiting', function () {
        Storage::fake('gallery');
        $photo = galleryPhoto(Album::factory()->create(), $this->user);

        $this->postJson(route('face-tagging.scan.store', $photo), ['error' => 'HTTP 404'])->assertOk()->assertExactJson(['faces' => 0]);

        $this->assertDatabaseHas('face_tagging_scans', ['photo_id' => $photo->id, 'faces' => 0, 'error' => 'HTTP 404']);
        $this->getJson(route('face-tagging.scan.index'))->assertJsonPath('remaining', 0);
    });

    it('returns 422 for a result that is not usable and stores nothing', function (Closure $payload, string $field) {
        $photo = faceTaggingPhoto($this->user);

        $this->postJson(route('face-tagging.scan.store', $photo), $payload())->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('face_tagging_faces', 0);
        $this->assertDatabaseCount('face_tagging_scans', 0);
    })->with([
        'no image size' => [fn () => ['faces' => []], 'width'],
        'no list of faces' => [fn () => ['width' => 240, 'height' => 160], 'faces'],
        'more than 50 faces' => [fn () => ['width' => 240, 'height' => 160, 'faces' => array_fill(0, 51, faceTaggingDetection())], 'faces'],
        'a box of three numbers' => [fn () => ['width' => 240, 'height' => 160, 'faces' => [faceTaggingDetection(box: [1, 2, 3])]], 'faces.0.box'],
        'a score above 1' => [fn () => ['width' => 240, 'height' => 160, 'faces' => [[...faceTaggingDetection(), 'score' => 2]]], 'faces.0.score'],
        'a short descriptor' => [fn () => ['width' => 240, 'height' => 160, 'faces' => [faceTaggingDetection('AAAA')]], 'faces.0.embedding'],
        'a descriptor that is not base64' => [fn () => ['width' => 240, 'height' => 160, 'faces' => [faceTaggingDetection(str_repeat('!', 5464))]], 'faces.0.embedding'],
        'a descriptor of zeros' => [fn () => ['width' => 240, 'height' => 160, 'faces' => [faceTaggingDetection(faceTaggingDescriptor(length: 0))]], 'faces.0.embedding'],
        'an empty error beside a result' => [fn () => ['error' => null, 'width' => 240, 'height' => 160], 'faces'],
    ]);

    it('takes 50 faces', function () {
        faceTaggingScan(faceTaggingPhoto($this->user), ...array_fill(0, 50, faceTaggingDetection()))->assertOk()->assertExactJson(['faces' => 50]);

        $this->assertDatabaseCount('face_tagging_faces', 50);
    });

    it('keeps every decision when a photo is scanned again, even at another preview size', function () {
        $photo = faceTaggingPhoto($this->user);
        $detections = array_map(fn (int $i) => faceTaggingDetection(faceTaggingDescriptor(person: $i), [$i * 45, 10, 40, 40]), range(0, 4));
        faceTaggingScan($photo, ...$detections)->assertOk();
        [$named, $removed, $ignored, $unnamed, $gone] = Face::query()->orderBy('x')->get()->all();
        $anna = FaceLibrary::createPersona($this->user, [$named->id, $removed->id], 'Anna');
        FaceLibrary::unassign($this->user, [$removed->id]);
        FaceLibrary::dismiss($this->user, [$ignored->id]);
        DB::table('face_tagging_scans')->delete();

        // Twice as large and a little shifted; the last face is not found this time.
        $this->postJson(route('face-tagging.scan.store', $photo), [
            'width' => 480,
            'height' => 320,
            'faces' => array_map(fn (int $i) => faceTaggingDetection(faceTaggingDescriptor(person: $i), [$i * 90 + 4, 22, 80, 80]), range(0, 3)),
        ])->assertOk();

        expect(Face::query()->orderBy('id')->pluck('id')->all())->toBe([$named->id, $removed->id, $ignored->id, $unnamed->id])
            ->and($named->fresh()->only(['persona_id', 'confirmed', 'x', 'image_width']))->toBe(['persona_id' => $anna->id, 'confirmed' => true, 'x' => 4, 'image_width' => 480])
            ->and($removed->fresh()->only(['persona_id', 'locked']))->toBe(['persona_id' => null, 'locked' => true])
            ->and($ignored->fresh()->only(['dismissed', 'embedding']))->toBe(['dismissed' => true, 'embedding' => null]);
        $this->assertDatabaseHas('face_tagging_scans', ['photo_id' => $photo->id, 'faces' => 3]);
    });

    it('keeps a named face that a new scan misses', function () {
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo, faceTaggingPersona($this->user), faceTaggingDescriptor());

        faceTaggingScan($photo)->assertOk();

        $this->assertModelExists($face);
    });

    it('deletes the faces and scan of a photo that is deleted for good', function () {
        $photo = faceTaggingPhoto($this->user);
        faceTaggingScan($photo, faceTaggingDetection())->assertOk();

        Photo::query()->findOrFail($photo->id)->forceDelete();

        $this->assertDatabaseCount('face_tagging_faces', 0);
        $this->assertDatabaseCount('face_tagging_scans', 0);
    });
});

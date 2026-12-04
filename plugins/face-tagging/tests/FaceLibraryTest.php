<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Support\SiteSettings;
use App\Support\Tagging;
use Illuminate\Validation\ValidationException;
use Plugins\FaceTagging\FaceLibrary;
use Plugins\FaceTagging\FaceTagging;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;
use Plugins\FaceTagging\Scanner;

beforeEach(fn () => $this->user = actingAsRole(Role::Admin));

describe('naming faces', function () {
    it('makes a second person of the same name, told apart by a numbered tag', function () {
        [$first, $second] = [faceTaggingPhoto($this->user), faceTaggingPhoto($this->user)];

        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace($first)->id], 'Anna');
        $other = FaceLibrary::createPersona($this->user, [faceTaggingFace($second)->id], '  Anna ');

        expect(Persona::query()->orderBy('id')->get(['name', 'label'])->toArray())
            ->toBe([['name' => 'Anna', 'label' => 'Anna'], ['name' => 'Anna', 'label' => 'Anna (2)']])
            ->and($other->is($anna))->toBeFalse()
            ->and(Tagging::namesOf($first))->toBe(['Anna'])
            ->and(Tagging::namesOf($second))->toBe(['Anna (2)']);
    });

    // Tags are shared by the whole gallery, so a label is unique across all libraries.
    it('numbers the tag when another account already has a person of that name', function () {
        faceTaggingPersona(userWithRole(Role::Admin), 'Anna');

        $mine = FaceLibrary::createPersona($this->user, [faceTaggingFace(faceTaggingPhoto($this->user))->id], 'Anna');

        expect($mine->label)->toBe('Anna (2)');
    });

    it('rejects a name that cannot be a tag and creates nobody', function (string $name) {
        $face = faceTaggingFace(faceTaggingPhoto($this->user));

        expect(fn () => FaceLibrary::createPersona($this->user, [$face->id], $name))->toThrow(ValidationException::class)
            ->and(Persona::query()->count())->toBe(0);
    })->with(['only punctuation' => '!!!', 'longer than a tag' => str_repeat('a', 51)]);

    it('adds similar unnamed faces to the person, unconfirmed, and tags their photos', function () {
        $similarPhoto = faceTaggingPhoto($this->user);
        $named = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor());
        $similar = faceTaggingFace($similarPhoto, descriptor: faceTaggingDescriptor(similarity: 0.9));
        $stranger = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor(person: 1));
        $locked = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor(), attributes: ['locked' => true]);
        $dismissed = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor(), attributes: ['dismissed' => true]);

        $anna = FaceLibrary::createPersona($this->user, [$named->id], 'Anna');

        expect($named->fresh()->only(['persona_id', 'confirmed']))->toBe(['persona_id' => $anna->id, 'confirmed' => true])
            ->and($similar->fresh()->only(['persona_id', 'confirmed']))->toBe(['persona_id' => $anna->id, 'confirmed' => false])
            ->and(Face::query()->findMany([$stranger->id, $locked->id, $dismissed->id])->pluck('persona_id')->all())->toBe([null, null, null])
            ->and(Tagging::namesOf($similarPhoto))->toBe(['Anna']);
    });
});

describe('correcting people', function () {
    it('moves a face to another person, along with the tag, and records it', function () {
        [$stays, $moves] = [faceTaggingPhoto($this->user), faceTaggingPhoto($this->user)];
        $faces = [faceTaggingFace($stays), faceTaggingFace($moves)];
        $anna = FaceLibrary::createPersona($this->user, [$faces[0]->id, $faces[1]->id], 'Anna');
        $ben = FaceLibrary::createPersona($this->user, [faceTaggingFace(faceTaggingPhoto($this->user))->id], 'Ben');

        FaceLibrary::assign($this->user, [$faces[1]->id], $ben);

        expect($faces[1]->fresh()->persona_id)->toBe($ben->id)
            ->and(Tagging::namesOf($stays))->toBe(['Anna'])
            ->and(Tagging::namesOf($moves))->toBe(['Ben'])
            ->and(faceTaggingChanges())->toBe([['move', 'Anna → Ben']]);
    });

    it('splits a face off into a new person when it is named anew, and records it', function () {
        [$stays, $splits] = [faceTaggingPhoto($this->user), faceTaggingPhoto($this->user)];
        $faces = [faceTaggingFace($stays), faceTaggingFace($splits)];
        $anna = FaceLibrary::createPersona($this->user, [$faces[0]->id, $faces[1]->id], 'Anna');

        $other = FaceLibrary::createPersona($this->user, [$faces[1]->id], 'Anna');

        expect($faces[0]->fresh()->persona_id)->toBe($anna->id)
            ->and($faces[1]->fresh()->persona_id)->toBe($other->id)
            ->and(Tagging::namesOf($splits))->toBe(['Anna (2)'])
            ->and(faceTaggingChanges())->toBe([['split', 'Anna → Anna (2)']]);
    });

    it('takes a face out of a person for good: neither naming nor scanning assigns it again', function () {
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo, descriptor: faceTaggingDescriptor());
        FaceLibrary::createPersona($this->user, [$face->id], 'Anna');

        FaceLibrary::unassign($this->user, [$face->id]);

        expect(Tagging::namesOf($photo))->toBe([])
            ->and($face->fresh()->only(['persona_id', 'confirmed', 'locked']))->toBe(['persona_id' => null, 'confirmed' => false, 'locked' => true]);

        FaceLibrary::createPersona($this->user, [faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor())->id], 'Anne');
        Scanner::store($this->user, $photo, 240, 160, [faceTaggingDetection()]);

        expect($face->fresh()->persona_id)->toBeNull()
            ->and(Tagging::namesOf($photo))->toBe([]);
    });

    it('ignores a face for good and deletes its descriptor', function () {
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo, descriptor: faceTaggingDescriptor());
        FaceLibrary::createPersona($this->user, [$face->id], 'Anna');

        FaceLibrary::dismiss($this->user, [$face->id]);

        expect($face->fresh()->only(['persona_id', 'dismissed', 'embedding']))->toBe(['persona_id' => null, 'dismissed' => true, 'embedding' => null])
            ->and(FaceTagging::facesFor($this->user)->count())->toBe(0)
            ->and(Tagging::namesOf($photo))->toBe([]);
    });

    it('merges two people: faces, tags and the account link move over and the change is recorded', function () {
        [$only, $both] = [faceTaggingPhoto($this->user), faceTaggingPhoto($this->user)];
        $account = userWithRole(Role::User);
        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace($only)->id, faceTaggingFace($both)->id], 'Anna');
        $ben = FaceLibrary::createPersona($this->user, [faceTaggingFace($both)->id], 'Ben');
        $anna->update(['user_id' => $account->id]);

        FaceLibrary::merge($this->user, $anna, $ben);

        $this->assertModelMissing($anna);
        expect($ben->fresh()->user_id)->toBe($account->id)
            ->and($ben->faces()->count())->toBe(3)
            ->and(Tagging::namesOf($only))->toBe(['Ben'])
            ->and(Tagging::namesOf($both))->toBe(['Ben'])
            ->and(faceTaggingChanges())->toBe([['merge', 'Anna → Ben']]);
    });

    it('changes nothing when a person is merged into themselves', function () {
        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace(faceTaggingPhoto($this->user))->id], 'Anna');

        FaceLibrary::merge($this->user, $anna, $anna);

        expect($anna->fresh()->faces()->count())->toBe(1)
            ->and(faceTaggingChanges())->toBe([]);
    });

    it('renames the tags with the person and records it once', function () {
        $photo = faceTaggingPhoto($this->user);
        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace($photo)->id], 'Anna');

        FaceLibrary::rename($this->user, $anna, 'Anne');
        FaceLibrary::rename($this->user, $anna, 'Anne');

        expect($anna->fresh()->only(['name', 'label']))->toBe(['name' => 'Anne', 'label' => 'Anne'])
            ->and(Tagging::namesOf($photo))->toBe(['Anne'])
            ->and(faceTaggingChanges())->toBe([['rename', 'Anna → Anne']]);
    });

    it('deletes a person with their faces and descriptors and the tags it added, keeping tags added by hand', function () {
        $added = tagged(faceTaggingPhoto($this->user), 'Beach');
        $byHand = tagged(faceTaggingPhoto($this->user), 'Anna');
        $anna = FaceLibrary::createPersona($this->user, [
            faceTaggingFace($added, descriptor: faceTaggingDescriptor())->id,
            faceTaggingFace($byHand, descriptor: faceTaggingDescriptor())->id,
        ], 'Anna');

        FaceLibrary::delete($this->user, $anna);

        $this->assertModelMissing($anna);
        $this->assertDatabaseCount('face_tagging_faces', 0);
        $this->assertDatabaseCount('face_tagging_tag_links', 0);
        expect(Tagging::namesOf($added))->toBe(['Beach'])
            ->and(Tagging::namesOf($byHand))->toBe(['Anna'])
            ->and(faceTaggingChanges())->toBe([['delete', 'Anna']]);
    });

    it('leaves a tag off that someone removed by hand, also after a rename', function () {
        $photo = faceTaggingPhoto($this->user);
        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace($photo)->id], 'Anna');
        Tagging::remove($photo, ['Anna']);

        FaceLibrary::applyTags($this->user, $anna);
        FaceLibrary::rename($this->user, $anna, 'Anne');

        expect(Tagging::namesOf($photo))->toBe([]);
    });

    it('records linking and unlinking an account, which gives that account no right to see the photos', function () {
        $photo = faceTaggingPhoto($this->user);
        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace($photo)->id], 'Anna');
        $account = userWithRole(Role::User, ['name' => 'Anna Smith']);

        FaceLibrary::link($this->user, $anna, $account);
        FaceLibrary::link($this->user, $anna, $account);

        expect($anna->fresh()->user_id)->toBe($account->id)
            ->and($account->can('view', $photo->fresh()))->toBeFalse();

        FaceLibrary::link($this->user, $anna, null);

        expect($anna->fresh()->user_id)->toBeNull()
            ->and(faceTaggingChanges())->toBe([['link', 'Anna: Anna Smith'], ['unlink', 'Anna']]);
    });
});

describe('the tag settings', function () {
    it('saves the person without tagging while tags may not be written, and adds the tag later', function (string $setting) {
        Setting::put($setting, false);
        $photo = faceTaggingPhoto($this->user);

        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace($photo)->id], 'Anna');

        $this->assertModelExists($anna);
        expect(Tagging::namesOf($photo))->toBe([]);

        Setting::put($setting, true);
        FaceLibrary::applyTags($this->user, $anna);

        expect(Tagging::namesOf($photo))->toBe(['Anna']);
    })->with(['tagging off' => SiteSettings::TAGGING, 'custom tags off' => SiteSettings::TAGS_ALLOW_CUSTOM]);

    it('tags a predefined name while only predefined tags are allowed, and keeps it when the new name is not one', function () {
        Setting::put(SiteSettings::TAGS_ALLOW_CUSTOM, false);
        Setting::put(SiteSettings::TAGS_PREDEFINED, ['Anna']);
        $photo = faceTaggingPhoto($this->user);
        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace($photo)->id], 'Anna');

        FaceLibrary::rename($this->user, $anna, 'Anne');

        expect($anna->fresh()->label)->toBe('Anne')
            ->and(Tagging::namesOf($photo))->toBe(['Anna']);
    });
});

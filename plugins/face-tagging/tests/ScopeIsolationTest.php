<?php

use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Photo;
use App\Support\AccountDeletion;
use App\Support\Tagging;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Plugins\FaceTagging\FaceLibrary;
use Plugins\FaceTagging\FaceTagging;
use Plugins\FaceTagging\Filament\Faces;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;
use Plugins\FaceTagging\Scanner;
use Symfony\Component\HttpKernel\Exception\HttpException;

describe('with a library per account', function () {
    // Both are administrators: seeing every album does not open someone else's library.
    beforeEach(function () {
        $this->other = userWithRole(Role::Admin);
        $this->me = actingAsRole(Role::Admin);
    });

    it('shows only the own faces and people', function () {
        $mine = faceTaggingFace(faceTaggingPhoto($this->me));
        $theirs = faceTaggingFace(faceTaggingPhoto($this->other, Visibility::Public));
        $myPerson = faceTaggingPersona($this->me, 'Mia');
        $theirPerson = faceTaggingPersona($this->other, 'Theo');

        $page = Livewire::test(Faces::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
        expect(array_column($page->instance()->tabSwitch()->getData()['tabs'], 2))->toBe([1, 1]);
        Livewire::test(Faces::class, ['tab' => 'people'])->assertCanSeeTableRecords([$myPerson])->assertCanNotSeeTableRecords([$theirPerson]);
    });

    it('returns 404 when the person in the address is from another library', function () {
        $theirs = faceTaggingPersona($this->other, 'Theo');

        $this->get(Faces::getUrl(['person' => $theirs->id]))->assertNotFound();
    });

    it('shows nothing of another library when the person is swapped in the open page', function () {
        $theirs = faceTaggingPersona($this->other, 'Theodora');
        $theirFace = faceTaggingFace(faceTaggingPhoto($this->other), $theirs);

        Livewire::test(Faces::class)
            ->set('person', $theirs->id)
            ->call('$refresh')
            ->assertCanNotSeeTableRecords([$theirFace])
            ->assertDontSee('Theodora')
            ->assertActionDoesNotExist('rename');
    });

    it('refuses every operation on faces or people of another library and changes nothing', function (Closure $operation) {
        $mine = faceTaggingPersona($this->me, 'Mia');
        $myFace = faceTaggingFace(faceTaggingPhoto($this->me), $mine);
        $theirs = faceTaggingPersona($this->other, 'Theo');
        $theirFace = faceTaggingFace(faceTaggingPhoto($this->other), $theirs, faceTaggingDescriptor());

        expect(fn () => $operation($this->me, $mine, $myFace, $theirs, $theirFace))
            ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(403));

        expect(Persona::query()->orderBy('id')->get(['name', 'user_id'])->toArray())->toBe([['name' => 'Mia', 'user_id' => null], ['name' => 'Theo', 'user_id' => null]])
            ->and($myFace->fresh()->persona_id)->toBe($mine->id)
            ->and($theirFace->fresh()->only(['persona_id', 'dismissed', 'locked']))->toBe(['persona_id' => $theirs->id, 'dismissed' => false, 'locked' => false])
            ->and(faceTaggingChanges())->toBe([]);
    })->with([
        'naming their face' => [fn ($me, $mine, $myFace, $theirs, $theirFace) => FaceLibrary::createPersona($me, [$theirFace->id], 'Eve')],
        'taking their face' => [fn ($me, $mine, $myFace, $theirs, $theirFace) => FaceLibrary::assign($me, [$theirFace->id], $mine)],
        'giving them my face' => [fn ($me, $mine, $myFace, $theirs) => FaceLibrary::assign($me, [$myFace->id], $theirs)],
        'unassigning' => [fn ($me, $mine, $myFace, $theirs, $theirFace) => FaceLibrary::unassign($me, [$theirFace->id])],
        'ignoring' => [fn ($me, $mine, $myFace, $theirs, $theirFace) => FaceLibrary::dismiss($me, [$theirFace->id])],
        'renaming' => [fn ($me, $mine, $myFace, $theirs) => FaceLibrary::rename($me, $theirs, 'Eve')],
        'merging theirs away' => [fn ($me, $mine, $myFace, $theirs) => FaceLibrary::merge($me, $theirs, $mine)],
        'merging into theirs' => [fn ($me, $mine, $myFace, $theirs) => FaceLibrary::merge($me, $mine, $theirs)],
        'deleting' => [fn ($me, $mine, $myFace, $theirs) => FaceLibrary::delete($me, $theirs)],
        'linking' => [fn ($me, $mine, $myFace, $theirs) => FaceLibrary::link($me, $theirs, $me)],
        'applying tags' => [fn ($me, $mine, $myFace, $theirs) => FaceLibrary::applyTags($me, $theirs)],
    ]);

    it('does nothing when a tile action is asked for a face of another library', function (string $action) {
        $theirs = faceTaggingFace(faceTaggingPhoto($this->other, Visibility::Public), descriptor: faceTaggingDescriptor());

        Livewire::test(Faces::class)
            ->assertActionHidden(TestAction::make($action)->arguments(['face' => $theirs->id]))
            ->call('mountAction', $action, ['face' => $theirs->id])
            ->assertOk()
            ->assertSet('mountedActions', []);

        expect($theirs->fresh()->only(['persona_id', 'dismissed']))->toBe(['persona_id' => null, 'dismissed' => false]);
    })->with(['nameFace', 'ignoreFace']);

    it('touches only the own faces when a selection is tampered with', function () {
        $anna = faceTaggingPersona($this->me);
        $mine = faceTaggingFace(faceTaggingPhoto($this->me), $anna);
        $theirs = faceTaggingFace(faceTaggingPhoto($this->other));

        Livewire::test(Faces::class, ['person' => $anna->id])
            ->selectTableRecords([$mine->id, $theirs->id])
            ->callAction(TestAction::make('nameSelected')->table()->bulk(), data: ['persona' => 'new:Mia']);

        expect($mine->fresh()->persona->name)->toBe('Mia')
            ->and($theirs->fresh()->persona_id)->toBeNull();
    });

    it('neither offers, hints at nor accepts a person of another library to name faces with', function () {
        $face = faceTaggingFace(faceTaggingPhoto($this->me));
        $theirs = faceTaggingPersona($this->other, 'Theo');

        $page = Livewire::test(Faces::class)->mountAction(TestAction::make('nameFace')->arguments(['face' => $face->id]));
        $select = $page->instance()->getSchema('mountedActionSchema0')->getComponent(fn ($component) => $component instanceof Select);

        expect($select->getOptions())->toBe([])
            ->and($select->getSearchResults('Theo'))->toBe(['new:Theo' => __('face-tagging::faces.create_person', ['name' => 'Theo'])]);

        $page->fillForm(['persona' => $theirs->id])->callMountedAction()->assertHasFormErrors(['persona']);

        expect($face->fresh()->persona_id)->toBeNull()
            ->and(Persona::query()->pluck('id')->all())->toBe([$theirs->id])
            ->and(faceTaggingChanges())->toBe([]);
    });

    it('does not accept a person of another library to merge into', function () {
        $mine = faceTaggingPersona($this->me, 'Mia');
        $theirs = faceTaggingPersona($this->other, 'Theo');

        Livewire::test(Faces::class, ['tab' => 'people'])
            ->callAction(TestAction::make('merge')->table($mine), data: ['into' => $theirs->id])
            ->assertHasFormErrors(['into']);

        $this->assertModelExists($mine);
    });

    it('never matches faces across libraries', function () {
        $theirs = faceTaggingPersona($this->other, 'Theo');
        faceTaggingFace(faceTaggingPhoto($this->other), $theirs, faceTaggingDescriptor());
        $theirUnnamed = faceTaggingFace(faceTaggingPhoto($this->other), descriptor: faceTaggingDescriptor());
        $photo = faceTaggingPhoto($this->me);

        faceTaggingScan($photo, faceTaggingDetection())->assertOk();
        $scanned = Face::query()->where('photo_id', $photo->id)->sole();

        expect($scanned->persona_id)->toBeNull();

        FaceLibrary::createPersona($this->me, [$scanned->id], 'Mia');

        expect($theirUnnamed->fresh()->persona_id)->toBeNull();
    });
});

describe('with one shared library', function () {
    beforeEach(function () {
        faceTaggingSettings(['scope' => FaceTagging::GLOBAL]);
        $this->owner = faceTaggingUploader();
        $this->me = faceTaggingUploader();
        $this->actingAs($this->me);
    });

    it('shows everyone the same people and the faces on photos they may see', function () {
        $visible = faceTaggingFace(faceTaggingPhoto($this->owner, Visibility::Public));
        $hidden = faceTaggingFace(faceTaggingPhoto($this->owner));
        $person = faceTaggingPersona($this->owner, 'Theo');

        $page = Livewire::test(Faces::class)->assertCanSeeTableRecords([$visible])->assertCanNotSeeTableRecords([$hidden]);
        expect(array_column($page->instance()->tabSwitch()->getData()['tabs'], 2))->toBe([1, 1]);
        Livewire::test(Faces::class, ['tab' => 'people'])->assertCanSeeTableRecords([$person]);
    });

    it('returns 404 when scanning a photo the person may not see and takes one they may', function () {
        faceTaggingScan(faceTaggingPhoto($this->owner), faceTaggingDetection())->assertNotFound();
        faceTaggingScan(faceTaggingPhoto($this->owner, Visibility::Public), faceTaggingDetection())->assertOk();

        $this->assertDatabaseCount('face_tagging_faces', 1);
    });

    it('refuses to name a face on a photo the person may not see', function () {
        $hidden = faceTaggingFace(faceTaggingPhoto($this->owner));

        expect(fn () => FaceLibrary::createPersona($this->me, [$hidden->id], 'Eve'))->toThrow(HttpException::class)
            ->and($hidden->fresh()->persona_id)->toBeNull();
    });

    it('does nothing when a tile action is asked for a face on a photo the person may not see', function (string $action) {
        $hidden = faceTaggingFace(faceTaggingPhoto($this->owner), descriptor: faceTaggingDescriptor());

        Livewire::test(Faces::class)
            ->assertActionHidden(TestAction::make($action)->arguments(['face' => $hidden->id]))
            ->call('mountAction', $action, ['face' => $hidden->id])
            ->assertOk()
            ->assertSet('mountedActions', []);

        expect($hidden->fresh()->only(['persona_id', 'dismissed']))->toBe(['persona_id' => null, 'dismissed' => false]);
    })->with(['nameFace', 'ignoreFace']);

    it('tags only the photos the person naming may edit', function () {
        [$mine, $theirs] = [faceTaggingPhoto($this->me), faceTaggingPhoto($this->owner, Visibility::Public)];
        $faces = [faceTaggingFace($mine), faceTaggingFace($theirs)];

        $anna = FaceLibrary::createPersona($this->me, [$faces[0]->id, $faces[1]->id], 'Anna');

        expect($anna->faces()->count())->toBe(2)
            ->and(Tagging::namesOf($mine))->toBe(['Anna'])
            ->and(Tagging::namesOf($theirs))->toBe([]);
    });
});

it('lets the site search find a named photo only for people who may see it', function () {
    $owner = userWithRole(Role::Admin);
    $private = faceTaggingPhoto($owner);
    $public = faceTaggingPhoto($owner, Visibility::Public);
    FaceLibrary::createPersona($owner, [faceTaggingFace($private)->id, faceTaggingFace($public)->id], 'Wilhelmina');

    expect(foundPhotos($this->get(route('home', ['q' => 'Wilhelmina']))))->toBe([$public->id])
        ->and(foundPhotos($this->actingAs(userWithRole(Role::User))->get(route('home', ['q' => 'Wilhelmina']))))->toBe([$public->id])
        ->and(foundPhotos($this->actingAs($owner)->get(route('home', ['q' => 'Wilhelmina']))))->toEqualCanonicalizing([$private->id, $public->id]);
});

describe('deleting an account', function () {
    it('deletes its people, faces and added tags when libraries are per account', function () {
        $admin = actingAsRole(Role::Admin);
        $leaving = userWithRole(Role::Admin);
        $photo = faceTaggingPhoto($leaving);
        $anna = FaceLibrary::createPersona($leaving, [faceTaggingFace($photo, descriptor: faceTaggingDescriptor())->id], 'Anna');
        $kept = faceTaggingPersona($admin, 'Ben');

        AccountDeletion::deleteKeepingAlbums($leaving, $admin);

        $this->assertModelMissing($anna);
        $this->assertModelExists($kept);
        $this->assertDatabaseCount('face_tagging_faces', 0);
        expect(Tagging::namesOf($photo))->toBe([]);
    });

    it('deletes the unnamed faces and scans of its uploads only when libraries are per account', function (string $scope, bool $kept) {
        faceTaggingSettings(['scope' => $scope]);
        $admin = actingAsRole(Role::Admin);
        $leaving = userWithRole(Role::Admin);
        [$photo, $trashed, $other] = [faceTaggingPhoto($leaving), faceTaggingPhoto($leaving), faceTaggingPhoto($admin)];
        $faces = array_map(fn (Photo $photo) => faceTaggingFace($photo, descriptor: faceTaggingDescriptor()), [$photo, $trashed, $other]);
        array_map(fn (Photo $photo) => Scanner::fail($photo, 'broken'), [$photo, $trashed, $other]);
        $trashed->delete();

        AccountDeletion::deleteKeepingAlbums($leaving, $admin);

        expect(Face::query()->orderBy('id')->pluck('id')->all())
            ->toBe($kept ? [$faces[0]->id, $faces[1]->id, $faces[2]->id] : [$faces[2]->id])
            ->and(DB::table('face_tagging_scans')->orderBy('photo_id')->pluck('photo_id')->all())
            ->toBe($kept ? [$photo->id, $trashed->id, $other->id] : [$other->id]);
    })->with([
        'per account' => ['per_user', false],
        'shared' => ['global', true],
    ]);

    it('keeps the people of the shared library', function () {
        faceTaggingSettings(['scope' => FaceTagging::GLOBAL]);
        $admin = actingAsRole(Role::Admin);
        $leaving = userWithRole(Role::Admin);
        $photo = faceTaggingPhoto($leaving);
        $anna = FaceLibrary::createPersona($leaving, [faceTaggingFace($photo)->id], 'Anna');

        AccountDeletion::deleteKeepingAlbums($leaving, $admin);

        expect($anna->fresh()->owner_id)->toBeNull()
            ->and($anna->faces()->count())->toBe(1)
            ->and(Tagging::namesOf($photo))->toBe(['Anna']);
    });
});

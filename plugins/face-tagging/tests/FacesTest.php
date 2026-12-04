<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\Setting;
use App\Support\SiteSettings;
use App\Support\Tagging;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use Plugins\FaceTagging\FaceTagging;
use Plugins\FaceTagging\Filament\Faces;
use Plugins\FaceTagging\Models\Persona;

describe('access', function () {
    it('sends guests to the login page', function () {
        $this->get(Faces::getUrl())->assertRedirect();

        $this->assertGuest();
    });

    it('returns 403 to people who may not use face tagging', function (Role $role, array $chosen) {
        faceTaggingSettings(['roles' => $chosen]);

        $this->actingAs(userWithRole($role))->get(Faces::getUrl())->assertForbidden();
    })->with([
        'an uploader whose role was not chosen' => [Role::Uploader, []],
        'a moderator while only uploaders were chosen' => [Role::Moderator, ['uploader']],
        'a chosen role that cannot open the admin' => [Role::User, ['user']],
    ]);

    it('opens for people who manage plugins', function (Role $role) {
        $this->actingAs(userWithRole($role))->get(Faces::getUrl())->assertOk();
    })->with(['super admin' => Role::SuperAdmin, 'admin' => Role::Admin]);

    it('opens for a chosen role', function () {
        $this->actingAs(faceTaggingUploader())->get(Faces::getUrl())->assertOk();
    });

    it('opens for members of a chosen group, whatever their role', function () {
        $group = Group::factory()->create();
        $member = userWithRole(Role::Uploader);
        $group->users()->attach($member);
        faceTaggingSettings(['groups' => [$group->id]]);

        $this->actingAs($member)->get(Faces::getUrl())->assertOk();
        $this->actingAs(userWithRole(Role::Uploader))->get(Faces::getUrl())->assertForbidden();
    });

    it('says that someone has to set up the database first', function () {
        FaceTagging::removeData();

        $this->actingAs(userWithRole(Role::Admin))->get(Faces::getUrl())
            ->assertOk()
            ->assertSee(__('face-tagging::faces.not_set_up'));
    });
});

describe('the unnamed faces', function () {
    beforeEach(fn () => $this->user = actingAsRole(Role::Admin));

    it('lists them without named, ignored and trashed ones, and counts what is waiting', function () {
        $unnamed = faceTaggingFace(faceTaggingPhoto($this->user));
        $named = faceTaggingFace(faceTaggingPhoto($this->user), faceTaggingPersona($this->user));
        $ignored = faceTaggingFace(faceTaggingPhoto($this->user), attributes: ['dismissed' => true]);
        $trashedPhoto = faceTaggingPhoto($this->user);
        $trashed = faceTaggingFace($trashedPhoto);
        $trashedPhoto->delete();

        Livewire::test(Faces::class)
            ->assertCanSeeTableRecords([$unnamed])
            ->assertCanNotSeeTableRecords([$named, $ignored, $trashed])
            ->assertViewHas('unnamedCount', 1)
            ->assertViewHas('peopleCount', 1)
            ->assertViewHas('waiting', 0)
            ->assertActionHidden(TestAction::make('remove')->table()->bulk());
    });

    it('names one face as a new person and tags the photo', function () {
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo);

        Livewire::test(Faces::class)
            ->callAction(TestAction::make('name')->table($face), data: ['name' => 'Anna'])
            ->assertHasNoFormErrors()
            ->assertNotified(__('face-tagging::faces.named'));

        expect($face->fresh()->persona->label)->toBe('Anna')
            ->and(Tagging::namesOf($photo))->toBe(['Anna']);
    });

    it('adds the selected faces to a person there already is', function () {
        $anna = faceTaggingPersona($this->user);
        $faces = [faceTaggingFace(faceTaggingPhoto($this->user)), faceTaggingFace(faceTaggingPhoto($this->user))];

        Livewire::test(Faces::class)
            ->selectTableRecords([$faces[0]->id, $faces[1]->id])
            ->callAction(TestAction::make('nameSelected')->table()->bulk(), data: ['persona' => $anna->id])
            ->assertHasNoFormErrors();

        expect($anna->faces()->count())->toBe(2)
            ->and(Persona::query()->count())->toBe(1);
    });

    it('asks for a usable name when no person is chosen', function (string $name) {
        $face = faceTaggingFace(faceTaggingPhoto($this->user));

        Livewire::test(Faces::class)
            ->callAction(TestAction::make('name')->table($face), data: ['name' => $name])
            ->assertHasFormErrors(['name']);

        $this->assertDatabaseCount('face_tagging_personas', 0);
    })->with(['nothing' => '', 'only punctuation' => '!!!', 'longer than a tag' => str_repeat('a', 51)]);

    it('ignores the selected faces', function () {
        $face = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor());

        Livewire::test(Faces::class)
            ->selectTableRecords([$face->id])
            ->callAction(TestAction::make('dismiss')->table()->bulk())
            ->assertNotified(__('face-tagging::faces.dismissed'))
            ->assertCanNotSeeTableRecords([$face]);

        expect($face->fresh()->only(['dismissed', 'embedding']))->toBe(['dismissed' => true, 'embedding' => null]);
    });

    it('still names a face while the photo cannot be tagged, and says why', function (string $setting, string $reason) {
        Setting::put($setting, false);
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo);

        Livewire::test(Faces::class)
            ->assertSee(__("face-tagging::faces.{$reason}"))
            ->callAction(TestAction::make('name')->table($face), data: ['name' => 'Anna'])
            ->assertHasNoFormErrors()
            ->assertNotified(__('face-tagging::faces.named'));

        expect($face->fresh()->persona->name)->toBe('Anna')
            ->and(Tagging::namesOf($photo))->toBe([]);
    })->with([
        'tagging off' => [SiteSettings::TAGGING, 'tagging_off'],
        'custom tags off' => [SiteSettings::TAGS_ALLOW_CUSTOM, 'custom_tags_off'],
    ]);
});

describe('people', function () {
    beforeEach(fn () => $this->user = actingAsRole(Role::Admin));

    it('offers renaming on a person\'s page but not in the list', function () {
        $photo = faceTaggingPhoto($this->user);
        $anna = faceTaggingPersona($this->user);
        $face = faceTaggingFace($photo, $anna);

        Livewire::test(Faces::class, ['tab' => 'people'])->assertActionDoesNotExist(TestAction::make('rename')->table($anna));

        Livewire::test(Faces::class, ['person' => $anna->id])
            ->assertCanSeeTableRecords([$face])
            ->callAction('rename', data: ['name' => 'Anne'])
            ->assertHasNoFormErrors()
            ->assertNotified(__('face-tagging::faces.renamed'));

        expect($anna->fresh()->label)->toBe('Anne');
    });

    it('ignores renaming from a page whose person was deleted meanwhile', function () {
        $anna = faceTaggingPersona($this->user);
        $page = Livewire::test(Faces::class, ['person' => $anna->id]);

        $anna->delete();

        $page->call('mountAction', 'rename')->assertOk()->assertSet('mountedActions', []);
    });

    it('removes selected faces from the person whose page is open', function () {
        $anna = faceTaggingPersona($this->user);
        $face = faceTaggingFace(faceTaggingPhoto($this->user), $anna);

        Livewire::test(Faces::class, ['person' => $anna->id])
            ->selectTableRecords([$face->id])
            ->callAction(TestAction::make('remove')->table()->bulk())
            ->assertCanNotSeeTableRecords([$face]);

        expect($face->fresh()->only(['persona_id', 'locked']))->toBe(['persona_id' => null, 'locked' => true]);
    });

    it('goes on to the other person after merging from a person\'s page', function () {
        [$anna, $ben] = [faceTaggingPersona($this->user, 'Anna'), faceTaggingPersona($this->user, 'Ben')];

        Livewire::test(Faces::class, ['person' => $anna->id])
            ->callAction('merge', data: ['into' => $ben->id])
            ->assertRedirect(Faces::getUrl(['person' => $ben->id]));

        $this->assertModelMissing($anna);
    });

    it('goes back to the list after deleting from a person\'s page', function () {
        $anna = faceTaggingPersona($this->user);
        $face = faceTaggingFace(faceTaggingPhoto($this->user), $anna, faceTaggingDescriptor());

        Livewire::test(Faces::class, ['person' => $anna->id])
            ->callAction('delete')
            ->assertRedirect(Faces::getUrl(['tab' => 'people']));

        $this->assertModelMissing($anna);
        $this->assertModelMissing($face);
    });

    it('finds accounts by name or address to link, and saves and removes the link', function () {
        $anna = faceTaggingPersona($this->user);
        $byName = userWithRole(Role::User, ['name' => 'Quentin Moss', 'email' => 'q@example.com']);
        $byMail = userWithRole(Role::User, ['name' => 'Rita Vale', 'email' => 'quentins.wife@example.com']);

        $page = Livewire::test(Faces::class, ['tab' => 'people'])->mountAction(TestAction::make('link')->table($anna));
        $select = $page->instance()->getSchema('mountedActionSchema0')->getComponent(fn ($component) => $component instanceof Select);

        expect($select->getSearchResults('quentin'))->toBe([$byName->id => 'Quentin Moss', $byMail->id => 'Rita Vale'])
            ->and($select->getSearchResults('%'))->toBe([]);

        $page->fillForm(['user' => $byName->id])->callMountedAction()->assertHasNoFormErrors();

        expect($anna->fresh()->user_id)->toBe($byName->id);
        Livewire::test(Faces::class, ['person' => $anna->id])
            ->assertSee(__('face-tagging::faces.linked_to', ['name' => 'Quentin Moss']))
            ->callAction('link', data: ['user' => null]);

        expect($anna->fresh()->user_id)->toBeNull();
    });

    it('adds missing tags on request, which is not offered while tagging is off', function () {
        $photo = faceTaggingPhoto($this->user);
        $anna = faceTaggingPersona($this->user);
        faceTaggingFace($photo, $anna);

        Livewire::test(Faces::class, ['tab' => 'people'])->callAction(TestAction::make('applyTags')->table($anna));

        expect(Tagging::namesOf($photo))->toBe(['Anna']);

        Setting::put(SiteSettings::TAGGING, false);

        Livewire::test(Faces::class, ['tab' => 'people'])->assertActionHidden(TestAction::make('applyTags')->table($anna));
    });
});

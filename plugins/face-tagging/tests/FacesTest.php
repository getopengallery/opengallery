<?php

use App\Enums\Role;
use App\Enums\Visibility;
use App\Filament\Resources\Photos\PhotoResource;
use App\Filament\Resources\Users\UserResource;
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

    it('says that someone has to set up the database first, and offers the settings only to who may open them', function () {
        FaceTagging::removeData();

        $this->actingAs(userWithRole(Role::Admin))->get(Faces::getUrl())
            ->assertOk()
            ->assertSee(__('face-tagging::faces.not_set_up_heading'))
            ->assertSee(__('face-tagging::faces.not_set_up'))
            ->assertSee(__('face-tagging::faces.open_settings'));

        $this->actingAs(faceTaggingUploader())->get(Faces::getUrl())
            ->assertOk()
            ->assertSee(__('face-tagging::faces.not_set_up'))
            ->assertDontSee(__('face-tagging::faces.open_settings'));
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

        $page = Livewire::test(Faces::class)
            ->assertCanSeeTableRecords([$unnamed])
            ->assertCanNotSeeTableRecords([$named, $ignored, $trashed])
            ->assertViewHas('waiting', 0)
            ->assertActionVisible(TestAction::make('nameSelected')->table()->bulk())
            ->assertActionVisible(TestAction::make('dismiss')->table()->bulk())
            ->assertActionHidden(TestAction::make('remove')->table()->bulk());

        // Unnamed faces, people.
        expect(array_column($page->instance()->tabSwitch()->getData()['tabs'], 2))->toBe([1, 1]);
    });

    it('names one face as a new person and tags the photo', function () {
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo);

        Livewire::test(Faces::class)
            ->selectTableRecords([$face->id])
            ->callAction(TestAction::make('nameSelected')->table()->bulk(), data: ['name' => 'Anna'])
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
            ->selectTableRecords([$face->id])
            ->callAction(TestAction::make('nameSelected')->table()->bulk(), data: ['name' => $name])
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
            ->selectTableRecords([$face->id])
            ->callAction(TestAction::make('nameSelected')->table()->bulk(), data: ['name' => 'Anna'])
            ->assertHasNoFormErrors()
            ->assertNotified(__('face-tagging::faces.named'));

        expect($face->fresh()->persona->name)->toBe('Anna')
            ->and(Tagging::namesOf($photo))->toBe([]);
        Livewire::test(Faces::class, ['tab' => 'people'])->assertSee(__("face-tagging::faces.{$reason}"));
    })->with([
        'tagging off' => [SiteSettings::TAGGING, 'tagging_off'],
        'custom tags off' => [SiteSettings::TAGS_ALLOW_CUSTOM, 'custom_tags_off'],
    ]);
});

describe('the Unnamed / People switch', function () {
    beforeEach(fn () => $this->user = actingAsRole(Role::Admin));

    it('changes the list in place and starts it afresh', function () {
        $face = faceTaggingFace(faceTaggingPhoto($this->user, attributes: ['title' => 'Lake']));
        $anna = faceTaggingPersona($this->user);

        $page = Livewire::test(Faces::class, ['tab' => 'nonsense'])
            ->assertSet('tab', 'unnamed')
            ->assertSeeHtml('setTab(')
            ->assertSee(__('face-tagging::faces.subheading'))
            ->searchTable('Lake')
            ->selectTableRecords([$face->id])
            ->call('setTab', 'people')
            ->assertSet('tab', 'people')
            ->assertSet('tableSearch', '')
            ->assertSet('tableRecordsPerPage', 25)
            ->assertDispatched('deselectAllTableRecords')
            ->assertSee(__('face-tagging::faces.people_subheading'));

        expect($page->instance()->getTableRecords()->sole()->is($anna))->toBeTrue();

        $page->sortTable('faces_count')
            ->searchTable('nobody')
            ->call('setTab', 'nonsense')
            ->assertSet('tab', 'unnamed')
            ->assertSet('tableSearch', '')
            ->assertSet('tableSort', null)
            ->assertSet('tableRecordsPerPage', 50);

        expect($page->instance()->getTableRecords()->sole()->is($face))->toBeTrue();

        $anna->delete();

        // The empty list's button switches in place too, instead of loading a page.
        $page->call('setTab', 'people')
            ->assertActionVisible(TestAction::make('showUnnamed')->table())
            ->assertSeeHtml('$wire.setTab(');
    });
});

it('links a face to its photo only for people who may view the photo', function () {
    faceTaggingSettings(['scope' => FaceTagging::GLOBAL]);
    [$owner, $me] = [faceTaggingUploader(), faceTaggingUploader()];
    [$open, $binned] = [faceTaggingPhoto($owner, Visibility::Public), faceTaggingPhoto($owner, Visibility::Public)];
    $faces = [faceTaggingFace($open), faceTaggingFace($binned)];
    // Still in the shared library, but only in an album in the trash.
    $binned->albums->sole()->delete();
    $this->actingAs($me);

    Livewire::test(Faces::class)
        ->assertCanSeeTableRecords($faces)
        ->assertSeeHtml('href="'.PhotoResource::detailUrl($open).'"')
        ->assertDontSeeHtml('href="'.PhotoResource::detailUrl($binned).'"');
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
            ->assertDontSeeHtml('setTab(')
            ->assertActionVisible(TestAction::make('remove')->table()->bulk())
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

    it('links the account name to the user only for someone who may edit accounts', function () {
        [$first, $second] = [userWithRole(Role::User), userWithRole(Role::User, ['name' => 'Quentin Moss'])];
        faceTaggingPersona($this->user, 'Anna', $first);

        Livewire::test(Faces::class, ['tab' => 'people'])
            ->assertSeeHtml('href="'.UserResource::getUrl('edit', ['record' => $first]).'"');

        $uploader = faceTaggingUploader();
        faceTaggingPersona($uploader, 'Ben', $second);

        Livewire::actingAs($uploader)->test(Faces::class, ['tab' => 'people'])
            ->assertSee('Quentin Moss')
            ->assertDontSeeHtml('href="'.UserResource::getUrl('edit', ['record' => $second]).'"');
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

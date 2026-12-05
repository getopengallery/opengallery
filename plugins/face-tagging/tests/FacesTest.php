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
use Plugins\FaceTagging\FaceLibrary;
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
            ->assertSeeHtml("mountAction('nameFace', { face: {$unnamed->id} })")
            ->assertSeeHtml("mountAction('ignoreFace', { face: {$unnamed->id} })")
            // Handled one by one: nothing to select, no bulk actions.
            ->assertActionDoesNotExist(TestAction::make('nameSelected')->table()->bulk())
            ->assertActionDoesNotExist(TestAction::make('dismiss')->table()->bulk());

        // Unnamed faces, people.
        expect(array_column($page->instance()->tabSwitch()->getData()['tabs'], 2))->toBe([1, 1]);
    });

    it('names one face as a new person and tags the photo', function () {
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo);

        Livewire::test(Faces::class)
            ->callAction(TestAction::make('nameFace')->arguments(['face' => $face->id]), data: ['persona' => 'new:Anna'])
            ->assertHasNoFormErrors()
            ->assertNotified(__('face-tagging::faces.named'))
            ->assertCanNotSeeTableRecords([$face]);

        expect($face->fresh()->persona->label)->toBe('Anna')
            ->and(Tagging::namesOf($photo))->toBe(['Anna']);
    });

    it('adds a face to a person there already is', function () {
        $anna = faceTaggingPersona($this->user);
        $face = faceTaggingFace(faceTaggingPhoto($this->user));

        Livewire::test(Faces::class)
            ->callAction(TestAction::make('nameFace')->arguments(['face' => $face->id]), data: ['persona' => $anna->id])
            ->assertHasNoFormErrors();

        expect($face->fresh()->persona_id)->toBe($anna->id)
            ->and(Persona::query()->count())->toBe(1);
    });

    it('offers matching people, then creating what was typed, even when the name is taken', function () {
        [$anna, $joanna] = [faceTaggingPersona($this->user, 'Anna'), faceTaggingPersona($this->user, 'Joanna')];
        $ben = faceTaggingPersona($this->user, 'Ben');
        $face = faceTaggingFace(faceTaggingPhoto($this->user));
        $create = fn (string $name): array => ["new:{$name}" => __('face-tagging::faces.create_person', ['name' => $name])];

        $page = Livewire::test(Faces::class)->mountAction(TestAction::make('nameFace')->arguments(['face' => $face->id]));
        $select = $page->instance()->getSchema('mountedActionSchema0')->getComponent(fn ($component) => $component instanceof Select);

        expect($select->getOptions())->toBe([$anna->id => 'Anna', $ben->id => 'Ben', $joanna->id => 'Joanna'])
            ->and($select->getSearchResults('  Anna '))->toBe([$anna->id => 'Anna', $joanna->id => 'Joanna', 'new:Anna' => __('face-tagging::faces.create_another_person', ['name' => 'Anna'])])
            ->and($select->getSearchResults('Cleo'))->toBe($create('Cleo'))
            ->and($select->getSearchResults(str_repeat('a', 50)))->toBe($create(str_repeat('a', 50)))
            ->and($select->getSearchResults(str_repeat('a', 51)))->toBe([])
            ->and($select->getSearchResults('!!!'))->toBe([]);
    });

    it('offers another person only when someone is already called or tagged what was typed', function (string $typed, string $label) {
        faceTaggingPersona($this->user, 'Anna');
        faceTaggingPersona($this->user, 'Bo (2)')->update(['name' => 'Bo']);
        $face = faceTaggingFace(faceTaggingPhoto($this->user));

        $page = Livewire::test(Faces::class)->mountAction(TestAction::make('nameFace')->arguments(['face' => $face->id]));
        $select = $page->instance()->getSchema('mountedActionSchema0')->getComponent(fn ($component) => $component instanceof Select);

        expect($select->getSearchResults($typed)["new:{$typed}"])->toBe(__("face-tagging::faces.{$label}", ['name' => $typed]));
    })->with([
        'a name there is' => ['Anna', 'create_another_person'],
        'a name in another case' => ['aNNA', 'create_another_person'],
        'a name tagged differently' => ['BO', 'create_another_person'],
        'a tag label' => ['bo (2)', 'create_another_person'],
        'part of a name' => ['Ann', 'create_person'],
        'a name only _ would match' => ['A_na', 'create_person'],
        'a name only % would match' => ['A%a', 'create_person'],
    ]);

    it('creates a second person when the name typed is taken', function () {
        $anna = faceTaggingPersona($this->user);
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo);

        Livewire::test(Faces::class)
            ->callAction(TestAction::make('nameFace')->arguments(['face' => $face->id]), data: ['persona' => 'new:Anna'])
            ->assertHasNoFormErrors();

        expect($face->fresh()->persona->only(['name', 'label']))->toBe(['name' => 'Anna', 'label' => 'Anna (2)'])
            ->and($face->fresh()->persona_id)->not->toBe($anna->id)
            ->and(Tagging::namesOf($photo))->toBe(['Anna (2)']);
    });

    it('asks for a person or a usable new name', function (string $choice) {
        $face = faceTaggingFace(faceTaggingPhoto($this->user));

        Livewire::test(Faces::class)
            ->callAction(TestAction::make('nameFace')->arguments(['face' => $face->id]), data: ['persona' => $choice])
            ->assertHasFormErrors(['persona']);

        $this->assertDatabaseCount('face_tagging_personas', 0);
        expect($face->fresh()->persona_id)->toBeNull()
            ->and(faceTaggingChanges())->toBe([]);
    })->with([
        'nothing' => '',
        'an empty new name' => 'new:',
        'only punctuation' => 'new:!!!',
        'longer than a tag' => 'new:'.str_repeat('a', 51),
        'a person who does not exist' => '999999',
    ]);

    it('ignores a face only after asking', function () {
        $face = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor());

        $page = Livewire::test(Faces::class)
            ->mountAction(TestAction::make('ignoreFace')->arguments(['face' => $face->id]))
            ->assertActionMounted(TestAction::make('ignoreFace')->arguments(['face' => $face->id]));

        expect($face->fresh()->dismissed)->toBeFalse();

        $page->callMountedAction()
            ->assertNotified(__('face-tagging::faces.dismissed'))
            ->assertCanNotSeeTableRecords([$face]);

        expect($face->fresh()->only(['dismissed', 'embedding']))->toBe(['dismissed' => true, 'embedding' => null]);
    });

    it('does nothing from a tile once the face is no longer unnamed', function (string $action, Closure $decide) {
        $face = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor());
        $tile = TestAction::make($action)->arguments(['face' => $face->id]);
        $stale = Livewire::test(Faces::class)->mountAction($tile)->set('mountedActions.0.data.persona', 'new:Eve');

        // Decided elsewhere while the pop-up was open.
        $decide($this->user, $face);
        $decided = $face->fresh()->only(['persona_id', 'dismissed']);
        $changes = faceTaggingChanges();

        $stale->call('callMountedAction')->assertOk();

        expect($face->fresh()->only(['persona_id', 'dismissed']))->toBe($decided)
            ->and(faceTaggingChanges())->toBe($changes);
        Livewire::test(Faces::class)->assertActionHidden($tile);
    })->with(['naming' => 'nameFace', 'ignoring' => 'ignoreFace'])->with([
        'a face named meanwhile' => [fn ($user, $face) => FaceLibrary::createPersona($user, [$face->id], 'Anna')],
        'a face ignored meanwhile' => [fn ($user, $face) => FaceLibrary::dismiss($user, [$face->id])],
    ]);

    it('still names a face while the photo cannot be tagged, and says why', function (string $setting, string $reason) {
        Setting::put($setting, false);
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo);

        Livewire::test(Faces::class)
            ->assertSee(__("face-tagging::faces.{$reason}"))
            ->callAction(TestAction::make('nameFace')->arguments(['face' => $face->id]), data: ['persona' => 'new:Anna'])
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
            ->assertSeeHtml('class="og-segmented og-layout-switch"')
            ->assertSeeHtml('setTab(')
            ->assertSee(__('face-tagging::faces.subheading'))
            ->searchTable('Lake')
            ->call('setTab', 'people')
            ->assertSet('tab', 'people')
            ->assertSet('tableSearch', '')
            ->assertSet('tableRecordsPerPage', 25)
            ->assertSee(__('face-tagging::faces.people_subheading'))
            ->assertSeeHtml('class="og-segmented og-layout-switch"');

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

    it('moves and ignores the selected faces on a person\'s page', function () {
        [$anna, $ben] = [faceTaggingPersona($this->user, 'Anna'), faceTaggingPersona($this->user, 'Ben')];
        [$moved, $ignored] = [faceTaggingFace(faceTaggingPhoto($this->user), $anna), faceTaggingFace(faceTaggingPhoto($this->user), $anna)];

        Livewire::test(Faces::class, ['person' => $anna->id])
            ->selectTableRecords([$moved->id])
            ->callAction(TestAction::make('nameSelected')->table()->bulk(), data: ['persona' => $ben->id])
            ->assertHasNoFormErrors()
            ->selectTableRecords([$ignored->id])
            ->callAction(TestAction::make('dismiss')->table()->bulk())
            ->assertNotified(__('face-tagging::faces.dismissed'))
            ->assertCanNotSeeTableRecords([$moved, $ignored]);

        expect($moved->fresh()->persona_id)->toBe($ben->id)
            ->and($ignored->fresh()->dismissed)->toBeTrue();
    });

    it('splits selected faces off as a new person, never offering the person whose page is open', function () {
        [$anna, $ben] = [faceTaggingPersona($this->user, 'Anna'), faceTaggingPersona($this->user, 'Ben')];
        $face = faceTaggingFace(faceTaggingPhoto($this->user), $anna);

        $page = Livewire::test(Faces::class, ['person' => $anna->id])
            ->selectTableRecords([$face->id])
            ->mountAction(TestAction::make('nameSelected')->table()->bulk());
        $select = $page->instance()->getSchema('mountedActionSchema0')->getComponent(fn ($component) => $component instanceof Select);

        expect($select->getOptions())->toBe([$ben->id => 'Ben'])
            ->and($select->getSearchResults('Anna'))->toBe(['new:Anna' => __('face-tagging::faces.create_another_person', ['name' => 'Anna'])]);

        $page->fillForm(['persona' => $anna->id])->callMountedAction()->assertHasFormErrors(['persona']);

        expect($face->fresh()->persona_id)->toBe($anna->id);

        $page->fillForm(['persona' => 'new:Anna'])->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertCanNotSeeTableRecords([$face]);

        expect($face->fresh()->persona->label)->toBe('Anna (2)');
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

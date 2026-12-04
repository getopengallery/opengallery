<?php

use App\Enums\Role;
use App\Models\Group;
use App\Support\Tagging;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Plugins\FaceTagging\FaceLibrary;
use Plugins\FaceTagging\FaceTagging;
use Plugins\FaceTagging\Filament\Settings;
use Plugins\FaceTagging\Scanner;

it('returns 403 to someone who may use face tagging but not manage plugins', function () {
    $this->actingAs(faceTaggingUploader())->get(Settings::getUrl())->assertForbidden();
});

describe('for someone who manages plugins', function () {
    beforeEach(fn () => $this->user = actingAsRole(Role::Admin));

    it('saves who may use it, how libraries are kept apart and how strict it is', function () {
        $group = Group::factory()->create();

        Livewire::test(Settings::class)
            ->assertFormSet(['scope' => FaceTagging::PER_USER, 'match' => 60, 'confidence' => 50])
            ->fillForm(['roles' => ['uploader'], 'groups' => [$group->id], 'scope' => FaceTagging::GLOBAL, 'match' => 75, 'confidence' => 35])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('face-tagging::settings.saved'));

        expect(FaceTagging::setting('roles'))->toBe(['uploader'])
            ->and(FaceTagging::setting('groups'))->toBe([$group->id])
            ->and(FaceTagging::isGlobal())->toBeTrue()
            ->and(FaceTagging::matchThreshold())->toBe(0.75)
            ->and(FaceTagging::minConfidence())->toBe(0.35)
            ->and(FaceTagging::allows(userWithRole(Role::Uploader)))->toBeTrue();
    });

    it('offers to set up the database while it is missing', function () {
        FaceTagging::removeData();

        Livewire::test(Settings::class)
            ->assertSee(__('face-tagging::settings.needs_database'))
            ->assertActionHidden('rescan')
            ->assertActionHidden('removeData')
            ->callAction('setUp')
            ->assertNotified(__('face-tagging::settings.set_up_done'))
            ->assertActionHidden('setUp');

        expect(FaceTagging::isSetUp())->toBeTrue();
    });

    it('puts every photo back on the waiting list without losing faces', function () {
        $photo = faceTaggingPhoto($this->user);
        $face = faceTaggingFace($photo, faceTaggingPersona($this->user));
        Scanner::fail($photo, 'broken');

        Livewire::test(Settings::class)->callAction('rescan')->assertNotified(__('face-tagging::settings.rescan_done'));

        $this->assertDatabaseCount('face_tagging_scans', 0);
        $this->assertModelExists($face);
    });

    it('removes all face data, and the added tags only when asked to', function (bool $removeTags, array $left) {
        $added = tagged(faceTaggingPhoto($this->user), 'Beach');
        $byHand = tagged(faceTaggingPhoto($this->user), 'Anna');
        FaceLibrary::createPersona($this->user, [faceTaggingFace($added)->id, faceTaggingFace($byHand)->id], 'Anna');

        Livewire::test(Settings::class)
            ->callAction('removeData', data: ['remove_tags' => $removeTags])
            ->assertNotified(__('face-tagging::settings.remove_data_done'));

        expect(FaceTagging::isSetUp())->toBeFalse()
            ->and(Tagging::namesOf($added))->toBe($left)
            ->and(Tagging::namesOf($byHand))->toBe(['Anna']);
    })->with([
        'keeping the tags' => [false, ['Anna', 'Beach']],
        'removing the tags' => [true, ['Beach']],
    ]);

    it('lists the recent changes with who made them', function () {
        Livewire::test(Settings::class)->assertSee(__('face-tagging::settings.history_empty'));

        $anna = FaceLibrary::createPersona($this->user, [faceTaggingFace(faceTaggingPhoto($this->user))->id], 'Anna');
        FaceLibrary::rename($this->user, $anna, 'Anne');
        FaceLibrary::delete($this->user, $anna);
        DB::table('face_tagging_audit')->where('action', 'delete')->update(['actor_id' => null]);

        Livewire::test(Settings::class)
            ->assertSeeInOrder([
                __('face-tagging::settings.history_deleted_account').' · '.__('face-tagging::settings.action_delete').' · Anne',
                e($this->user->name).' · '.__('face-tagging::settings.action_rename').' · Anna → Anne',
            ], false);
    });
});

<?php

use App\Enums\ActivityType;
use App\Enums\AlbumKind;
use App\Enums\CollaboratorRole;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Filament\Actions\ActionIcons;
use App\Filament\Resources\Albums\AlbumResource;
use App\Filament\Resources\Photos\Pages\EditPhoto;
use App\Filament\Resources\Photos\Pages\ListPhotos;
use App\Filament\Resources\Photos\Pages\ListTrashedPhotos;
use App\Filament\Resources\Photos\Pages\ViewPhoto;
use App\Filament\Resources\Photos\PhotoResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Tables\FilterBar;
use App\Filament\Tables\MediaGrid;
use App\Filament\Trash\TrashActions;
use App\Models\ActivityEvent;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Support\SiteSettings;
use App\Support\Tagging;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('gallery'));

describe('for an administrator', function () {
    beforeEach(fn () => $this->admin = actingAsRole(Role::Admin));

    it('runs the same number of queries however many people uploaded the listed photos', function () {
        $album = Album::factory()->create();
        $upload = fn (User $uploader) => Photo::factory()->inAlbum($album)->create(['uploader_id' => $uploader->id]);
        session(['media-layout' => ListPhotos::LIST]);
        $queries = fn () => countQueries(fn () => Livewire::test(ListPhotos::class, ['mediaLayout' => ListPhotos::LIST]));
        $upload(userWithRole(Role::Uploader));
        $queries();
        $few = $queries();

        User::factory()->count(6)->create()->each(fn (User $uploader) => $upload($uploader->assignRole(Role::Uploader->value)));

        expect($queries())->toBe($few);
    });

    it('shows the library as a grid of compact tiles in each photo\'s shape and remembers a switch to the list', function () {
        $album = Album::factory()->create();
        galleryPhoto($album, name: 'Wide.jpg', width: 300, height: 200);
        $portrait = galleryPhoto($album, name: 'Tall.jpg', width: 200, height: 300);

        Livewire::test(ListPhotos::class)
            ->assertSet('mediaLayout', ListPhotos::GRID)
            ->assertCanSeeTableRecords([$portrait])
            ->assertSeeHtml('og-pick is-compact')
            ->assertSeeHtml('og-r-30')
            ->assertSeeHtml('og-r-13')
            ->assertSeeHtml(route('media.show', [$portrait->original(), 'small']).' 200w')
            ->assertSeeHtml('loading="eager" fetchpriority="high"')
            ->assertDontSeeHtml('loading="lazy"');
        // The script that completes the rows.
        $this->get(PhotoResource::getUrl('index'))->assertOk()->assertSee(Vite::asset('resources/js/admin/page.js'), false);

        Livewire::test(ListPhotos::class)
            ->call('setLayout', ListPhotos::LIST)
            ->assertSet('mediaLayout', ListPhotos::LIST)
            ->assertCanSeeTableRecords([$portrait]);
        Livewire::test(ListPhotos::class)->assertSet('mediaLayout', ListPhotos::LIST);

        expect(MediaGrid::ratioClass(new Photo(['width' => 8000, 'height' => 1000])))->toBe('og-r-'.MediaGrid::RATIO_MAX)
            ->and(MediaGrid::ratioClass(new Photo))->toBe('og-r-30');
    });

    it('puts the List / Grid switch at the end of the toolbar of the library and its trash only, marking the current layout', function () {
        galleryPhoto(Album::factory()->create(), name: 'Switch.jpg', width: 300, height: 200);
        $pressedButton = fn (string $html): string => preg_match('/aria-pressed="true"\s+title="(\w+)"/', $html, $match) ? $match[1] : '';

        $grid = $this->get(PhotoResource::getUrl('index'))
            ->assertOk()
            ->assertSeeHtml('class="og-segmented og-layout-switch"')
            ->assertSeeHtml("wire:click=\"setLayout('list')\"")
            ->assertSeeHtml("wire:click=\"setLayout('grid')\"");
        $this->get(PhotoResource::getUrl('trash'))->assertOk()->assertSeeHtml('class="og-segmented og-layout-switch"');
        $this->get(AlbumResource::getUrl())->assertOk()->assertDontSeeHtml('class="og-segmented og-layout-switch"');

        expect($pressedButton($grid->getContent()))->toBe('Grid');

        Livewire::test(ListPhotos::class)
            ->call('setLayout', ListPhotos::LIST)
            ->assertSeeHtml('class="og-segmented og-layout-switch"');

        expect($pressedButton($this->get(PhotoResource::getUrl('index'))->getContent()))->toBe('List');
    });

    it('offers one "Select all" control in the grid and the list, and no separate "Clear selection"', function () {
        galleryPhoto(Album::factory()->create(), name: 'Pick.jpg', width: 300, height: 200);

        $page = Livewire::test(ListPhotos::class)
            ->assertActionExists(TestAction::make('selectAll')->table())
            ->assertActionDoesNotExist(TestAction::make('clearSelection')->table());
        $this->get(PhotoResource::getUrl('index'))->assertOk()->assertSeeHtml('og-selection');

        $page->call('setLayout', ListPhotos::LIST)
            ->assertActionExists(TestAction::make('selectAll')->table());
    });

    it('rebuilds the table only when the layout really changes', function () {
        galleryPhoto(Album::factory()->create(), name: 'Layout.jpg', width: 300, height: 200);

        Livewire::test(ListPhotos::class)
            ->set('tableRecordsPerPage', 50)
            ->call('setLayout', ListPhotos::GRID)
            ->assertSet('tableRecordsPerPage', 50)
            ->call('setLayout', ListPhotos::LIST)
            ->assertSet('tableRecordsPerPage', 25);
    });

    it('disables "Select all" while the library has no photos', function () {
        $selectAllTag = fn (string $html): string => preg_match('/class="og-selection">.*?(<button[^>]*>)/s', $html, $match) ? $match[1] : '';

        expect($selectAllTag(Livewire::test(ListPhotos::class)->html()))->toContain('disabled="disabled"');

        galleryPhoto(Album::factory()->create(), name: 'Pick.jpg', width: 300, height: 200);

        expect($selectAllTag(Livewire::test(ListPhotos::class)->html()))->toContain('<button')->not->toContain('disabled="disabled"');
    });

    it('adds photos to a collection or an album with a hint on what happens to them', function () {
        $album = Album::factory()->create(['title' => 'Camp']);
        $collection = Album::factory()->collection()->create(['title' => 'Set']);
        $photo = galleryPhoto($album, name: 'Hint.jpg', width: 300, height: 200);

        $page = Livewire::test(ListPhotos::class)
            ->selectTableRecords([$photo->id])
            ->mountAction(TestAction::make('addToAlbum')->table()->bulk());

        expect($page->getMountedActionModalHtml())
            ->toContain('Choose an album or a collection.')
            ->not->toContain('Links the photos')
            ->not->toContain('Moves the photos here');

        expect($page->fillForm(['album_id' => $collection->id])->getMountedActionModalHtml())
            ->toContain('Links the photos; they stay where they are.')
            ->not->toContain('Moves the photos here');

        expect($page->fillForm(['album_id' => $album->id])->getMountedActionModalHtml())
            ->toContain('Moves the photos here, files included.')
            ->not->toContain('Links the photos');
    });

    it('links the albums and the uploader in the list layout and cuts long titles and names short', function () {
        $album = Album::factory()->create(['title' => 'Summer trip']);
        $uploader = User::factory()->create(['name' => str_repeat('Long name ', 8)]);
        $photo = galleryPhoto($album, $uploader, 'Linked.jpg', 300, 200);
        $photo->update(['title' => str_repeat('Very long title ', 6)]);

        Livewire::test(ListPhotos::class)
            ->call('setLayout', ListPhotos::LIST)
            ->assertCanSeeTableRecords([$photo])
            ->assertSeeHtml(AlbumResource::getUrl('edit', ['record' => $album]))
            ->assertSeeHtml(UserResource::getUrl('edit', ['record' => $uploader]))
            ->assertSee(Str::limit($photo->title, 40))
            ->assertSee(Str::limit($uploader->name, 40))
            // A photo can be in several albums, so each one is a badge; the single uploader is not.
            ->assertTableColumnExists('albums', fn ($column) => $column->isBadge())
            ->assertTableColumnExists('uploader.name', fn ($column) => ! $column->isBadge());
    });

    it('shows on the photo page where the photo is, who uploaded it and its camera data, and saves what is editable', function () {
        $parent = Album::factory()->create(['title' => 'Summer camp']);
        $album = Album::factory()->create(['title' => 'Day 3', 'parent_id' => $parent->id]);
        $uploader = User::factory()->create(['name' => 'Ulla Uploader']);
        $photo = galleryPhoto($album, $uploader, 'Hike.jpg', 300, 200);
        $photo->update(['exif' => ['Model' => 'X100V', 'FNumber' => '28/10', 'ExposureTime' => '1/250']]);
        $album->update(['cover_photo_id' => $photo->id]);

        $this->get(PhotoResource::getUrl('edit', ['record' => $photo]))
            ->assertOk()
            ->assertSee('Summer camp › Day 3')
            ->assertSee('Ulla Uploader')
            ->assertSee('hike.jpg')
            ->assertSee('X100V')
            ->assertSee('f/2.8')
            ->assertSee('1/250 s')
            ->assertSee(AlbumResource::getUrl('edit', ['record' => $album]), false)
            ->assertSee(UserResource::getUrl('edit', ['record' => $uploader]), false);

        Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->assertSee('Where it is')
            ->assertSee('History')
            ->set('data.title', 'Sunrise')
            ->set('data.taken_at', '2024-05-17 14:30:00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertNoRedirect();

        expect($photo->fresh())->title->toBe('Sunrise')
            ->and($photo->fresh()->taken_at->format('Y-m-d H:i'))->toBe('2024-05-17 14:30');
    });

    it('changes the license from the photo form (logged) and the bulk action, only while licensing is on', function () {
        $album = Album::factory()->create();
        $before = galleryPhoto($album, name: 'Beach.jpg', width: 300, height: 200);
        $other = galleryPhoto($album, name: 'Dunes.jpg', width: 200, height: 300);

        Livewire::test(EditPhoto::class, ['record' => $before->id])->assertFormFieldHidden('license_id');
        Livewire::test(ListPhotos::class)->assertActionHidden(TestAction::make('setLicense')->table()->bulk());

        $default = enableLicensing();
        $photo = galleryPhoto($album, name: 'Surf.jpg', width: 240, height: 160);
        expect($photo->license_id)->toBe($default->id);

        Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->assertFormFieldVisible('license_id')
            ->assertFormFieldEnabled('license_id')
            ->assertFormSet(['license_id' => $default->id])
            ->assertSeeHtml(e($default->displayDescription()))
            ->fillForm(['license_id' => packLicense('CC BY 4.0')->id])
            ->assertSeeHtml(e(packLicense('CC BY 4.0')->displayDescription()))
            ->assertSeeHtml('Read the license')
            ->call('save')
            ->assertHasNoFormErrors();

        expect($photo->fresh()->license_id)->toBe(packLicense('CC BY 4.0')->id);
        $event = ActivityEvent::where('type', ActivityType::Updated)->where('subject_type', Photo::class)->where('subject_id', $photo->id)->sole();
        expect($event->details())->toContain('License: All rights reserved → CC BY 4.0');

        Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->fillForm(['license_id' => null])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($photo->fresh()->license_id)->toBeNull();

        Livewire::test(ListPhotos::class)
            ->selectTableRecords([$photo->id, $other->id])
            ->callAction(TestAction::make('setLicense')->table()->bulk(), ['license_id' => packLicense('CC0 1.0')->id])
            ->assertNotified('License set for 2 photos');

        expect($photo->fresh()->license_id)->toBe(packLicense('CC0 1.0')->id)
            ->and($other->fresh()->license_id)->toBe(packLicense('CC0 1.0')->id);
    });

    it('logs the bulk license action as one entry that counts only the photos whose license changed', function () {
        enableLicensing();
        $album = Album::factory()->create();
        $changed = collect([[300, 200], [200, 300], [240, 160]])->map(fn (array $size) => galleryPhoto($album, null, 'P'.$size[0].'.jpg', ...$size));
        $already = tap(galleryPhoto($album, null, 'Done.jpg', 120, 80))->update(['license_id' => packLicense('CC0 1.0')->id]);
        $before = (int) ActivityEvent::max('id');

        Livewire::test(ListPhotos::class)
            ->selectTableRecords([...$changed->pluck('id')->all(), $already->id])
            ->callAction(TestAction::make('setLicense')->table()->bulk(), ['license_id' => packLicense('CC0 1.0')->id]);

        $event = ActivityEvent::where('id', '>', $before)->where('subject_type', Photo::class)->sole();
        expect($event->type)->toBe(ActivityType::Updated)
            ->and($event->properties['count'])->toBe(3)
            ->and(Photo::where('license_id', packLicense('CC0 1.0')->id)->count())->toBe(4);
    });

    it('moves photos into an album, links them into a collection and moves removed ones to "Unsorted uploads"', function () {
        $camp = Album::factory()->create(['title' => 'Camp']);
        $best = Album::factory()->create(['title' => 'Best of']);
        $set = Album::factory()->collection()->create(['title' => 'Set']);
        [$a, $b] = [galleryPhoto($camp, name: 'A.jpg', width: 300, height: 200), galleryPhoto($camp, name: 'B.jpg', width: 300, height: 200)];
        $unsorted = Photo::factory()->inAlbum(Album::inbox($this->admin))->create(['uploader_id' => $this->admin->id]);
        $mine = Album::factory()->for($this->admin, 'owner')->create();

        Livewire::test(ListPhotos::class)
            ->selectTableRecords([$a->id])
            ->callAction(TestAction::make('addToAlbum')->table()->bulk(), ['album_id' => $best->id])
            ->assertNotified('1 photo added to Best of');

        expect($a->fresh()->album_id)->toBe($best->id)
            ->and($best->fresh()->cover_photo_id)->toBe($a->id)
            ->and($camp->fresh()->cover_photo_id)->toBe($b->id);

        Livewire::test(ListPhotos::class)
            ->selectTableRecords([$b->id])
            ->callAction(TestAction::make('addToAlbum')->table()->bulk(), ['album_id' => $set->id])
            ->assertNotified('1 photo added to Set');

        expect($b->fresh()->album_id)->toBe($camp->id)
            ->and($set->photos()->pluck('photos.id')->all())->toBe([$b->id]);

        Livewire::test(ListPhotos::class)
            ->call('setLayout', ListPhotos::LIST)
            ->assertActionHasIcon(TestAction::make('removeFromAlbum')->table()->bulk(), ActionIcons::REMOVE)
            ->assertActionHasColor(TestAction::make('removeFromAlbum')->table()->bulk(), 'gray')
            ->selectTableRecords([$a->id, $b->id])
            ->callAction(TestAction::make('removeFromAlbum')->table()->bulk(), ['album_id' => $camp->id]);

        // A photo of another album is ignored; one of this album goes to the inbox of the album's owner, and stays in its collection.
        expect($a->fresh()->album_id)->toBe($best->id)
            ->and($b->fresh()->album_id)->toBe(Album::inbox($camp->owner)->id)
            ->and($set->photos()->pluck('photos.id')->all())->toBe([$b->id])
            ->and($camp->fresh()->cover_photo_id)->toBeNull();

        Livewire::test(ListPhotos::class)
            ->selectTableRecords([$b->id])
            ->callAction(TestAction::make('removeFromAlbum')->table()->bulk(), ['album_id' => $set->id]);

        expect($set->photos()->count())->toBe(0)
            ->and($b->fresh()->album_id)->toBe(Album::inbox($camp->owner)->id);

        // Photos in "Unsorted uploads" leave it when they are added to an album.
        Livewire::test(ListPhotos::class)
            ->selectTableRecords([$unsorted->id])
            ->callAction(TestAction::make('addToAlbum')->table()->bulk(), ['album_id' => $mine->id]);

        expect($unsorted->fresh()->album_id)->toBe($mine->id);
    });

    it('filters the library like every admin list, by upload date too, and keeps the filters in the list layout', function () {
        $album = Album::factory()->create();
        $old = galleryPhoto($album, name: 'Old.jpg', width: 300, height: 200);
        $old->forceFill(['created_at' => now()->subYear()])->saveQuietly();
        $new = galleryPhoto($album, name: 'New.jpg', width: 300, height: 200);

        $page = Livewire::test(ListPhotos::class);
        $table = $page->instance()->getTable();
        $filters = array_keys($table->getFilters());

        expect($table->getFiltersLayout())->toBe(FiltersLayout::Hidden)
            ->and(FilterBar::uses($table))->toBeTrue()
            ->and($table->hasDeferredFilters())->toBeFalse();

        $page->call('setLayout', ListPhotos::LIST);
        expect(array_keys($page->instance()->getTable()->getFilters()))->toBe($filters);

        $page->filterTable('uploaded', ['from' => now()->subWeek()->toDateString()])
            ->assertCanSeeTableRecords([$new])
            ->assertCanNotSeeTableRecords([$old]);
    });

    it('shows the filters as chips above the library, with the choice on the chip and a way to reset all', function () {
        $album = Album::factory()->create(['title' => 'Summer trip']);
        galleryPhoto($album, name: 'Beach.jpg');
        galleryPhoto(Album::factory()->create(), name: 'Elsewhere.jpg');

        $this->get(PhotoResource::getUrl('index'))
            ->assertOk()
            ->assertSee(['og-filter-chip', 'Album', 'Taken', 'Tags', 'Uploaded by', 'Shape', 'More filters'], false)
            ->assertDontSee('Reset all');

        $this->get(PhotoResource::getUrl('index', ['filters' => ['albums' => ['values' => [$album->id]], 'taken' => ['from' => '2024-01-01', 'until' => '2024-12-31']]]))
            ->assertOk()
            ->assertSee(['Summer trip', '01.01.2024 – 31.12.2024', 'Reset all'])
            ->assertSeeHtml('class="og-filter-bar"')
            // The chips replace Filament's own "Active filters" row.
            ->assertDontSeeHtml('class="fi-ta-filter-indicators');

        Livewire::test(ListPhotos::class)
            ->filterTable('albums', [$album->id])
            ->assertDontSeeHtml('class="fi-ta-filter-indicators')
            ->assertSeeHtml('class="og-filter-bar"');

        $this->get(PhotoResource::getUrl('index', ['filters' => ['albums' => ['values' => [$album->id]]]]))
            ->assertOk()
            ->assertSeeHtml('<div class="og-filter-summary">')
            ->assertSee('1 result');
        $this->get(PhotoResource::getUrl('index'))->assertDontSeeHtml('<div class="og-filter-summary">');
    });

    it('opens the library on the album of the dashboard\'s "Unsorted uploads" link', function () {
        $inbox = Album::inbox($this->admin);
        $waiting = Photo::factory()->inAlbum($inbox)->create(['uploader_id' => $this->admin->id]);
        $sorted = Photo::factory()->inAlbum(Album::factory()->create())->create();

        Livewire::withQueryParams(['filters' => ['albums' => ['values' => [$inbox->id]]]])
            ->test(ListPhotos::class)
            ->assertCanSeeTableRecords([$waiting])
            ->assertCanNotSeeTableRecords([$sorted]);
    });

    it('moves photos to the trash, hides them from the album and passes the cover on', function () {
        $album = Album::factory()->visibility(Visibility::Public)->create();
        [$first, $second] = [galleryPhoto($album, name: 'One.jpg', width: 300, height: 200), galleryPhoto($album, name: 'Two.jpg', width: 300, height: 200)];
        $media = $first->original();

        Livewire::test(ListPhotos::class)->call('setLayout', ListPhotos::LIST)->callAction(TestAction::make('delete')->table($first));

        expect($first->fresh()->trashed())->toBeTrue()
            ->and($album->fresh()->cover_photo_id)->toBe($second->id);
        $this->get(route('albums.show', $album))->assertDontSee(route('media.show', [$media, 'thumb']));
        auth()->logout();
        $this->get(route('media.show', [$media, 'thumb']))->assertNotFound();
    });

    it('opens the trash at its own address and offers only restore or delete permanently there', function () {
        $this->get(PhotoResource::getUrl('trash'))->assertOk()->assertSee('The trash is empty');

        foreach (['restore', 'forceDelete'] as $action) {
            Livewire::test(ListPhotos::class)->assertActionDoesNotExist(TestAction::make($action)->table()->bulk());
        }
        Livewire::test(ListTrashedPhotos::class)
            ->assertActionDoesNotExist(TestAction::make('delete')->table()->bulk())
            ->assertActionExists(TestAction::make('restore')->table()->bulk());
    });

    it('marks photos whose albums are all in the trash as not on the site', function () {
        $album = Album::factory()->create();
        Photo::factory()->inAlbum($album)->create();
        $album->delete();

        Livewire::test(ListPhotos::class)->assertSee('Not on the site');
    });

    it('restores photos and deletes them permanently including their files', function () {
        $photo = galleryPhoto(Album::factory()->create(), name: 'Lake.jpg', width: 300, height: 200);
        $file = $photo->original()->getPathRelativeToRoot();
        $photo->delete();

        Livewire::test(ListTrashedPhotos::class)
            ->call('setLayout', ListPhotos::LIST)
            ->assertActionExists(TestAction::make('view')->table($photo))
            ->assertActionExists(TestAction::make('restore')->table($photo))
            ->assertActionExists(TestAction::make('forceDelete')->table($photo))
            ->callAction(TestAction::make('restore')->table($photo));
        expect($photo->fresh()->trashed())->toBeFalse();

        $photo->delete();
        Livewire::test(ListTrashedPhotos::class)
            ->call('setLayout', ListPhotos::LIST)
            ->callAction(TestAction::make('forceDelete')->table($photo));

        expect(Photo::withTrashed()->find($photo->id))->toBeNull();
        Storage::disk('gallery')->assertMissing($file);
    });

    it('restores a photo from the read-only page and sends an editor on to the edit page', function () {
        $photo = galleryPhoto(Album::factory()->create(), name: 'Lake.jpg', width: 300, height: 200);
        $photo->delete();

        Livewire::test(ViewPhoto::class, ['record' => $photo->id])
            ->assertOk()
            ->callAction('restore')
            ->assertRedirect(PhotoResource::getUrl('edit', ['record' => $photo]));

        expect($photo->fresh()->trashed())->toBeFalse();
    });

    it('uses the photo page that fits the person for the activity link of a photo', function () {
        $photo = galleryPhoto(Album::factory()->create(), name: 'Lake.jpg', width: 300, height: 200);
        $event = ActivityEvent::factory()->make();
        $event->setRelation('subject', $photo);

        expect($event->subjectUrl())->toBe(PhotoResource::getUrl('edit', ['record' => $photo]));
    });

    it('offers and shows collections only while they are switched on', function () {
        $best = Album::factory()->collection()->create(['title' => 'Best of']);
        $photo = galleryPhoto(Album::factory()->create(['title' => 'Camp']), $this->admin);
        $best->addPhotos($photo);
        // The page of a photo in the trash: the infolist, not the form.
        $trashed = galleryPhoto($photo->album, $this->admin);
        $best->addPhotos($trashed);
        $trashed->delete();
        $newCollection = TestAction::make('newCollection')->table()->bulk();

        Livewire::test(EditPhoto::class, ['record' => $photo->id])->assertFormFieldIsVisible('collections');
        Livewire::test(ViewPhoto::class, ['record' => $trashed->id])->assertSee('Best of');
        Livewire::test(ListPhotos::class)->call('setLayout', ListPhotos::LIST)->assertActionVisible($newCollection);

        config(['gallery.collections_enabled' => false]);

        Livewire::test(EditPhoto::class, ['record' => $photo->id])->assertFormFieldIsHidden('collections')->assertFormFieldIsVisible('album_id');
        Livewire::test(ViewPhoto::class, ['record' => $trashed->id])->assertDontSee('Best of')->assertSee('Camp');
        Livewire::test(ListPhotos::class)->call('setLayout', ListPhotos::LIST)->assertActionHidden($newCollection);
    });

    it('refuses a collection as the album of a photo with a form error', function () {
        $camp = Album::factory()->create(['title' => 'Camp']);
        $best = Album::factory()->collection()->create(['title' => 'Best of']);
        $photo = galleryPhoto($camp, $this->admin);

        Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->set('data.album_id', $best->id)
            ->call('save')
            ->assertHasErrors(['data.album_id']);

        expect($photo->fresh()->album_id)->toBe($camp->id)
            ->and($best->photos()->count())->toBe(0);
    });

    it('puts a photo added to a collection in its form last in the collection', function () {
        $best = Album::factory()->collection()->create(['title' => 'Best of']);
        $camp = Album::factory()->create();
        [$first, $second] = [galleryPhoto($camp, $this->admin), galleryPhoto($camp, $this->admin)];
        $best->addPhotos($first);
        DB::table('collection_photo')->where('album_id', $best->id)->update(['sort_order' => 5]);

        Livewire::test(EditPhoto::class, ['record' => $second->id])
            ->set('data.collections', [$best->id])
            ->call('save')
            ->assertHasNoErrors();

        expect(DB::table('collection_photo')->where('album_id', $best->id)->orderBy('sort_order')->pluck('sort_order', 'photo_id')->all())->toBe([$first->id => 5, $second->id => 6]);
    });

    it('searches, names and sets the album and the collections in the photo form', function () {
        $secret = Album::factory()->create(['title' => 'Secret plans']);
        $best = Album::factory()->collection()->create(['title' => 'Best of']);
        $photo = galleryPhoto(Album::factory()->create(['title' => 'Camp']), $this->admin);

        $page = Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->set('data.album_id', $secret->id)
            ->set('data.collections', [$best->id]);

        expect(albumSelectOf($page)->getSearchResults('secret'))->toBe([$secret->id => 'Secret plans'])
            ->and(albumSelectOf($page)->getOptionLabel())->toBe('Secret plans')
            ->and(albumSelectOf($page, 'collections')->getSearchResults('best'))->toBe([$best->id => 'Best of'])
            ->and(albumSelectOf($page, 'collections')->getSearchResults('secret'))->toBe([]);

        $page->call('save')->assertHasNoErrors();

        expect($photo->fresh()->album_id)->toBe($secret->id)
            ->and($secret->photos()->count())->toBe(1)
            ->and($best->photos()->pluck('photos.id')->all())->toBe([$photo->id]);
    });

    it('shows a photo in its album and every collection it is in, and to everyone who can see one of them', function () {
        $private = Album::factory()->create(['title' => 'Family only']);
        $public = Album::factory()->collection()->visibility(Visibility::Public)->create(['title' => 'Best of']);
        $photo = galleryPhoto($private, name: 'Lake.jpg', width: 300, height: 200);
        $public->addPhotos($photo);
        $thumb = route('media.show', [$photo->original(), 'thumb']);
        $this->get(PhotoResource::getUrl('edit', ['record' => $photo]))->assertSee('Family only')->assertSee('Best of');

        auth()->logout();

        $this->get(route('albums.show', $public))->assertSee($thumb, false);
        $this->get($thumb)->assertOk();
    });
});

describe('albums a photo is the cover of', function () {
    it('names and links each of them, without those in the trash', function () {
        $helper = uploadOnlyStaff();
        $photo = Photo::factory()->create(['uploader_id' => $helper->id]);
        $foreign = Album::factory()->create(['title' => 'Foreign album', 'cover_photo_id' => $photo->id]);
        $own = Album::factory()->for($helper, 'owner')->create(['title' => 'Own album', 'cover_photo_id' => $photo->id]);
        $trashed = Album::factory()->create(['title' => 'Trashed album', 'cover_photo_id' => $photo->id]);
        $trashed->delete();
        $link = fn (Album $album): string => AlbumResource::getUrl('edit', ['record' => $album]);

        $this->actingAs($helper);
        Livewire::test(EditPhoto::class, ['record' => $photo->getRouteKey()])
            ->assertSeeText('Own album')->assertSeeHtml($link($own))
            ->assertSeeText('Foreign album')->assertDontSeeHtml($link($foreign))
            ->assertDontSeeText('Trashed album');

        Album::query()->update(['cover_photo_id' => null]);
        Livewire::test(EditPhoto::class, ['record' => $photo->getRouteKey()])->assertSeeText('Not used as a cover');
    });

    it('looks them up once, however many there are', function () {
        $admin = actingAsRole(Role::Admin);
        $photo = Photo::factory()->create(['uploader_id' => $admin->id]);
        $queries = function (int $albums) use ($photo): int {
            Album::factory()->count($albums)->create(['cover_photo_id' => $photo->id]);

            return countQueries(fn () => Livewire::test(EditPhoto::class, ['record' => $photo->getRouteKey()])->assertOk());
        };
        // Once before, for what is only worked out the first time.
        $queries(0);
        $one = $queries(1);

        expect($queries(8))->toBe($one);
    });
});

describe('album paths and inherited tags', function () {
    it('runs the same number of queries however many albums there are and however deep they are nested', function (Role $role, Closure $work) {
        $user = actingAsRole($role);
        $chain = ['owner_id' => $user->id, 'tags_apply_to_sub_albums' => true];
        $photoIn = fn (array $albums) => photoInAlbums($albums, ['uploader_id' => $user->id]);
        session(['media-layout' => ListPhotos::LIST]);
        $queries = function (Photo $photo) use ($work): int {
            // Once before, for what is only worked out the first time.
            $work($photo);

            return countQueries(fn () => $work($photo));
        };
        $few = $queries($photoIn(array_slice(albumChain(3, $chain), 1)));

        $deep = collect(range(1, 4))->map(fn () => $photoIn(array_slice(albumChain(8, $chain), 6)))->last();

        expect($queries($deep))->toBe($few);
    })->with([Role::Admin, Role::Uploader])->with([
        'library' => fn () => Livewire::test(ListPhotos::class, ['mediaLayout' => ListPhotos::LIST])->assertOk(),
        'edit page' => fn (Photo $photo) => Livewire::test(EditPhoto::class, ['record' => $photo->getRouteKey()])->assertOk(),
        'saving' => fn (Photo $photo) => Livewire::test(EditPhoto::class, ['record' => $photo->getRouteKey()])->call('save')->assertHasNoFormErrors(),
    ]);

    it('runs the same number of queries on the read-only page however many albums the photo is in and however deep', function () {
        $chain = ['visibility' => Visibility::Public, 'tags_apply_to_sub_albums' => true];
        $this->actingAs(uploadOnlyStaff());
        $queries = function (array $albums): int {
            $photo = photoInAlbums($albums);
            // "Cover of" is not what is counted here.
            $photo->coverOf()->update(['cover_photo_id' => null]);
            $work = fn () => Livewire::test(ViewPhoto::class, ['record' => $photo->getRouteKey()])->assertNoRedirect();
            $work();

            return countQueries($work);
        };
        $few = $queries(array_slice(albumChain(3, $chain), 1));

        expect($queries(array_slice([...albumChain(8, $chain), ...albumChain(8, $chain)], 3)))->toBe($few);
    });

    it('offers albums and names those of a photo with their full paths', function (Role $role) {
        $user = actingAsRole($role);
        $chain = albumChain(7, ['owner_id' => $user->id, 'visibility' => Visibility::Public]);
        $photo = Photo::factory()->inAlbum($chain[6])->create(['uploader_id' => $user->id]);
        $chain[6]->delete();
        $paths = collect($chain)->mapWithKeys(fn (Album $album) => [$album->id => climbedPath($album)]);

        Livewire::test(EditPhoto::class, ['record' => $photo->getRouteKey()])
            ->assertFormFieldExists('album_id', fn (Select $select): bool => $select->getOptions() === $paths->all()
                && $select->getOptionLabel() === $paths->last());

        $this->actingAs(uploadOnlyStaff());
        $chain[6]->fresh()->restore();
        Livewire::test(ViewPhoto::class, ['record' => $photo->getRouteKey()])->assertSee($paths->last());
    })->with([Role::Admin, Role::Uploader]);

    it('shows the tags from its albums on both photo pages, also after an album changed or access ended', function () {
        [$top,, $photo] = albumTree(true);
        $own = Photo::factory()->create(['uploader_id' => actingAsRole(Role::Uploader)->id]);
        $own->collections()->attach(Album::factory()->collection()->visibility(Visibility::Public)->create(['parent_id' => $photo->album_id]));
        $edit = Livewire::test(EditPhoto::class, ['record' => $own->getRouteKey()])->assertSee('From its albums: Family');
        $view = Livewire::test(ViewPhoto::class, ['record' => $photo->getRouteKey()])->assertNoRedirect()->assertSee('Family');

        $edit->call('save')->assertSee('From its albums: Family');
        tagged($top, 'Summer');
        $edit->call('$refresh')->assertSee('From its albums: Family, Summer');
        $view->call('$refresh')->assertSee('Summer');
        $top->update(['visibility' => Visibility::Private]);
        $edit->call('$refresh')->assertDontSee('From its albums');
        $view->call('$refresh')->assertDontSee('Summer');
    });
});

describe('for upload-only staff', function () {
    beforeEach(function () {
        $this->helper = uploadOnlyStaff();
        $this->actingAs($this->helper);
    });

    it('lists only photos from visible albums and own uploads', function () {
        $public = galleryPhoto(Album::factory()->visibility(Visibility::Public)->create(), name: 'Lake.jpg', width: 300, height: 200);
        $own = galleryPhoto(Album::factory()->create(), $this->helper, 'Lake.jpg', 300, 200);
        $hidden = galleryPhoto(Album::factory()->create(), name: 'Lake.jpg', width: 300, height: 200);

        Livewire::test(ListPhotos::class)
            ->assertCanSeeTableRecords([$public, $own])
            ->assertCanNotSeeTableRecords([$hidden]);
        $this->get(PhotoResource::getUrl('view', ['record' => $hidden]))->assertNotFound();
    });

    it('offers only albums and collections they may list on the album chip', function () {
        $own = Album::factory()->for($this->helper, 'owner')->create(['title' => 'Camp']);
        $public = Album::factory()->visibility(Visibility::Public)->create(['title' => 'Open day']);
        $secret = Album::factory()->create(['title' => 'Secret plans']);
        $collection = Album::factory()->collection()->create(['title' => 'Secret collection']);
        $first = galleryPhoto($own, $this->helper, 'One.jpg');
        $second = galleryPhoto($own, $this->helper, 'Two.jpg');
        $collection->addPhotos($second);
        galleryPhoto($public, name: 'Three.jpg');
        galleryPhoto($secret, name: 'Four.jpg');

        $page = Livewire::test(ListPhotos::class)->assertCanSeeTableRecords([$first, $second]);
        $chip = fn (): array => collect(FilterBar::chips($page->instance()->getTable()))->firstWhere('name', 'albums');
        $albums = $chip();

        // Each album counts the photos it owns and, for a collection, the photos it shows.
        expect($albums['options'])->toBe([
            (string) $own->id => ['label' => 'Camp', 'count' => 2],
            (string) $public->id => ['label' => 'Open day', 'count' => 1],
        ])->and($albums['limited'])->toBeFalse();

        // Neither a filter in the URL nor the search gives away an album they may not list.
        $this->get(PhotoResource::getUrl('index', ['filters' => ['albums' => ['values' => [$secret->id]]]]))->assertOk()->assertDontSee('Secret plans');
        $page->filterTable('albums', [$secret->id]);
        expect(json_encode($chip()['options']))->not->toContain('Secret');
        $page->filterTable('albums', [$own->id])->assertCanSeeTableRecords([$first, $second]);
    });

    it('edits a photo and its tags, and changes its albums only within their rights', function () {
        $from = Album::factory()->for($this->helper, 'owner')->create(['title' => 'Camp']);
        $to = Album::factory()->for($this->helper, 'owner')->create(['title' => 'Best of']);
        $foreign = Album::factory()->create(['title' => 'Not mine']);
        $photo = galleryPhoto($from, $this->helper, 'Lake.jpg', 300, 200);

        $page = Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->set('data.album_id', $foreign->id)
            ->call('save')
            ->assertHasErrors(['data.album_id'])
            ->assertDontSee('Not mine');

        expect(json_encode($page->errors()->toArray()))->not->toContain('Not mine')
            ->and($photo->fresh()->album_id)->toBe($from->id);

        Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->set('data.title', 'Sunset at the lake')
            ->set('data.album_id', $to->id)
            ->set('data.tag_names', ['Sunset'])
            ->call('save')
            ->assertHasNoErrors();

        expect($photo->fresh()->title)->toBe('Sunset at the lake')
            ->and($photo->fresh()->album_id)->toBe($to->id)
            ->and($from->fresh()->cover_photo_id)->toBeNull()
            ->and($to->fresh()->cover_photo_id)->toBe($photo->id)
            ->and(Tagging::namesOf($photo))->toBe(['Sunset']);

        $event = ActivityEvent::where('type', ActivityType::Updated)->where('subject_type', Photo::class)->sole();
        expect($event->details())->toContain('Title: Lake → Sunset at the lake');
    });

    it('searches and names only the albums the photo form offers, not other people\'s private ones', function () {
        $parent = Album::factory()->for($this->helper, 'owner')->create(['title' => 'Holidays']);
        $child = Album::factory()->for($this->helper, 'owner')->create(['title' => 'Alps', 'parent_id' => $parent->id]);
        Album::factory()->create(['title' => 'Secret plans']);
        $photo = galleryPhoto($parent, $this->helper);

        $select = albumSelectOf(Livewire::test(EditPhoto::class, ['record' => $photo->id]));

        expect($select->getSearchResults('HOLIDAYS › alps'))->toBe([$child->id => 'Holidays › Alps'])
            ->and($select->getSearchResults('holid'))->toBe([$parent->id => 'Holidays', $child->id => 'Holidays › Alps'])
            ->and($select->getSearchResults('Secret'))->toBe([])
            ->and($select->getSearchResults('plans'))->toBe([])
            ->and(json_encode($select->getSearchResultsForJs('')))->not->toContain('Secret');
    });

    it('names only the albums offered when the browser sends other ids, and keeps the photo\'s own album and collections', function () {
        $trashed = Album::factory()->for($this->helper, 'owner')->create(['title' => 'Old camp']);
        $theirs = Album::factory()->collection()->create(['title' => 'Their collection']);
        $secret = Album::factory()->collection()->create(['title' => 'Secret plans']);
        $photo = galleryPhoto($trashed, $this->helper);
        $theirs->addPhotos($photo);
        $trashed->delete();

        $page = Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->set('data.collections', [$theirs->id, $secret->id]);

        expect(albumSelectOf($page)->getOptionLabel())->toBe('Old camp')
            ->and(albumSelectOf($page, 'collections')->getOptionLabels())->toBe([$theirs->id => 'Their collection'])
            ->and(albumSelectOf($page, 'collections')->getSearchResults('collection'))->toBe([$theirs->id => 'Their collection']);

        $page->set('data.collections', [$theirs->id])->call('save')->assertHasNoErrors();

        expect($photo->fresh()->album_id)->toBe($trashed->id)
            ->and($photo->collections()->pluck('albums.id')->all())->toBe([$theirs->id]);
    });

    it('names an album they may see but not upload to in the error, and not one they may not see', function () {
        $own = Album::factory()->for($this->helper, 'owner')->create();
        $public = Album::factory()->visibility(Visibility::Public)->create(['title' => 'Open day']);
        $secret = Album::factory()->create(['title' => 'Secret plans']);
        $photo = galleryPhoto($own, $this->helper);

        $page = Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->set('data.album_id', $public->id)
            ->call('save')
            ->assertHasErrors(['data.album_id' => 'You cannot add photos to "Open day".']);

        $page->set('data.album_id', $secret->id)->call('save')->assertHasErrors(['data.album_id']);

        expect(json_encode($page->errors()->toArray()))->not->toContain('Secret')
            ->and($photo->fresh()->album_id)->toBe($own->id);
    });

    it('lets them pick only from the licenses they may choose and refuses any other id', function () {
        $default = enableLicensing(settings: [SiteSettings::LICENSES_CHOOSABLE => [packLicense('CC BY 4.0')->id]]);
        $photo = galleryPhoto(Album::factory()->for($this->helper, 'owner')->create(), $this->helper);
        $allowed = [$default->id, packLicense('CC BY 4.0')->id];

        Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->assertFormFieldEnabled('license_id')
            ->assertFormFieldExists('license_id', fn (Select $field): bool => array_keys($field->getOptions()) === $allowed)
            ->fillForm(['license_id' => packLicense('CC0 1.0')->id])
            ->call('save')
            ->assertHasFormErrors(['license_id']);

        expect($photo->fresh()->license_id)->toBe($default->id);

        Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->fillForm(['license_id' => packLicense('CC BY 4.0')->id])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($photo->fresh()->license_id)->toBe(packLicense('CC BY 4.0')->id);
    });

    it('shows the license read-only and offers no bulk action while choosing is off, and refuses a forced value', function () {
        $default = enableLicensing(settings: [SiteSettings::LICENSES_ALLOW_CHOICE => false]);
        $photo = galleryPhoto(Album::factory()->for($this->helper, 'owner')->create(), $this->helper);

        Livewire::test(EditPhoto::class, ['record' => $photo->id])
            ->assertFormFieldVisible('license_id')
            ->assertFormFieldDisabled('license_id')
            ->set('data.license_id', packLicense('CC0 1.0')->id)
            ->call('save')
            ->assertHasFormErrors(['license_id']);

        expect($photo->fresh()->license_id)->toBe($default->id);

        Livewire::test(ListPhotos::class)->assertActionHidden(TestAction::make('setLicense')->table()->bulk());
    });

    it('shows the license on the read-only photo page of a photo they may not edit, only while licensing is on', function () {
        $photo = galleryPhoto(Album::factory()->visibility(Visibility::Public)->create(), name: 'Foreign.jpg');
        $photo->update(['license_id' => packLicense('CC BY 4.0')->id]);

        Livewire::test(ViewPhoto::class, ['record' => $photo->id])->assertDontSee('CC BY 4.0');

        enableLicensing();

        Livewire::test(ViewPhoto::class, ['record' => $photo->id])->assertSee('CC BY 4.0');
    });

    it('sets a license on the selected photos they may edit and leaves the others out', function () {
        enableLicensing();
        $mine = galleryPhoto(Album::factory()->for($this->helper, 'owner')->create(), $this->helper, 'Mine.jpg', 300, 200);
        $foreign = galleryPhoto(Album::factory()->visibility(Visibility::Public)->create(), name: 'Foreign.jpg', width: 200, height: 300);
        $before = $foreign->license_id;

        Livewire::test(ListPhotos::class)
            ->selectTableRecords([$mine->id, $foreign->id])
            ->callAction(TestAction::make('setLicense')->table()->bulk(), ['license_id' => packLicense('CC BY 4.0')->id])
            ->assertNotified('License set for 1 photo');

        expect($mine->fresh()->license_id)->toBe(packLicense('CC BY 4.0')->id)
            ->and($foreign->fresh()->license_id)->toBe($before);
    });

    it('keeps trashed photos on the trash page, counted for the person', function () {
        $mine = Album::factory()->for($this->helper, 'owner')->create();
        $kept = galleryPhoto($mine, $this->helper, 'Kept.jpg', 300, 200);
        $trashed = tap(galleryPhoto($mine, $this->helper, 'Gone.jpg', 300, 200))->delete();
        tap(galleryPhoto(Album::factory()->create(), name: 'Hidden.jpg', width: 300, height: 200))->delete();

        Livewire::test(ListPhotos::class)
            ->assertCanSeeTableRecords([$kept])
            ->assertCanNotSeeTableRecords([$trashed])
            ->assertActionHasUrl('trash', PhotoResource::getUrl('trash'));
        expect(Livewire::test(ListPhotos::class)->instance()->getAction('trash')->getBadge())->toBe('1');

        Livewire::test(ListTrashedPhotos::class)
            ->assertCanSeeTableRecords([$trashed])
            ->assertCanNotSeeTableRecords([$kept]);
    });

    it('does not let them delete photos they may not manage or start a collection from a selection', function () {
        $photo = galleryPhoto(Album::factory()->visibility(Visibility::Public)->create(), name: 'Lake.jpg', width: 300, height: 200);

        Livewire::test(ListPhotos::class)
            ->call('setLayout', ListPhotos::LIST)
            ->assertActionHidden(TestAction::make('delete')->table($photo))
            ->assertActionHidden(TestAction::make('newCollection')->table()->bulk());
        Livewire::test(EditPhoto::class, ['record' => $photo->id])->assertForbidden();
    });
});

describe('for an uploader', function () {
    beforeEach(fn () => $this->uploader = actingAsRole(Role::Uploader, ['name' => 'Ada']));

    it('asks where the photos go and uploads them into that album', function () {
        $camp = Album::factory()->for($this->uploader, 'owner')->create(['title' => 'Camp']);

        $page = Livewire::test(ListPhotos::class)
            ->mountAction('uploadPhotos')
            ->fillForm(['target' => "album:{$camp->id}"])
            ->callMountedAction()
            ->assertSet('mountedActions.0.name', 'uploadInto');
        $target = $page->instance()->getMountedAction()->getModalContent()->getData()['uploadTo'];
        $photoId = uploadPhotoInChunks($target, 'tent.jpg')->assertOk()->json('photo');

        expect($target)->toBe("album:{$camp->id}")
            ->and(Photo::find($photoId)->album_id)->toBe($camp->id);
    });

    it('names the place in the heading of the upload step', function () {
        $camp = Album::factory()->for($this->uploader, 'owner')->create(['title' => 'Camp']);

        $page = Livewire::test(ListPhotos::class)->callAction('uploadPhotos');
        expect($page->instance()->getMountedAction()->getModalHeading())->toBe('Upload to Unsorted uploads');

        $page = Livewire::test(ListPhotos::class)->callAction('uploadPhotos', data: ['target' => "album:{$camp->id}"]);
        expect($page->instance()->getMountedAction()->getModalHeading())->toBe('Upload to Camp');
    });

    it('uploads into "Unsorted uploads" unless an album is chosen', function () {
        $page = Livewire::test(ListPhotos::class)->callAction('uploadPhotos');
        $target = $page->instance()->getMountedAction()->getModalContent()->getData()['uploadTo'];
        $photoId = uploadPhotoInChunks($target, 'tent.jpg')->assertOk()->json('photo');

        expect($target)->toBe('inbox')
            ->and(Photo::find($photoId)->album->is(Album::inbox($this->uploader)))->toBeTrue();
    });

    it('opens "Upload photos" right away from the dashboard link', function () {
        Livewire::withQueryParams(['action' => 'uploadPhotos'])
            ->test(ListPhotos::class)
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'uploadPhotos');
    });

    it('refuses albums they may not upload into', function () {
        $someoneElses = Album::factory()->create();

        Livewire::test(ListPhotos::class)
            ->callAction('uploadPhotos', data: ['target' => "album:{$someoneElses->id}"])
            ->assertHasActionErrors(['target' => 'in']);
    });

    it('creates a private collection of their own from the selected photos and opens it', function () {
        $mine = Album::factory()->for($this->uploader, 'owner')->create();
        [$first, $second] = [galleryPhoto($mine, $this->uploader, 'First.jpg', 300, 200), galleryPhoto($mine, $this->uploader, 'Second.jpg', 300, 200)];

        $page = Livewire::test(ListPhotos::class)
            ->selectTableRecords([$first->id, $second->id])
            ->callAction(TestAction::make('newCollection')->table()->bulk(), data: ['title' => 'Best of'])
            ->assertHasNoFormErrors();

        $album = Album::where('title', 'Best of')->sole();
        $page->assertRedirect(AlbumResource::getUrl('edit', ['record' => $album]));
        expect($album->kind)->toBe(AlbumKind::Collection)
            ->and($album->owner_id)->toBe($this->uploader->id)
            ->and($album->visibility)->toBe(Visibility::Private)
            ->and($first->fresh()->album_id)->toBe($mine->id)
            ->and($album->photos()->pluck('photos.id')->sort()->values()->all())->toBe([$first->id, $second->id])
            ->and(ActivityEvent::where('type', ActivityType::PhotosAdded)->sole()->summary())->toBe('Ada added 2 photos to Best of');
    });

    it('shows the albums and the uploader as plain text where they may not open them', function () {
        $album = Album::factory()->visibility(Visibility::Public)->create(['title' => 'Summer trip']);
        $photo = galleryPhoto($album, $this->uploader, 'Plain.jpg', 300, 200);
        $albumUrl = AlbumResource::getUrl('edit', ['record' => $album]);
        $uploaderUrl = UserResource::getUrl('edit', ['record' => $this->uploader]);

        Livewire::test(ListPhotos::class)
            ->call('setLayout', ListPhotos::LIST)
            ->assertCanSeeTableRecords([$photo])
            ->assertSee('Summer trip')
            ->assertDontSeeHtml($albumUrl)
            ->assertDontSeeHtml($uploaderUrl);

        $this->get(PhotoResource::getUrl('edit', ['record' => $photo]))
            ->assertOk()
            ->assertSee('Summer trip')
            ->assertDontSee($albumUrl, false)
            ->assertDontSee($uploaderUrl, false);
    });

    it('offers the original for download only to people who may download it', function () {
        $photo = galleryPhoto(Album::factory()->for($this->uploader, 'owner')->create(), name: 'Lake.jpg', width: 300, height: 200);
        $download = route('media.show', ['media' => $photo->original(), 'download' => 1]);

        $this->get(PhotoResource::getUrl('edit', ['record' => $photo]))->assertOk()->assertSee($download);

        $this->actingAs(userWithPermissions('viewer-staff', [Permission::AccessAdmin, Permission::ViewAnyAlbum]))
            ->get(PhotoResource::getUrl('view', ['record' => $photo]))
            ->assertOk()
            ->assertDontSee($download);
    });
});

describe('photos other people moved to the trash', function () {
    beforeEach(function () {
        $owner = User::factory()->create();
        $album = Album::factory()->for($owner, 'owner')->create(['visibility' => Visibility::Public]);
        $this->othersPhoto = Photo::factory()->inAlbum($album)->create(['title' => 'Trashed by its owner', 'uploader_id' => $owner->id]);
        $this->othersPhoto->delete();
        $this->viewer = userWithPermissions('viewer', [Permission::AccessAdmin]);
        $this->ownTrashed = tap(Photo::factory()->create(['title' => 'Mine', 'uploader_id' => $this->viewer->id]))->delete();
    });

    it('are not listed or counted in the trash of someone who may not restore them', function () {
        $this->actingAs($this->viewer);

        Livewire::test(ListTrashedPhotos::class)
            ->assertCanSeeTableRecords([$this->ownTrashed])
            ->assertCanNotSeeTableRecords([$this->othersPhoto]);
        expect(TrashActions::count(PhotoResource::class))->toBe(1);
        $this->get(PhotoResource::getUrl('view', ['record' => $this->othersPhoto]))->assertNotFound();
    });

    it('are listed for staff who may edit every album, like PhotoPolicy::delete()', function () {
        actingAsRole(Role::Admin);

        // Every photo has an owner album, so staff who may edit every album can restore any trashed photo.
        Livewire::test(ListTrashedPhotos::class)
            ->assertCanSeeTableRecords([$this->othersPhoto, $this->ownTrashed]);
    });
});

it('lists every photo for staff who may view any album', function () {
    $photos = [galleryPhoto(Album::factory()->create(), name: 'Lake.jpg', width: 300, height: 200), galleryPhoto(Album::factory()->visibility(Visibility::Public)->create(), name: 'Lake.jpg', width: 300, height: 200)];
    actingAsRole(Role::Moderator);

    Livewire::test(ListPhotos::class)->assertCanSeeTableRecords($photos);
});

it('offers uploading only to people who may upload photos', function () {
    $this->actingAs(userWithPermissions('viewer-staff', [Permission::AccessAdmin]));

    Livewire::test(ListPhotos::class)->assertActionHidden('uploadPhotos');
});

it('adds only own uploads to an album reached through a role, from the library and the photo form', function () {
    $user = addCollaborator($target = Album::factory()->create(), CollaboratorRole::Editor, userWithRole(Role::Uploader));
    $own = Album::factory()->for($user, 'owner')->create();
    $mine = Photo::factory()->inAlbum($own)->create(['uploader_id' => $user->id]);
    $notMine = Photo::factory()->inAlbum($own)->create(['uploader_id' => User::factory()]);
    $this->actingAs($user);

    Livewire::test(ListPhotos::class)
        ->selectTableRecords([$mine->id, $notMine->id])
        ->callAction(TestAction::make('addToAlbum')->table()->bulk(), ['album_id' => $target->id]);

    expect($target->photos()->pluck('photos.id')->all())->toBe([$mine->id]);

    $mine->moveToAlbum($own);

    Livewire::test(EditPhoto::class, ['record' => $notMine->getRouteKey()])
        ->fillForm(['album_id' => $target->id])
        ->call('save')
        ->assertHasFormErrors(['album_id']);

    expect($target->photos()->count())->toBe(0);
});

it('finds an album reached through a role in the search of the photo form', function (CollaboratorRole $role) {
    $user = addCollaborator($target = Album::factory()->create(['title' => 'Shared trip']), $role, userWithRole(Role::Uploader));
    $photo = Photo::factory()->inAlbum(Album::factory()->for($user, 'owner')->create())->create(['uploader_id' => $user->id]);
    $this->actingAs($user);

    $select = albumSelectOf(Livewire::test(EditPhoto::class, ['record' => $photo->getRouteKey()]));

    expect($select->getSearchResults('shared'))->toBe([$target->id => 'Shared trip']);
})->with([CollaboratorRole::Contributor, CollaboratorRole::Editor]);

it('sends each person to the photo page that fits them', function (string $viewer, string $opens, bool $trashed, string $lands) {
    $photo = galleryPhoto(Album::factory()->create(['title' => 'Family only']), name: 'Lake.jpg', width: 300, height: 200);
    $this->actingAs($viewer === 'editor'
        ? userWithRole(Role::Admin)
        : userWithPermissions('viewer-staff', [Permission::AccessAdmin, Permission::ViewAnyAlbum]));
    if ($trashed) {
        $photo->delete();
    }

    $response = $this->get(PhotoResource::getUrl($opens, ['record' => $photo]));

    $lands === 'stay'
        ? $response->assertOk()->assertSee('Family only')
        : $response->assertRedirect(PhotoResource::getUrl($lands, ['record' => $photo]));
    expect(PhotoResource::opensForEditing($photo))->toBe($lands === 'edit')
        ->and(PhotoResource::detailUrl($photo))->toBe(PhotoResource::getUrl($lands === 'edit' ? 'edit' : 'view', ['record' => $photo]));
})->with([
    'an editor opening the view URL' => ['editor', 'view', false, 'edit'],
    'an editor opening the edit URL of a trashed photo' => ['editor', 'edit', true, 'view'],
    'a person who may only view the photo' => ['viewer', 'view', false, 'stay'],
]);

it('links each list row to the photo page that fits the person and has only Move to trash as a record action', function (bool $mayEdit) {
    $owner = userWithRole($mayEdit ? Role::Uploader : Role::Admin);
    $photo = galleryPhoto(Album::factory()->for($owner, 'owner')->create(), $owner, 'Lake.jpg', 300, 200);
    $this->actingAs($mayEdit
        ? $owner
        : userWithPermissions('viewer-staff', [Permission::AccessAdmin, Permission::ViewAnyAlbum]));

    $list = Livewire::test(ListPhotos::class)->call('setLayout', ListPhotos::LIST);

    expect($list->instance()->getTable()->getRecordUrl($photo))->toBe(PhotoResource::getUrl($mayEdit ? 'edit' : 'view', ['record' => $photo]));
    $list->assertActionDoesNotExist(TestAction::make('view')->table($photo))
        ->assertActionDoesNotExist(TestAction::make('edit')->table($photo));
    $mayEdit
        ? $list->assertActionExists(TestAction::make('delete')->table($photo))
        : $list->assertActionHidden(TestAction::make('delete')->table($photo));
})->with(['someone who may edit' => true, 'someone who may only view' => false]);

<?php

namespace App\Filament\Resources\Albums\Pages;

use App\Filament\Actions\OpenOnSiteAction;
use App\Filament\Notifications\EmailResults;
use App\Filament\Resources\Albums\AlbumResource;
use App\Filament\Resources\Albums\Pages\Concerns\ManagesCollaborators;
use App\Filament\Resources\Albums\Tables\AlbumsTable;
use App\Filament\Resources\Concerns\ShortBreadcrumbs;
use App\Filament\Trash\TrashActions;
use App\Models\Album;
use App\Support\AlbumCollaboration;
use App\Support\AlbumSettings;
use App\Support\ShareNotices;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Attributes\On;

/**
 * An album's settings and photos. While the album is in the trash the page
 * is read-only: only Restore and Delete permanently are offered.
 * Collaborators use this page too: Editors change the settings, everyone else
 * sees them read-only and works in the Photos section.
 */
class EditAlbum extends EditRecord
{
    use ManagesCollaborators;
    use ShortBreadcrumbs;

    protected static string $resource = AlbumResource::class;

    /** The Settings tab's name in the page address (?relation=settings); Photos is the relation manager's key. */
    private const SETTINGS_TAB = 'settings';

    /** Photos and Settings are tabs of one page, switched through ?relation=. */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): string
    {
        return __('Settings');
    }

    /**
     * Photos first, the form after it. Filament keys the form tab '' (an empty
     * address means "form"), but here an empty address means Photos.
     *
     * @return array<string|int, Tab|null>
     */
    #[Unexposed]
    public function getTabComponents(): array
    {
        return $this->getRelationManagerTabComponents() + [self::SETTINGS_TAB => $this->getContentTabComponent()];
    }

    /** The Photos | Settings tab bar lines up with the title and the toolbar (admin.css, .og-album-tabs). */
    #[Unexposed]
    public function getRelationManagersContentComponent(): Component
    {
        return parent::getRelationManagersContentComponent()->extraAttributes(['class' => 'og-album-tabs']);
    }

    /** Opens on Photos (or Settings for someone without the Photos section) when the address names no tab. */
    #[Unexposed]
    public function renderingHasRelationManagers(): void
    {
        $managers = $this->getCachedRelationManagers();

        if (! array_key_exists($this->activeRelationManager ?? '', $managers) && $this->activeRelationManager !== self::SETTINGS_TAB) {
            $this->activeRelationManager = array_key_first($managers) ?? self::SETTINGS_TAB;
        }
    }

    public function getSubheading(): ?string
    {
        /** @var Album $album */
        $album = $this->getRecord();

        if ($album->trashed()) {
            return __('This album is in the trash and hidden on the site. Restore it to change it.');
        }

        $role = $album->collaboratorRole(auth()->user());

        if ($role === null) {
            return null;
        }

        $yourRole = __('Your role: :role', ['role' => $role->getLabel()]);

        if (AlbumCollaboration::hasDirectRole($album, auth()->user())) {
            return $yourRole;
        }

        $through = AlbumCollaboration::otherAccess($album, auth()->user());

        return $yourRole.' · '.($through['groups'] !== []
            ? __('You have this access through the group :groups.', ['groups' => implode(', ', $through['groups'])])
            : __('You have this access through the parent album :albums.', ['albums' => implode(', ', $through['albums'])]));
    }

    /** Owners and staff, and Editors. Everyone else gets the form read-only. */
    private function editsSettings(): bool
    {
        $album = $this->getRecord();

        return ! $album->trashed() && (auth()->user()->can('update', $album) || auth()->user()->can('editSettings', $album));
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->disabled(fn (): bool => ! $this->editsSettings());
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->hidden(fn (): bool => ! $this->editsSettings());
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->hidden(fn (): bool => ! $this->editsSettings());
    }

    protected function getHeaderActions(): array
    {
        return [
            OpenOnSiteAction::make()
                ->url(fn (Album $record) => route('albums.show', $record))
                ->hidden(fn (Album $record) => $record->trashed()),
            // The rarer actions share one menu, so the header keeps a single button row.
            ActionGroup::make([
                AlbumsTable::addInside(),
                $this->leaveAlbumAction(),
                AlbumsTable::moveToTrash(TrashActions::moveToTrash()),
            ])
                ->label(__('More actions'))
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->color('gray')
                ->button(),
            TrashActions::restore(),
            AlbumsTable::deletePermanently(TrashActions::deletePermanently()),
        ];
    }

    /** @var list<int> Who could see the album through a share before this save (ShareNotices). */
    private array $sharedWithBefore = [];

    protected function beforeSave(): void
    {
        // The form is read-only in the trash; a save sent anyway changes nothing.
        if ($this->getRecord()->trashed()) {
            $this->halt();
        }

        abort_unless($this->editsSettings(), 403);

        $this->sharedWithBefore = ShareNotices::recipientIds($this->getRecord());
    }

    /** Whether this save chose another cover. */
    private bool $coverChanged = false;

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        // A role never reaches owner, parent or anything else outside this list.
        if (! auth()->user()->can('update', $this->getRecord())) {
            $data = Arr::only($data, AlbumSettings::EDITOR_FIELDS);
        }

        // Only photos this person may use can become the cover.
        if (filled($data['cover_photo_id'] ?? null) && ! AlbumSettings::coverAllowed($this->getRecord(), (int) $data['cover_photo_id'], auth()->user())) {
            $data['cover_photo_id'] = $this->getRecord()->cover_photo_id;
        }

        $this->coverChanged = array_key_exists('cover_photo_id', $data)
            && (int) $data['cover_photo_id'] !== (int) $this->getRecord()->cover_photo_id;

        return AlbumSettings::normaliseAccess($data);
    }

    /** A cover from elsewhere in the library joins the album, so its visitors can see it. */
    protected function afterSave(): void
    {
        /** @var Album $album */
        $album = $this->getRecord();

        // With a role only a newly chosen cover joins the album, never one already set by someone else.
        if ((auth()->user()->can('update', $album) || $this->coverChanged) && AlbumSettings::keepCoverInAlbum($album)) {
            $this->dispatch('album-photos-changed');
        }

        if ($this->data['notify_shared'] ?? false) {
            EmailResults::shareNotices(ShareNotices::notifyNew($album, $this->sharedWithBefore, auth()->user()));
        }
    }

    /**
     * The Photos section changed the cover ("Use as cover"): show it in the form. The cover is
     * already stored, so a form without other edits stays "saved" for the unsaved changes warning.
     */
    #[On('album-cover-updated')]
    public function coverUpdated(): void
    {
        $wasSaved = ($this->savedDataHash ?? null) === md5((string) str(json_encode($this->data, JSON_UNESCAPED_UNICODE))->replace('\\', ''));

        $this->refreshFormData(['cover_photo_id']);

        if ($wasSaved) {
            $this->rememberData();
        }
    }
}

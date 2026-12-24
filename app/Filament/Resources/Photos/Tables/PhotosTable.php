<?php

namespace App\Filament\Resources\Photos\Tables;

use App\Enums\AlbumKind;
use App\Enums\Permission;
use App\Filament\Actions\ActionIcons;
use App\Filament\Resources\Albums\AlbumResource;
use App\Filament\Resources\Photos\Pages\Concerns\HasMediaLayout;
use App\Filament\Resources\Photos\PhotoResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Tables\EmptyState;
use App\Filament\Tables\FilterBar;
use App\Filament\Tables\Filters\DateRangeFilter;
use App\Filament\Tables\MediaGrid;
use App\Filament\Trash\ListTrashedRecords;
use App\Filament\Trash\TrashActions;
use App\Models\Album;
use App\Models\Photo;
use App\Support\ActivityLog;
use App\Support\AlbumCollaboration;
use App\Support\AlbumPaths;
use App\Support\Licensing;
use App\Support\SiteSettings;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Media library table, shown as a list (details in columns) or as a grid of
 * thumbnails; the layout is chosen on the page (HasMediaLayout) and
 * remembered per session. On the trash page (ListTrashedPhotos) it offers
 * only Restore and Delete permanently.
 */
class PhotosTable
{
    /** Longest title, album or uploader name shown in the list before it is cut (full text in a tooltip). */
    private const TEXT_LIMIT = 40;

    public static function configure(Table $table): Table
    {
        $livewire = $table->getLivewire();
        $grid = in_array(HasMediaLayout::class, class_uses_recursive($livewire), true) && $livewire->usesGridLayout();
        $trash = $livewire instanceof ListTrashedRecords;

        return FilterBar::configure($table, primary: ['albums', 'taken', 'tags', 'uploader', 'orientation'])
            ->defaultSort('created_at', 'desc')
            // In the grid, clicking a photo selects it; each tile has its own "Open" button.
            ->recordUrl($grid ? null : fn (Photo $record) => auth()->user()->can('view', $record) ? PhotoResource::detailUrl($record) : null)
            ->when(
                $grid,
                fn (Table $table) => MediaGrid::configure($table),
                fn (Table $table) => $table
                    ->columns(self::listColumns($trash))
                    ->paginated([10, 25, 50, 100])
                    ->defaultPaginationPageOption(25),
            )
            ->filters([
                self::albumFilter(multiple: true),
                self::uploaderFilter(),
                self::uploadedFilter(),
                ...PhotoFilters::all(),
            ])
            ->recordActions(match (true) {
                $grid => [],
                $trash => [
                    ViewAction::make()->iconButton(),
                    TrashActions::restore(),
                    TrashActions::deletePermanently(),
                ],
                // The row opens the photo page (editable for editors), so no separate View / Edit buttons.
                default => [
                    TrashActions::moveToTrash()->iconButton(),
                ],
            })
            // All bulk actions in one "Actions" menu, then the selection control (in both layouts).
            // The List / Grid switch sits at the toolbar's end (MediaLayoutSwitch).
            ->toolbarActions([self::bulkActionMenu($trash), ...MediaGrid::selectionActions(acrossPages: true)])
            ->when(! $trash, fn (Table $table) => EmptyState::apply(
                $table,
                __('No photos yet'),
                __('Upload photos here or in an album. Each photo is in one album and can also appear in collections.'),
                Heroicon::OutlinedPhoto,
                [Action::make('upload')
                    ->label(__('Upload photos'))
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->url(fn (): string => PhotoResource::getUrl('index', ['action' => 'uploadPhotos']))
                    ->visible(fn (): bool => auth()->user()->can(Permission::UploadPhotos->value))],
            ));
    }

    /** Albums and collections the photo is in (only those the user can list). Shared with the media picker, which picks one. */
    public static function albumFilter(bool $multiple = false): SelectFilter
    {
        return SelectFilter::make('albums')
            ->label(__('Album'))
            // Options, counts and search come from the owner album relationship (FilterBar adds the collections' counts);
            // the filter itself also finds photos a collection shows.
            ->relationship('album', 'title', fn (Builder $query) => $query->listableFor(auth()->user()))
            ->query(fn (Builder $query, array $data) => $query->when(
                filled($data['values'] ?? $data['value'] ?? null),
                fn (Builder $query) => $query->inAlbums((array) ($data['values'] ?? $data['value'])),
            ))
            ->multiple($multiple)
            ->searchable()
            ->preload();
    }

    /** Who uploaded the photo (searched, never preloaded: there may be many users). Shared with the media picker. */
    public static function uploaderFilter(): SelectFilter
    {
        return SelectFilter::make('uploader')
            ->label(__('Uploaded by'))
            ->relationship('uploader', 'name')
            ->searchable();
    }

    /** "Uploaded" date range. Shared with the media picker. */
    public static function uploadedFilter(): DateRangeFilter
    {
        return DateRangeFilter::make('uploaded')
            ->label(__('Uploaded'))
            ->column('photos.created_at');
    }

    private static function bulkActionMenu(bool $trash): BulkActionGroup
    {
        return BulkActionGroup::make(self::bulkActions($trash))
            ->label(__('Actions'))
            ->icon(Heroicon::OutlinedEllipsisVertical)
            ->button();
    }

    /** @return list<BulkAction> */
    private static function bulkActions(bool $trash): array
    {
        if ($trash) {
            return [
                TrashActions::restoreBulk()->authorizeIndividualRecords('restore'),
                TrashActions::deletePermanentlyBulk()->authorizeIndividualRecords('forceDelete'),
            ];
        }

        return [
            BulkAction::make('addToAlbum')
                ->label(__('Add to album'))
                ->icon(Heroicon::OutlinedPlusCircle)
                ->modalDescription(__('Choose an album or a collection.'))
                ->schema([
                    self::albumSelect(__('Add to'), 'upload')
                        ->live()
                        ->helperText(fn (Get $get): ?string => match (Album::find($get('album_id'))?->isCollection()) {
                            null => null,
                            true => __('Links the photos; they stay where they are.'),
                            false => __('Moves the photos here, files included.'),
                        }),
                ])
                ->action(fn (Collection $records, array $data) => self::addToAlbum($records, (int) $data['album_id']))
                ->deselectRecordsAfterCompletion(),
            BulkAction::make('newCollection')
                ->label(__('New collection from selection'))
                ->icon(Heroicon::OutlinedFolderPlus)
                ->visible(fn (): bool => SiteSettings::collectionsEnabled() && AlbumResource::canCreate())
                ->modalHeading(__('New collection from selection'))
                ->schema([
                    TextInput::make('title')
                        ->label(__('Title'))
                        ->required()
                        ->maxLength(255),
                ])
                ->action(fn (Collection $records, array $data, Component $livewire) => self::newCollection($records, $data['title'], $livewire)),
            ActionIcons::remove(BulkAction::make('removeFromAlbum'))
                ->label(__('Remove from album'))
                ->schema([self::albumSelect(__('Remove from'), 'update')])
                ->action(fn (Collection $records, array $data) => self::removeFromAlbum($records, (int) $data['album_id']))
                ->deselectRecordsAfterCompletion(),
            BulkAction::make('setLicense')
                ->label(__('Set license'))
                ->icon(Heroicon::OutlinedScale)
                ->visible(fn (): bool => Licensing::canChoose(auth()->user()))
                ->schema([
                    Select::make('license_id')
                        ->label(__('License'))
                        ->options(fn (): array => Licensing::optionsFor(auth()->user()))
                        ->required(),
                ])
                ->action(fn (Collection $records, array $data) => self::setLicense($records, (int) $data['license_id']))
                ->deselectRecordsAfterCompletion(),
            ...PhotoBulkActions::all(),
            TrashActions::moveToTrashBulk()
                ->modalDescription(__('The photos are removed from every album they are in. You can restore them from the trash.'))
                ->authorizeIndividualRecords('delete'),
        ];
    }

    /** @return list<Column> */
    private static function listColumns(bool $trash): array
    {
        return [
            ImageColumn::make('thumbnail')
                ->label('')
                // The small size is plenty for a 64px cell, even on high-density screens.
                ->state(fn (Photo $record) => $record->mediaUrl('small'))
                ->imageHeight(48)
                ->imageWidth(64)
                ->extraImgAttributes(['class' => 'og-thumb', 'loading' => 'lazy']),
            TextColumn::make('title')
                ->searchable()
                ->sortable()
                ->placeholder(__('Untitled'))
                ->limit(self::TEXT_LIMIT)
                ->tooltip(fn (Photo $record): ?string => self::tooltipIfCut($record->title))
                ->description(fn (Photo $record): ?string => ($name = $record->original()?->file_name) !== null ? Str::limit($name, self::TEXT_LIMIT) : null),
            TextColumn::make('albums')
                ->label(__('Albums'))
                // The album that owns the photo first, then the collections it is in. Ids: each line is worded and linked on its own (formatStateUsing / url).
                ->state(fn (Photo $record) => $record->containingAlbums()->modelKeys() ?: null)
                // Albums in the trash are marked: a photo only in such albums is hidden on the site.
                ->formatStateUsing(fn (Photo $record, mixed $state): string => Str::limit(AlbumResource::labelFor($record->containingAlbums()->find($state)), self::TEXT_LIMIT))
                ->tooltip(fn (Photo $record, mixed $state): ?string => self::tooltipIfCut(AlbumResource::labelFor($record->containingAlbums()->find($state))))
                ->url(fn (Photo $record, mixed $state): ?string => AlbumResource::editUrlFor($record->containingAlbums()->find($state)))
                // One badge per album, like every list cell; one under the other, since paths are long.
                ->badge()
                ->color(fn (Photo $record, mixed $state): string => match (true) {
                    $record->containingAlbums()->find($state)?->trashed() => 'gray',
                    $record->containingAlbums()->find($state)?->isCollection() => 'info',
                    default => 'primary',
                })
                ->listWithLineBreaks()
                ->limitList(3)
                ->expandableLimitedList()
                ->placeholder(__('In no album'))
                ->wrap(),
            TextColumn::make('uploader.name')
                ->label(__('Uploaded by'))
                ->placeholder(__('Unknown'))
                ->limit(self::TEXT_LIMIT)
                ->tooltip(fn (Photo $record): ?string => self::tooltipIfCut($record->uploader?->name))
                ->url(fn (Photo $record): ?string => UserResource::editUrlFor($record->uploader))
                ->sortable(),
            TextColumn::make('created_at')
                ->label(__('Uploaded'))
                ->dateTime()
                ->sortable(),
            TextColumn::make('taken_at')
                ->label(__('Taken'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('dimensions')
                ->label(__('Size'))
                ->state(fn (Photo $record) => $record->width && $record->height ? "{$record->width} × {$record->height}" : null)
                ->description(fn (Photo $record) => $record->original() ? Number::fileSize($record->original()->size, precision: 1) : null)
                ->placeholder('–')
                ->toggleable(),
            TextColumn::make('deleted_at')
                ->label(__('In the trash since'))
                ->dateTime()
                ->sortable()
                ->visible($trash),
        ];
    }

    /** Full text for a tooltip, only when the column shows it cut short. */
    private static function tooltipIfCut(?string $text): ?string
    {
        return $text !== null && mb_strlen($text) > self::TEXT_LIMIT ? $text : null;
    }

    private static function albumSelect(string $label, string $ability): Select
    {
        return Select::make('album_id')
            ->label($label)
            ->options(fn () => self::manageableAlbums($ability))
            ->searchable()
            ->required();
    }

    /**
     * Gives the selected photos the license; photos the user may not edit
     * are left out. Logged once for the batch ("changed 12 photos").
     *
     * @param  Collection<int, Photo>  $photos
     */
    private static function setLicense(Collection $photos, int $licenseId): void
    {
        $user = auth()->user();
        abort_unless(Licensing::allows($user, $licenseId), 403);

        $editable = PhotoBulkActions::editable($photos);
        $editable->each(function (Photo $photo) use ($licenseId): void {
            if ($photo->update(['license_id' => $licenseId]) && $photo->wasChanged('license_id')) {
                ActivityLog::changedInBulk($photo);
            }
        });

        PhotoBulkActions::notify(
            trans_choice('License set for :count photo|License set for :count photos', $editable->count()),
            $photos->count() - $editable->count(),
        );
    }

    private static function addToAlbum(Collection $photos, int $albumId): void
    {
        $album = Album::findOrFail($albumId);
        abort_unless(auth()->user()->can('upload', $album), 403);

        // Adding a photo publishes it there: with only a collaborator role, own uploads only.
        $addable = AlbumCollaboration::addablePhotoIds($album, auth()->user(), $photos->modelKeys());
        $refused = $photos->count() - count($addable);

        // Through the album, like its Photos section: added at the end, logged once for the album.
        $added = $photos->loadMissing(['album', 'collections'])
            ->filter(fn (Photo $photo) => in_array($photo->id, $addable, true))
            ->reject(fn (Photo $photo) => $photo->containingAlbums()->contains($album));
        $album->addPhotos($added->modelKeys());
        ActivityLog::photosAdded($album, $added->count());

        PhotoBulkActions::notify(
            trans_choice(':count photo added to :album|:count photos added to :album', $added->count(), ['album' => $album->title]),
            $refused,
            leftOut: trans_choice(':count photo was left out because someone else uploaded it.|:count photos were left out because someone else uploaded them.', $refused),
        );
    }

    /**
     * Creates a private collection owned by the current user that links the
     * selected photos (in the order shown), and opens it. A collection, not an
     * album: an album would take the photos away from where they are.
     *
     * @param  Collection<int, Photo>  $photos
     */
    private static function newCollection(Collection $photos, string $title, Component $livewire): void
    {
        $user = auth()->user();
        abort_unless($user->can('create', Album::class), 403);

        $ids = Photo::visibleTo($user)->reusableBy($user)->whereKey($photos->modelKeys())->pluck('id')->all();
        $ids = array_values(array_filter($photos->modelKeys(), fn (int $id) => in_array($id, $ids, true)));

        $album = Album::create([
            'title' => $title,
            'kind' => AlbumKind::Collection,
            'owner_id' => $user->id,
            'photo_order' => SiteSettings::defaultPhotoOrder(),
        ]);
        $album->addPhotos($ids);
        ActivityLog::photosAdded($album, count($ids));

        Notification::make()
            ->title(trans_choice(':count photo added to :album|:count photos added to :album', count($ids), ['album' => $album->title]))
            ->success()
            ->send();

        $livewire->redirect(AlbumResource::getUrl('edit', ['record' => $album]));
    }

    /** @param Collection<int, Photo> $photos */
    private static function removeFromAlbum(Collection $photos, int $albumId): void
    {
        $album = Album::findOrFail($albumId);
        abort_unless(auth()->user()->can('update', $album), 403);

        self::notifyRemoved($album, $album->removePhotos($photos));
    }

    /**
     * Result of "Remove from album" (here and in an album's Photos section):
     * how many left the album, and a warning for those kept because it is their only album.
     *
     * @param  array{removed: int, kept: int}  $result  from Album::removePhotos()
     */
    public static function notifyRemoved(Album $album, array $result): void
    {
        PhotoBulkActions::notify(
            trans_choice(':count photo removed from :album|:count photos removed from :album', $result['removed'], ['album' => $album->title]),
            $result['kept'],
            leftOut: trans_choice(':count photo is only in this album and was kept. Move it to the trash to remove it.|:count photos are only in this album and were kept. Move them to the trash to remove them.', $result['kept']),
        );
    }

    /**
     * Albums and collections (or only one kind) the current user may add
     * photos to ("upload") or manage and so remove photos from ("update").
     *
     * @return array<int, string> album paths by id
     */
    public static function manageableAlbums(string $ability = 'upload', ?AlbumKind $kind = null): array
    {
        $user = auth()->user();

        return Album::query()
            ->when($kind, fn (Builder $query) => $query->where('kind', $kind))
            ->when(! SiteSettings::collectionsEnabled(), fn (Builder $query) => $query->where('kind', AlbumKind::Album))
            ->get()
            ->filter(fn (Album $album) => $user->can($ability, $album))
            ->tap(AlbumPaths::share(...))
            ->mapWithKeys(fn (Album $album) => [$album->id => $album->path().($kind === null && $album->isCollection() ? ' ('.__('Collection').')' : '')])
            ->sort()
            ->all();
    }
}

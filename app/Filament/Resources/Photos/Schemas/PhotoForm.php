<?php

namespace App\Filament\Resources\Photos\Schemas;

use App\Enums\AlbumKind;
use App\Filament\Forms\Components\TagPicker;
use App\Filament\Resources\Photos\Tables\PhotosTable;
use App\Models\Album;
use App\Models\Photo;
use App\Support\AlbumCollaboration;
use App\Support\Licensing;
use App\Support\SiteSettings;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class PhotoForm
{
    /**
     * Same layout as the photo page (PhotoInfolist): preview with where it is
     * and the history, then file and camera. Here title, description, albums,
     * tags and the taken date can be changed; the rest is shown as there.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make()
                    ->columnSpan(2)
                    ->extraAttributes(['class' => 'og-fill'])
                    ->schema([
                        PhotoInfolist::previewImage(),
                        TextInput::make('title')
                            ->maxLength(255),
                        Textarea::make('description')
                            ->rows(4),
                    ]),

                Grid::make(1)
                    ->columnSpan(1)
                    ->extraAttributes(['class' => 'og-fill'])
                    ->schema([
                        Section::make(__('Where it is'))
                            ->extraAttributes(['class' => 'og-fill'])
                            ->schema([
                                Select::make('album_id')
                                    ->label(__('Album'))
                                    ->options(fn (?Photo $record) => self::albumOptions($record, AlbumKind::Album))
                                    ->getSearchResultsUsing(fn (Select $component, ?string $search, ?Photo $record): array => self::searchAlbums($record, AlbumKind::Album, (string) $search, $component->getOptionsLimit()))
                                    ->getOptionLabelUsing(fn (mixed $value, ?Photo $record): ?string => self::albumLabels($record, AlbumKind::Album, [$value])[(int) $value] ?? null)
                                    ->searchable()
                                    ->required()
                                    ->rule(fn (?Photo $record) => self::albumChangesAllowed($record, AlbumKind::Album))
                                    ->helperText(__('The album that stores this photo. Changing it moves the photo and its files to the other album.')),
                                Select::make('collections')
                                    ->label(__('Collections'))
                                    ->multiple()
                                    ->relationship('collections', 'title')
                                    ->options(fn (?Photo $record) => self::albumOptions($record, AlbumKind::Collection))
                                    // relationship() searches and names every collection; nobody may see
                                    // the titles of other people's albums here.
                                    ->getSearchResultsUsing(fn (Select $component, ?string $search, ?Photo $record): array => self::searchAlbums($record, AlbumKind::Collection, (string) $search, $component->getOptionsLimit()))
                                    ->getOptionLabelsUsing(fn (array $values, ?Photo $record): array => self::albumLabels($record, AlbumKind::Collection, $values))
                                    ->searchable()
                                    ->rule(fn (?Photo $record) => self::albumChangesAllowed($record, AlbumKind::Collection))
                                    ->visible(fn (): bool => SiteSettings::collectionsEnabled())
                                    ->helperText(__('The photo also appears in every collection listed here and can be seen by anyone who can see one of them.')),
                                PhotoInfolist::coverOfEntry(),
                                TagPicker::make('tag_names'),
                                self::licenseField(),
                            ]),

                        Section::make(__('History'))
                            ->extraAttributes(['class' => 'og-fill'])
                            ->schema([
                                PhotoInfolist::uploaderEntry(),
                                PhotoInfolist::uploadedEntry(),
                                DateTimePicker::make('taken_at')
                                    ->label(__('Taken'))
                                    ->helperText(__('From the camera when available; correct it here if the camera clock was wrong.')),
                                PhotoInfolist::changedEntry(),
                            ]),
                    ]),

                Grid::make(2)
                    ->columnSpanFull()
                    ->schema([
                        PhotoInfolist::fileSection(),
                        PhotoInfolist::cameraSection(),
                    ]),
            ]);
    }

    /**
     * The photo's license: offered from the licenses the user may pick, shown
     * read-only while they may not choose. Hidden while licensing is off.
     */
    public static function licenseField(): Select
    {
        return Select::make('license_id')
            ->label(__('License'))
            ->options(fn (?Photo $record): array => Licensing::optionsFor(auth()->user(), $record))
            ->placeholder(__('No license given'))
            ->live()
            ->helperText(fn (mixed $state): ?HtmlString => Licensing::describe($state))
            ->disabled(fn (): bool => ! Licensing::canChoose(auth()->user()))
            ->rule(fn (?Photo $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                if (! Licensing::allows(auth()->user(), filled($value) ? (int) $value : null, $record)) {
                    $fail(__('This license cannot be chosen.'));
                }
            })
            ->visible(fn (): bool => Licensing::enabled());
    }

    /**
     * The photo's current albums of this kind: its album, or its collections.
     *
     * @return Collection<int, Album>
     */
    private static function current(?Photo $record, AlbumKind $kind): Collection
    {
        if ($record === null) {
            return new Collection;
        }

        return $kind === AlbumKind::Album ? new Collection(array_filter([$record->album])) : $record->collections;
    }

    /**
     * Albums (or collections) the user may add to, plus the photo's current
     * ones (shown even without rights, so they are not silently dropped).
     *
     * @return array<int, string>
     */
    private static function albumOptions(?Photo $record, AlbumKind $kind): array
    {
        $options = PhotosTable::manageableAlbums('upload', $kind);

        foreach (self::current($record, $kind) as $album) {
            $options[$album->id] ??= $album->path();
        }

        return $options;
    }

    /**
     * The offered albums whose path contains the search.
     *
     * @return array<int, string>
     */
    private static function searchAlbums(?Photo $record, AlbumKind $kind, string $search, int $limit): array
    {
        return collect(self::albumOptions($record, $kind))
            ->filter(fn (string $path): bool => Str::contains($path, trim($search), ignoreCase: true))
            ->take($limit)
            ->all();
    }

    /**
     * Paths of the chosen albums that are also offered. Other ids get no
     * label, so Filament rejects them on save.
     *
     * @param  array<mixed>  $ids
     * @return array<int, string>
     */
    private static function albumLabels(?Photo $record, AlbumKind $kind, array $ids): array
    {
        $ids = array_map('intval', $ids);
        $current = self::current($record, $kind)->only($ids);
        $user = auth()->user();

        return Album::query()
            ->whereKey(array_diff($ids, $current->modelKeys()))
            ->where('kind', $kind)
            ->get()
            ->filter(fn (Album $album): bool => $user->can('upload', $album))
            ->merge($current)
            ->mapWithKeys(fn (Album $album): array => [$album->id => $album->path()])
            ->all();
    }

    /** Added albums must allow uploading; removed albums must be ones the user manages. */
    private static function albumChangesAllowed(?Photo $record, AlbumKind $kind): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record, $kind) {
            $user = auth()->user();
            $selected = array_map('intval', array_filter((array) $value, 'filled'));
            $current = self::current($record, $kind)->modelKeys();

            foreach (Album::withTrashed()->whereKey(array_diff($selected, $current))->get() as $album) {
                // With only a collaborator role, own uploads only: adding a photo publishes it there.
                if ($album->kind !== $kind || ! $user->can('upload', $album) || ($record && ! AlbumCollaboration::mayAddPhoto($album, $record, $user))) {
                    // Someone else's album is not named.
                    $user->can('view', $album)
                        ? $fail(__('You cannot add photos to ":album".', ['album' => $album->title]))
                        : $fail('validation.in')->translate();
                }
            }

            foreach (Album::withTrashed()->whereKey(array_diff($current, $selected))->get() as $album) {
                if (! $user->can('update', $album)) {
                    $fail(__('You cannot remove photos from ":album".', ['album' => $album->title]));
                }
            }
        };
    }
}

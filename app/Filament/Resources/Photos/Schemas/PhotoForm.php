<?php

namespace App\Filament\Resources\Photos\Schemas;

use App\Filament\Forms\Components\TagPicker;
use App\Filament\Resources\Photos\Tables\PhotosTable;
use App\Models\Album;
use App\Models\Photo;
use App\Support\AlbumCollaboration;
use App\Support\Licensing;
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
                                Select::make('albums')
                                    ->label(__('Albums'))
                                    ->multiple()
                                    ->relationship('albums', 'title')
                                    ->options(fn (?Photo $record) => self::albumOptions($record))
                                    // relationship() searches and names every album; nobody may see
                                    // the titles of other people's albums here.
                                    ->getSearchResultsUsing(fn (Select $component, ?string $search, ?Photo $record): array => self::searchAlbums($record, (string) $search, $component->getOptionsLimit()))
                                    ->getOptionLabelsUsing(fn (array $values, ?Photo $record): array => self::albumLabels($record, $values))
                                    ->searchable()
                                    ->required()
                                    ->rule(fn (?Photo $record) => self::albumChangesAllowed($record))
                                    ->helperText(__('The photo appears in every album listed here and can be seen by anyone who can see one of them.')),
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
     * Albums the user may add to, plus the photo's current albums (shown even
     * without rights, so they are not silently dropped).
     *
     * @return array<int, string>
     */
    private static function albumOptions(?Photo $record): array
    {
        $options = PhotosTable::manageableAlbums('upload');

        foreach ($record?->albums ?? [] as $album) {
            $options[$album->id] ??= $album->path();
        }

        return $options;
    }

    /**
     * The offered albums whose path contains the search.
     *
     * @return array<int, string>
     */
    private static function searchAlbums(?Photo $record, string $search, int $limit): array
    {
        return collect(self::albumOptions($record))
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
    private static function albumLabels(?Photo $record, array $ids): array
    {
        $ids = array_map('intval', $ids);
        $current = $record?->albums->only($ids) ?? new Collection;
        $user = auth()->user();

        return Album::query()
            ->whereKey(array_diff($ids, $current->modelKeys()))
            ->get()
            ->filter(fn (Album $album): bool => $user->can('upload', $album))
            ->merge($current)
            ->mapWithKeys(fn (Album $album): array => [$album->id => $album->path()])
            ->all();
    }

    /** Added albums must allow uploading; removed albums must be ones the user manages. */
    private static function albumChangesAllowed(?Photo $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record) {
            $user = auth()->user();
            $selected = array_map('intval', (array) $value);
            $current = $record?->albums->modelKeys() ?? [];

            foreach (Album::withTrashed()->whereKey(array_diff($selected, $current))->get() as $album) {
                // With only a collaborator role, own uploads only: adding a photo publishes it there.
                if (! $user->can('upload', $album) || ($record && ! AlbumCollaboration::mayAddPhoto($album, $record, $user))) {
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

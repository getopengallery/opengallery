<?php

namespace Plugins\FaceTagging\Filament;

use App\Filament\Actions\ActionIcons;
use App\Filament\Navigation\NavigationGroup;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Tables\EmptyState;
use App\Filament\Tables\MediaGrid;
use App\Models\Tag;
use App\Models\User;
use App\Support\PeopleAndGroups;
use App\Support\SiteSettings;
use App\Support\Tagging;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use Plugins\FaceTagging\FaceLibrary;
use Plugins\FaceTagging\FaceTagging;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;
use Plugins\FaceTagging\Scanner;
use UnitEnum;

/**
 * Admin → Faces: the unnamed faces, the people, and one person's faces. While
 * photos wait to be looked at, this page does that in a web worker of the
 * visitor's browser.
 */
class Faces extends Page implements HasTable
{
    use InteractsWithTable;

    /** Starts the value of the person field's "Create" row; an existing person's value is their ID. */
    private const NEW_PERSON = 'new:';

    protected string $view = 'face-tagging::faces';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Gallery;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'faces';

    /** "unnamed" or "people" */
    #[Url]
    public string $tab = 'unnamed';

    /** The person whose faces are shown. */
    #[Url]
    public ?int $person = null;

    public static function canAccess(): bool
    {
        return FaceTagging::allows(auth()->user());
    }

    public static function getNavigationLabel(): string
    {
        return __('face-tagging::faces.faces');
    }

    public function mount(): void
    {
        $this->tab = $this->tab === 'people' ? 'people' : 'unnamed';
        abort_if($this->person !== null && (! FaceTagging::isSetUp() || $this->selectedPerson() === null), 404);
    }

    public function getTitle(): string|Htmlable
    {
        return ($this->person !== null ? $this->selectedPerson()?->label : null) ?? __('face-tagging::faces.faces');
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (! FaceTagging::isSetUp()) {
            return null;
        }

        if ($this->person !== null) {
            $account = $this->selectedPerson()?->linkedUser;

            return $account ? __('face-tagging::faces.linked_to', ['name' => $account->name]) : null;
        }

        return match (true) {
            ! SiteSettings::taggingEnabled() => __('face-tagging::faces.tagging_off'),
            ! SiteSettings::allowsCustomTags() => __('face-tagging::faces.custom_tags_off'),
            default => __('face-tagging::faces.'.($this->tab === 'people' ? 'people_subheading' : 'subheading')),
        };
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return $this->person === null ? [] : [static::getUrl(['tab' => 'people']) => __('face-tagging::faces.people'), (string) $this->getTitle()];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        if (! FaceTagging::isSetUp()) {
            return ['ready' => false];
        }

        $user = $this->user();
        $storeUrl = route('face-tagging.scan.index');

        return [
            'ready' => true,
            'waiting' => Scanner::pending($user)->count(),
            'scanner' => [
                'workerUrl' => FaceTagging::assetUrl('worker.js'),
                'modelBasePath' => dirname(FaceTagging::assetUrl('models/blazeface.json')).'/',
                'queueUrl' => $storeUrl,
                'storeUrl' => $storeUrl.'/PHOTO',
                'token' => csrf_token(),
                'minConfidence' => FaceTagging::minConfidence(),
                'maxFaces' => Scanner::MAX_FACES,
            ],
        ];
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        $person = $this->person !== null && FaceTagging::isSetUp() ? $this->selectedPerson() : null;

        if ($person === null) {
            return [];
        }

        // Labelled buttons, like the other pages of one record; icons only suit table rows.
        return array_map(
            fn (Action $action): Action => $action->record($person)->button()->color($action->getName() === 'delete' ? 'danger' : 'gray'),
            [$this->makeRename(), ...$this->personActions()],
        );
    }

    /** The Unnamed / People switch, put at the end of the table toolbar by the service provider. */
    public function tabSwitch(): ?View
    {
        if ($this->person !== null) {
            return null;
        }

        $user = $this->user();

        return view('face-tagging::tab-switch', [
            'current' => $this->tab,
            'tabs' => [
                'unnamed' => [__('face-tagging::faces.unnamed'), 'heroicon-o-face-smile', FaceTagging::facesFor($user)->whereNull('persona_id')->count()],
                'people' => [__('face-tagging::faces.people'), 'heroicon-o-user-group', FaceTagging::personasFor($user)->count()],
            ],
        ]);
    }

    /** Switches in place, so a running scan is not restarted by a page load. */
    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'people' ? 'people' : 'unnamed';

        // Two different tables: carry no selection, search or sorting over.
        $this->deselectAllTableRecords();
        $this->tableSearch = '';
        $this->tableSort = null;
        $this->table = $this->table($this->makeTable());
        $this->tableRecordsPerPage = $this->getTable()->getDefaultPaginationPageOption();
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    public function table(Table $table): Table
    {
        return $this->tab === 'people' && $this->person === null ? $this->peopleTable($table) : $this->faceTable($table);
    }

    /**
     * Faces look like the media library's grid. Unnamed ones are handled one by
     * one with the buttons on their tile; a person's are selected, then moved,
     * removed or ignored through one "Actions" menu.
     */
    private function faceTable(Table $table): Table
    {
        $named = $this->person !== null;

        return MediaGrid::configure($table)
            ->query(fn (): Builder => FaceTagging::facesFor($this->user())
                ->with(['photo.media', 'persona'])
                ->when($named, fn (Builder $faces) => $faces->where('persona_id', $this->person), fn (Builder $faces) => $faces->whereNull('persona_id')))
            ->defaultSort('id', 'desc')
            ->columns([
                Stack::make([
                    ViewColumn::make('face')->view('face-tagging::face-tile')->viewData(['selectable' => $named]),
                    // The tile shows the title itself; this keeps it searchable.
                    TextColumn::make('photo.title')
                        ->searchable()
                        ->extraAttributes(['class' => 'fi-sr-only']),
                ]),
            ])
            // Faces are cut out square.
            ->recordClasses('og-r-'.MediaGrid::RATIO_STEPS)
            // Without bulk actions Filament offers no selection.
            ->toolbarActions($named ? [
                BulkActionGroup::make($this->faceActions())
                    ->label(__('Actions'))
                    ->icon(Heroicon::OutlinedEllipsisVertical)
                    ->button(),
                ...MediaGrid::selectionActions(acrossPages: true),
            ] : [])
            ->tap(fn (Table $table) => EmptyState::apply(
                $table,
                $named ? __('face-tagging::faces.no_faces') : __('face-tagging::faces.no_unnamed'),
                $named ? null : __('face-tagging::faces.no_unnamed_description'),
                Heroicon::OutlinedFaceSmile,
            ));
    }

    /** @return list<BulkAction> what can be done with the selected faces on a person's page */
    private function faceActions(): array
    {
        return [
            $this->withNameForm(BulkAction::make('nameSelected'))
                ->deselectRecordsAfterCompletion()
                ->action(function (Collection $records, array $data): void {
                    $this->name($records->modelKeys(), $data);
                }),
            ActionIcons::remove(BulkAction::make('remove'))
                ->label(__('face-tagging::faces.remove_from_person'))
                ->requiresConfirmation()
                ->modalDescription(__('face-tagging::faces.remove_description'))
                ->deselectRecordsAfterCompletion()
                ->action(function (Collection $records): void {
                    FaceLibrary::unassign($this->user(), $records->modelKeys());
                    $this->done(__('face-tagging::faces.removed'));
                }),
            $this->asIgnore(BulkAction::make('dismiss'))
                ->deselectRecordsAfterCompletion()
                ->action(function (Collection $records): void {
                    $this->ignore($records->modelKeys());
                }),
        ];
    }

    /** "Name" on an unnamed face's tile. */
    public function nameFaceAction(): Action
    {
        return $this->withNameForm($this->forUnnamedFace(Action::make('nameFace')))
            ->action(function (Face $record, array $data): void {
                $this->name([$record->id], $data);
            });
    }

    /** "Ignore" on an unnamed face's tile. */
    public function ignoreFaceAction(): Action
    {
        return $this->asIgnore($this->forUnnamedFace(Action::make('ignoreFace')))
            ->action(function (Face $record): void {
                $this->ignore([$record->id]);
            });
    }

    /** The unnamed face in the "face" argument. Nothing happens once it is named or ignored, or if it is not in this library. */
    private function forUnnamedFace(Action $action): Action
    {
        return $action
            ->record(fn (array $arguments): ?Face => FaceTagging::facesFor($this->user())->whereNull('persona_id')->find((int) ($arguments['face'] ?? 0)))
            ->visible(fn (?Face $record): bool => $record !== null);
    }

    /** Asks first: the face descriptors are deleted. */
    private function asIgnore(Action $action): Action
    {
        return $action
            ->label(__('face-tagging::faces.not_a_face'))
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(__('face-tagging::faces.not_a_face_description'));
    }

    /** @param  array<int, int>  $faceIds */
    private function ignore(array $faceIds): void
    {
        FaceLibrary::dismiss($this->user(), $faceIds);
        $this->done(__('face-tagging::faces.dismissed'));
    }

    private function peopleTable(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $user = $this->user();
                $visible = fn ($faces) => $faces->where('dismissed', false)->whereIn('photo_id', FaceTagging::photosFor($user)->select('photos.id'));

                return FaceTagging::personasFor($user)
                    ->with(['linkedUser', 'faces' => fn ($faces) => $visible($faces)->with('photo.media')->orderByDesc('confirmed')->latest('id')->limit(1)])
                    ->withCount(['faces' => $visible]);
            })
            ->defaultSort('label')
            ->columns([
                ViewColumn::make('portrait')->label('')->view('face-tagging::portrait')->width('1%'),
                TextColumn::make('name')
                    ->label(__('face-tagging::faces.name'))
                    ->description(fn (Persona $record): ?string => $record->label === $record->name ? null : __('face-tagging::faces.tag', ['tag' => $record->label]))
                    ->searchable(['name', 'label'])
                    ->sortable(),
                TextColumn::make('faces_count')->label(__('face-tagging::faces.faces'))->sortable(),
                TextColumn::make('linkedUser.name')
                    ->label(__('face-tagging::faces.account'))
                    ->placeholder('—')
                    ->url(fn (Persona $record): ?string => UserResource::editUrlFor($record->linkedUser)),
            ])
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordUrl(fn (Persona $record): string => static::getUrl(['person' => $record->id]))
            ->recordActions($this->personActions())
            ->tap(fn (Table $table) => EmptyState::apply(
                $table,
                __('face-tagging::faces.no_people'),
                __('face-tagging::faces.no_people_description'),
                Heroicon::OutlinedUserGroup,
                [Action::make('showUnnamed')
                    ->label(__('face-tagging::faces.name_a_face'))
                    ->icon(Heroicon::OutlinedUserPlus)
                    // In place like the switch, so a running scan carries on.
                    ->alpineClickHandler("\$wire.setTab('unnamed')")],
            ));
    }

    /** The form that names faces. Used for naming, moving and splitting. */
    private function withNameForm(Action $action): Action
    {
        $named = $this->person !== null;

        return $action
            ->label($named ? __('face-tagging::faces.move') : __('face-tagging::faces.name_faces'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalDescription($named ? __('face-tagging::faces.move_description') : __('face-tagging::faces.name_description'))
            ->schema([
                // One field like the tag field: pick a person, or create the one typed.
                Select::make('persona')
                    ->label(__('face-tagging::faces.person'))
                    ->placeholder(__('face-tagging::faces.person_placeholder'))
                    ->helperText(__('face-tagging::faces.person_help'))
                    ->noOptionsMessage(__('face-tagging::faces.no_person_options'))
                    ->options(fn (): array => $this->peopleOptions($this->person))
                    ->searchable()
                    ->searchDebounce(300)
                    ->getSearchResultsUsing(fn (string $search): array => $this->personChoices($search))
                    ->getOptionLabelUsing(fn (int|string $value): ?string => $this->personChoiceLabel($value))
                    ->required()
                    ->rule(self::newPersonRule()),
            ]);
    }

    /**
     * Matching people, then "Create" for what was typed. That row stays when the
     * name is taken: two people can both be called Anna.
     *
     * @return array<int|string, string>
     */
    private function personChoices(string $search): array
    {
        $name = Tag::clean($search);
        // Fewer than the 50 rows the field shows, so "Create" is never cut off.
        $choices = $this->people($this->person)
            ->where(fn (Builder $people) => $people->whereLike('label', "%{$name}%")->orWhereLike('name', "%{$name}%"))
            ->limit(20)
            ->pluck('label', 'id')
            ->all();

        if (Tagging::nameProblem($name) === null) {
            $choices[self::NEW_PERSON.$name] = $this->personChoiceLabel(self::NEW_PERSON.$name);
        }

        return $choices;
    }

    /** Null for a person who is not a choice here, which fails the field's validation. */
    private function personChoiceLabel(int|string $choice): ?string
    {
        $name = self::newName($choice);

        if ($name === null) {
            return $this->people($this->person)->find((int) $choice)?->label;
        }

        return __($this->isNameTaken($name) ? 'face-tagging::faces.create_another_person' : 'face-tagging::faces.create_person', ['name' => $name]);
    }

    /** Whether someone in this library is already called that, or tagged that. */
    private function isNameTaken(string $name): bool
    {
        $key = Tag::normalize($name);

        // LIKE only narrows: its wildcards can match more than the name itself.
        return FaceTagging::personasFor($this->user())
            ->where(fn (Builder $people) => $people->where('label_key', $key)->orWhereLike('name', $name))
            ->get(['name', 'label_key'])
            ->contains(fn (Persona $person): bool => $person->label_key === $key || Tag::normalize($person->name) === $key);
    }

    /** The name in a "Create" choice, or null when the choice is an existing person. */
    private static function newName(int|string $choice): ?string
    {
        return str_starts_with((string) $choice, self::NEW_PERSON) ? substr((string) $choice, strlen(self::NEW_PERSON)) : null;
    }

    /**
     * @param  array<int, int>  $faceIds
     * @param  array{persona: int|string}  $data
     */
    private function name(array $faceIds, array $data): void
    {
        $name = self::newName($data['persona']);

        if ($name === null) {
            FaceLibrary::assign($this->user(), $faceIds, $this->findPerson($data['persona']));
        } else {
            FaceLibrary::createPersona($this->user(), $faceIds, $name);
        }

        $this->done(__('face-tagging::faces.named'));
    }

    /** Not called renameAction(): Filament would try to mount that by name once the person is gone. */
    private function makeRename(): Action
    {
        return Action::make('rename')
            ->label(__('face-tagging::faces.rename'))
            ->icon(ActionIcons::EDIT)
            ->iconButton()
            ->fillForm(fn (Persona $record): array => ['name' => $record->name])
            ->schema([TextInput::make('name')->label(__('face-tagging::faces.name'))->required()->maxLength(50)->rule(self::nameRule())])
            ->action(function (Persona $record, array $data): void {
                FaceLibrary::rename($this->user(), $record, $data['name']);
                $this->done(__('face-tagging::faces.renamed'));
            });
    }

    /** @return list<Action> what can be done with a person, in the list and on their page (renaming only there: a row has no edit icon) */
    private function personActions(): array
    {
        return [
            Action::make('merge')
                ->label(__('face-tagging::faces.merge'))
                ->icon(Heroicon::OutlinedArrowsPointingIn)
                ->iconButton()
                ->modalDescription(__('face-tagging::faces.merge_description'))
                ->schema(fn (Persona $record): array => [
                    Select::make('into')->label(__('face-tagging::faces.merge_into'))->options($this->peopleOptions($record->id))->searchable()->required(),
                ])
                ->action(function (Persona $record, array $data): void {
                    $target = $this->findPerson($data['into']);
                    FaceLibrary::merge($this->user(), $record, $target);
                    $this->done(__('face-tagging::faces.merged'));

                    if ($this->person === $record->id) {
                        $this->redirect(static::getUrl(['person' => $target->id]), navigate: true);
                    }
                }),
            Action::make('link')
                ->label(__('face-tagging::faces.link'))
                ->icon(Heroicon::OutlinedLink)
                ->iconButton()
                ->modalDescription(__('face-tagging::faces.link_description'))
                ->fillForm(fn (Persona $record): array => ['user' => $record->user_id])
                ->schema([
                    Select::make('user')
                        ->label(__('face-tagging::faces.account'))
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => PeopleAndGroups::searchUsers($search))
                        ->getOptionLabelUsing(fn ($value): ?string => User::find($value)?->name),
                ])
                ->action(function (Persona $record, array $data): void {
                    FaceLibrary::link($this->user(), $record, filled($data['user']) ? User::findOrFail($data['user']) : null);
                    $this->done(__('face-tagging::faces.link_saved'));
                }),
            Action::make('applyTags')
                ->label(__('face-tagging::faces.apply_tags'))
                ->icon(Heroicon::OutlinedTag)
                ->iconButton()
                ->visible(fn (): bool => SiteSettings::taggingEnabled())
                ->action(function (Persona $record): void {
                    FaceLibrary::applyTags($this->user(), $record);
                    $this->done(__('face-tagging::faces.tags_applied'));
                }),
            Action::make('delete')
                ->label(__('face-tagging::faces.delete'))
                ->icon(ActionIcons::DELETE)
                ->iconButton()
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('face-tagging::faces.delete_description'))
                ->action(function (Persona $record): void {
                    $open = $this->person === $record->id;
                    FaceLibrary::delete($this->user(), $record);
                    $this->done(__('face-tagging::faces.deleted'));

                    if ($open) {
                        $this->redirect(static::getUrl(['tab' => 'people']), navigate: true);
                    }
                }),
        ];
    }

    /** @return array<int, string> tag names (unique, unlike names) by person id */
    private function peopleOptions(?int $except): array
    {
        return $this->people($except)->pluck('label', 'id')->all();
    }

    /** @return Builder<Persona> */
    private function people(?int $except): Builder
    {
        return FaceTagging::personasFor($this->user())->when($except, fn (Builder $people) => $people->whereKeyNot($except))->orderBy('label');
    }

    private function selectedPerson(): ?Persona
    {
        return FaceTagging::personasFor($this->user())->with('linkedUser')->find($this->person);
    }

    private function findPerson(int|string $id): Persona
    {
        return FaceTagging::personasFor($this->user())->findOrFail($id);
    }

    private static function newPersonRule(): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            $name = self::newName((string) $value);

            if ($name !== null && ($problem = Tagging::nameProblem($name)) !== null) {
                $fail($problem);
            }
        };
    }

    private static function nameRule(): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            if (filled($value) && ($problem = Tagging::nameProblem($value)) !== null) {
                $fail($problem);
            }
        };
    }

    private function done(string $message): void
    {
        Notification::make()->title($message)->success()->send();
    }

    private function user(): User
    {
        return auth()->user();
    }
}

<?php

namespace Plugins\FaceTagging\Filament;

use App\Filament\Actions\ActionIcons;
use App\Filament\Navigation\NavigationGroup;
use App\Filament\Resources\Photos\PhotoResource;
use App\Filament\Tables\EmptyState;
use App\Models\User;
use App\Support\PeopleAndGroups;
use App\Support\SiteSettings;
use App\Support\Tagging;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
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
            default => __('face-tagging::faces.subheading'),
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
            'unnamedCount' => FaceTagging::facesFor($user)->whereNull('persona_id')->count(),
            'peopleCount' => FaceTagging::personasFor($user)->count(),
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

        return $person === null ? [] : array_map(fn (Action $action): Action => $action->record($person), [$this->makeRename(), ...$this->personActions()]);
    }

    public function table(Table $table): Table
    {
        return $this->tab === 'people' && $this->person === null ? $this->peopleTable($table) : $this->faceTable($table);
    }

    private function faceTable(Table $table): Table
    {
        $named = $this->person !== null;

        return $table
            ->query(fn (): Builder => FaceTagging::facesFor($this->user())
                ->with(['photo.media', 'persona'])
                ->when($named, fn (Builder $faces) => $faces->where('persona_id', $this->person), fn (Builder $faces) => $faces->whereNull('persona_id')))
            ->defaultSort('id', 'desc')
            ->columns([
                Stack::make([
                    ViewColumn::make('face')->view('face-tagging::face'),
                    TextColumn::make('photo.title')->placeholder(__('Untitled'))->limit(30)->color('gray')->size('xs'),
                ])->space(1),
            ])
            ->contentGrid(['default' => 2, 'sm' => 3, 'md' => 4, 'xl' => 6])
            ->paginated([24, 48, 96])
            ->defaultPaginationPageOption(24)
            ->recordAction('name')
            ->recordActions([
                $this->withNameForm(Action::make('name'))
                    ->iconButton()
                    ->fillForm([])
                    ->action(function (Face $record, array $data): void {
                        $this->name([$record->id], $data);
                    }),
                Action::make('viewPhoto')
                    ->label(__('face-tagging::faces.view_photo'))
                    ->icon(Heroicon::OutlinedPhoto)
                    ->iconButton()
                    ->visible(fn (Face $record): bool => $this->user()->can('view', $record->photo))
                    ->url(fn (Face $record): string => PhotoResource::detailUrl($record->photo)),
            ])
            ->toolbarActions([
                $this->withNameForm(BulkAction::make('nameSelected'))
                    ->button()
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, array $data): void {
                        $this->name($records->modelKeys(), $data);
                    }),
                ActionIcons::remove(BulkAction::make('remove'))
                    ->label(__('face-tagging::faces.remove_from_person'))
                    ->button()
                    ->visible($named)
                    ->requiresConfirmation()
                    ->modalDescription(__('face-tagging::faces.remove_description'))
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        FaceLibrary::unassign($this->user(), $records->modelKeys());
                        $this->done(__('face-tagging::faces.removed'));
                    }),
                BulkAction::make('dismiss')
                    ->label(__('face-tagging::faces.not_a_face'))
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('gray')
                    ->button()
                    ->requiresConfirmation()
                    ->modalDescription(__('face-tagging::faces.not_a_face_description'))
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        FaceLibrary::dismiss($this->user(), $records->modelKeys());
                        $this->done(__('face-tagging::faces.dismissed'));
                    }),
            ])
            ->tap(fn (Table $table) => EmptyState::apply(
                $table,
                $named ? __('face-tagging::faces.no_faces') : __('face-tagging::faces.no_unnamed'),
                $named ? null : __('face-tagging::faces.no_unnamed_description'),
                Heroicon::OutlinedFaceSmile,
            ));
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
                ViewColumn::make('portrait')->label(__('face-tagging::faces.face'))->view('face-tagging::portrait'),
                TextColumn::make('name')
                    ->label(__('face-tagging::faces.name'))
                    ->description(fn (Persona $record): ?string => $record->label === $record->name ? null : __('face-tagging::faces.tag', ['tag' => $record->label]))
                    ->searchable(['name', 'label'])
                    ->sortable(),
                TextColumn::make('faces_count')->label(__('face-tagging::faces.faces'))->sortable(),
                TextColumn::make('linkedUser.name')->label(__('face-tagging::faces.account'))->placeholder('—'),
            ])
            ->recordUrl(fn (Persona $record): string => static::getUrl(['person' => $record->id]))
            ->recordActions($this->personActions())
            ->tap(fn (Table $table) => EmptyState::apply(
                $table,
                __('face-tagging::faces.no_people'),
                __('face-tagging::faces.no_people_description'),
                Heroicon::OutlinedUserGroup,
            ));
    }

    /** The form that names faces: an existing person, or a new one. Used for naming, moving and splitting. */
    private function withNameForm(Action $action): Action
    {
        $named = $this->person !== null;

        return $action
            ->label($named ? __('face-tagging::faces.move') : __('face-tagging::faces.name_faces'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalDescription($named ? __('face-tagging::faces.move_description') : __('face-tagging::faces.name_description'))
            ->schema([
                Select::make('persona')
                    ->label(__('face-tagging::faces.existing_person'))
                    ->options(fn (): array => $this->peopleOptions($this->person))
                    ->searchable()
                    ->live(),
                TextInput::make('name')
                    ->label(__('face-tagging::faces.new_person'))
                    ->helperText(__('face-tagging::faces.new_person_help'))
                    ->maxLength(50)
                    ->hidden(fn (Get $get): bool => filled($get('persona')))
                    ->requiredWithout('persona')
                    ->rule(self::nameRule()),
            ]);
    }

    /**
     * @param  array<int, int>  $faceIds
     * @param  array{persona?: int|string|null, name?: string|null}  $data
     */
    private function name(array $faceIds, array $data): void
    {
        if (filled($data['persona'] ?? null)) {
            FaceLibrary::assign($this->user(), $faceIds, $this->findPerson($data['persona']));
        } else {
            FaceLibrary::createPersona($this->user(), $faceIds, $data['name']);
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
        return FaceTagging::personasFor($this->user())->when($except, fn (Builder $people) => $people->whereKeyNot($except))->orderBy('label')->pluck('label', 'id')->all();
    }

    private function selectedPerson(): ?Persona
    {
        return FaceTagging::personasFor($this->user())->with('linkedUser')->find($this->person);
    }

    private function findPerson(int|string $id): Persona
    {
        return FaceTagging::personasFor($this->user())->findOrFail($id);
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

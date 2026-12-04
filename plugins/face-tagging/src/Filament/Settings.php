<?php

namespace Plugins\FaceTagging\Filament;

use App\Enums\Role;
use App\Filament\Navigation\NavigationGroup;
use App\Filament\Pages\PluginSettingsPage;
use App\Models\Group;
use App\Models\Role as RoleModel;
use App\Support\ActivityLog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Plugins\FaceTagging\FaceTagging;
use Plugins\FaceTagging\PersonaTags;
use Plugins\FaceTagging\Scanner;
use UnitEnum;

/** Admin → Settings → Face tagging: who may use it, how libraries are kept apart, how strict matching is. */
class Settings extends PluginSettingsPage
{
    protected static string $plugin = FaceTagging::SLUG;

    protected static bool $shouldRegisterNavigation = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 95;

    public static function getNavigationLabel(): string
    {
        return __('face-tagging::plugin.name');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return FaceTagging::isSetUp()
            ? __('face-tagging::settings.subheading')
            : __('face-tagging::settings.needs_database');
    }

    public function mount(): void
    {
        $this->form->fill([
            'roles' => array_values((array) FaceTagging::setting('roles', [])),
            'groups' => array_values((array) FaceTagging::setting('groups', [])),
            'scope' => FaceTagging::scope(),
            'match' => (int) round(FaceTagging::matchThreshold() * 100),
            'confidence' => (int) round(FaceTagging::minConfidence() * 100),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('face-tagging::settings.access'))
                    ->description(__('face-tagging::settings.access_description'))
                    ->schema([
                        CheckboxList::make('roles')
                            ->label(__('face-tagging::settings.roles'))
                            ->options(fn (): array => RoleModel::query()->whereNot('name', Role::SuperAdmin->value)->orderBy('id')->pluck('name', 'name')->all())
                            ->columns(3),
                        Select::make('groups')
                            ->label(__('face-tagging::settings.groups'))
                            ->options(fn (): array => Group::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->multiple()
                            ->helperText(__('face-tagging::settings.groups_help')),
                    ]),

                Section::make(__('face-tagging::settings.library'))
                    ->schema([
                        Radio::make('scope')
                            ->label(__('face-tagging::settings.scope'))
                            ->options([
                                FaceTagging::PER_USER => __('face-tagging::settings.per_user'),
                                FaceTagging::GLOBAL => __('face-tagging::settings.global'),
                            ])
                            ->descriptions([
                                FaceTagging::PER_USER => __('face-tagging::settings.per_user_help'),
                                FaceTagging::GLOBAL => __('face-tagging::settings.global_help'),
                            ])
                            ->required(),
                    ]),

                Section::make(__('face-tagging::settings.matching'))
                    ->schema([
                        Slider::make('match')
                            ->label(__('face-tagging::settings.match'))
                            ->range(minValue: 30, maxValue: 95)
                            ->step(1)
                            ->decimalPlaces(0)
                            ->tooltips()
                            ->helperText(__('face-tagging::settings.match_help', ['default' => FaceTagging::DEFAULT_MATCH])),
                        Slider::make('confidence')
                            ->label(__('face-tagging::settings.confidence'))
                            ->range(minValue: 20, maxValue: 95)
                            ->step(1)
                            ->decimalPlaces(0)
                            ->tooltips()
                            ->helperText(__('face-tagging::settings.confidence_help', ['default' => FaceTagging::DEFAULT_CONFIDENCE])),
                    ]),

                Section::make(__('face-tagging::settings.history'))
                    ->description(__('face-tagging::settings.history_description'))
                    ->visible(fn (): bool => FaceTagging::isSetUp())
                    ->collapsed()
                    ->schema(fn (): array => self::history()),

                Section::make(__('face-tagging::settings.privacy'))
                    ->schema([
                        Text::make(__('face-tagging::settings.privacy_biometric')),
                        Text::make(__('face-tagging::settings.privacy_deletion')),
                        Text::make(__('face-tagging::settings.privacy_names')),
                    ]),
            ]);
    }

    /** @return list<Text> the last changes that moved faces, tags or account links, newest first */
    private static function history(): array
    {
        if (! FaceTagging::isSetUp()) {
            return [];
        }

        $changes = DB::table('face_tagging_audit')
            ->leftJoin('users', 'users.id', '=', 'face_tagging_audit.actor_id')
            ->orderByDesc('face_tagging_audit.id')
            ->limit(20)
            ->get(['face_tagging_audit.action', 'face_tagging_audit.details', 'face_tagging_audit.created_at', 'users.name']);

        if ($changes->isEmpty()) {
            return [Text::make(__('face-tagging::settings.history_empty'))];
        }

        return $changes->map(fn (object $change): Text => Text::make(
            Carbon::parse($change->created_at)->isoFormat('lll').' · '.($change->name ?? __('face-tagging::settings.history_deleted_account'))
            .' · '.__("face-tagging::settings.action_{$change->action}").' · '.$change->details
        ))->all();
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $values = [
            'roles' => array_values($data['roles'] ?? []),
            'groups' => array_map(intval(...), array_values($data['groups'] ?? [])),
            'scope' => $data['scope'],
            'match' => (int) $data['match'],
            'confidence' => (int) $data['confidence'],
        ];

        foreach ($values as $key => $value) {
            self::putSettings($key, $value);
        }

        ActivityLog::settingsChanged([['face-tagging::plugin.name']]);

        Notification::make()->title(__('face-tagging::settings.saved'))->success()->send();
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('setUp')
                ->label(__('face-tagging::settings.set_up'))
                ->icon(Heroicon::OutlinedCircleStack)
                ->visible(fn (): bool => ! FaceTagging::isSetUp())
                ->action(function (): void {
                    FaceTagging::setUp();

                    Notification::make()->title(__('face-tagging::settings.set_up_done'))->success()->send();
                }),
            Action::make('rescan')
                ->label(__('face-tagging::settings.rescan'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (): bool => FaceTagging::isSetUp())
                ->requiresConfirmation()
                ->modalDescription(__('face-tagging::settings.rescan_description'))
                ->action(function (): void {
                    Scanner::rescanAll();

                    Notification::make()->title(__('face-tagging::settings.rescan_done'))->success()->send();
                }),
            Action::make('removeData')
                ->label(__('face-tagging::settings.remove_data'))
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => FaceTagging::isSetUp())
                ->requiresConfirmation()
                ->modalDescription(__('face-tagging::settings.remove_data_description'))
                ->schema([
                    Toggle::make('remove_tags')->label(__('face-tagging::settings.remove_tags')),
                ])
                ->action(function (array $data): void {
                    if ($data['remove_tags'] ?? false) {
                        PersonaTags::remove();
                    }

                    FaceTagging::removeData();
                    ActivityLog::settingsChanged([['face-tagging::plugin.name']]);

                    Notification::make()->title(__('face-tagging::settings.remove_data_done'))->success()->send();
                }),
        ];
    }
}

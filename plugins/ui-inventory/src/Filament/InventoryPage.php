<?php

namespace Plugins\UiInventory\Filament;

use App\Enums\ImagePreview;
use App\Enums\Visibility;
use App\Filament\Forms\Components\ImageUpload;
use App\Filament\Forms\Components\MediaPickerField;
use App\Filament\Forms\Components\PeopleAndGroupsSelect;
use App\Filament\Forms\Components\TagPicker;
use App\Models\Photo;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Plugins\UiInventory\Fixtures;
use Plugins\UiInventory\Inventory;

/**
 * /admin/ui-inventory: Filament's own parts and the gallery's custom fields, in their
 * states, on one page (not in the menu). Opens only where the site inventory opens.
 * Tables, widgets and the media library are judged on their real pages.
 */
class InventoryPage extends Page
{
    protected string $view = 'filament-panels::pages.page';

    protected static ?string $slug = 'ui-inventory';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Inventory::isOpen() && auth()->check();
    }

    public function getTitle(): string
    {
        return 'UI inventory';
    }

    public function mount(): void
    {
        abort_unless(Inventory::isOpen(), 404);

        $this->getSchema('form')->fill([
            'title' => Fixtures::LONG_TITLE,
            'filled' => 'Maximiliane',
            'toggle_on' => true,
            'checkbox_on' => true,
            'radio' => Visibility::Registered->value,
            'segmented' => 'grid',
            'cover_photo_id' => Photo::query()->whereHas('media')->value('id'),
        ]);

        $this->addError('data.email', __('validation.email', ['attribute' => __('E-mail')]));
        $this->addError('data.required', __('validation.required', ['attribute' => __('Title')]));
    }

    public function form(Schema $schema): Schema
    {
        $options = collect(Visibility::cases())->mapWithKeys(fn (Visibility $visibility): array => [$visibility->value => $visibility->getLabel()])->all();

        return $schema->statePath('data')->components([
            Section::make('Buttons')->schema([
                Actions::make([
                    Action::make('primary')->label(__('Save')),
                    Action::make('gray')->label(__('Cancel'))->color('gray'),
                    Action::make('danger')->label(__('Delete account'))->color('danger'),
                    Action::make('outlined')->label(__('Cancel'))->outlined(),
                    Action::make('link')->label(__('Change order'))->link(),
                    Action::make('icon')->label(__('Upload photos'))->icon(Heroicon::OutlinedArrowUpTray),
                    Action::make('iconButton')->label(__('Search'))->icon(Heroicon::OutlinedMagnifyingGlass)->iconButton(),
                    Action::make('disabled')->label(__('Save'))->disabled(),
                    Action::make('badge')->label(__('Albums'))->badge('128'),
                    Action::make('long')->label(Fixtures::LONG_TITLE),
                ]),
            ]),

            Section::make('Text fields')->columns(2)->schema([
                TextInput::make('filled')->label(__('Name')),
                TextInput::make('empty')->label(__('SMTP server'))->placeholder('smtp.example.org'),
                TextInput::make('hint')->label(__('Password'))->password()->revealable()->helperText(__('At least 12 characters.')),
                TextInput::make('email')->label(__('E-mail'))->email()->default('maximiliane@'),
                TextInput::make('required')->label(__('Title'))->required(),
                TextInput::make('disabled')->label(__('Name'))->disabled()->default('Maximiliane'),
                TextInput::make('affixes')->label(__('Port'))->prefix('smtp://')->suffix(':587'),
                TextInput::make('title')->label(Fixtures::LONG_WORD)->columnSpanFull(),
                Textarea::make('text')->label(__('Description'))->rows(3)->columnSpanFull(),
            ]),

            Section::make('Choices')->columns(2)->schema([
                Select::make('select')->label(__('Default language'))->options($options),
                Select::make('searchable')->label(__('Default language'))->options($options)->searchable()->multiple(),
                Toggle::make('toggle_off')->label(__('Tell people when they get access')),
                Toggle::make('toggle_on')->label(__('Tell people when they get access'))->helperText(__('For a gallery you are going to use.')),
                Checkbox::make('checkbox_on')->label(__('Keep me logged in')),
                CheckboxList::make('list')->label(__('Albums'))->options($options),
                Radio::make('radio')->label(__('Visibility'))->options($options),
                ToggleButtons::make('segmented')->label(__('Layout'))->inline()->options(['grid' => __('Grid'), 'list' => __('List')]),
            ]),

            Section::make('Gallery fields')->description('The custom fields in app/Filament/Forms/Components.')->columns(2)->schema([
                TagPicker::make('tags')->dehydrated()->saveRelationshipsUsing(null)->columnSpanFull(),
                PeopleAndGroupsSelect::make('shared_with')->label(__('Shared with'))->columnSpanFull(),
                MediaPickerField::make('cover_photo_id')->label(__('Cover'))->chooseLabel(__('Choose cover')),
                MediaPickerField::make('photo_ids')->label(__('Photos'))->multiple(),
                ImageUpload::make('avatar')->label(__('Picture'))->previewAs(ImagePreview::Square)->disk('local')->directory('ui-inventory'),
            ]),

            Tabs::make('Tabs')->tabs([
                Tab::make(__('Albums'))->badge(12)->schema([Text::make(Fixtures::LONG_TITLE)]),
                Tab::make(__('Photos'))->schema([Text::make(__('No albums have been shared with you yet.'))]),
                Tab::make(Fixtures::LONG_WORD)->schema([Text::make(__('For a gallery you are going to use.'))]),
            ]),

            Section::make(__('Delete account'))->description(__('Deleting your account is permanent. Your albums and their photos are deleted with it. To keep your albums, ask an administrator to give them to someone else first.'))
                ->collapsible()->schema([Text::make(__('Move the selected :items to the trash?', ['items' => Fixtures::LONG_WORD]))]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('form')])->id('form')]);
    }
}

<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Extensions\Manifest;
use App\Extensions\ThemeManager;
use App\Filament\Forms\Components\MediaPickerField;
use App\Filament\Pages\Concerns\HasSaveForm;
use App\Models\Page as ContentPage;
use App\Models\Photo;
use App\Models\Tag;
use App\Support\ActivityLog;
use App\Support\AdminTheme;
use Filament\Actions\Action;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\CodeEditor\Enums\Language;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/**
 * Admin → Themes → ⚙: the settings a theme declares in its theme.json
 * ("settings": sections of fields), rendered as a form.
 *
 * Field types: text, textarea, toggle, select (options), layout (options,
 * shown as buttons), image, pages, tags, palette, colors (tokens), css.
 * Optional keys: label, help, default, visible_if {key: value},
 * block (the field picks that block's variant), css_variable (the value
 * goes into that variable), css_variables (per option, a map of variables
 * that option sets), previews (per option, a sketch in the theme's assets).
 *
 * A choice whose every option has a picture is shown as picture buttons
 * (pictures()): the theme's sketches, a sample of each font, the colours
 * of each palette.
 *
 * Texts from theme.json (labels, help, descriptions, option and palette
 * names) are shown through Manifest::text(): a key like
 * "theme-default::settings.palette" comes from the theme's own language
 * files, plain text is shown as written.
 */
class ThemeSettings extends Page
{
    use HasSaveForm;
    use HasUnsavedDataChangesAlert;

    protected static ?string $slug = 'themes/settings';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $theme = '';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::ManageThemes->value) ?? false;
    }

    public function mount(): void
    {
        $themes = app(ThemeManager::class);
        $this->theme = $themes->all()->has($this->theme) ? $this->theme : (string) $themes->active()?->slug;

        abort_if($themes->settingSections($this->theme) === [], 404);

        // An image uploaded in older versions stays in use until a photo replaces it; the picker shows only photos.
        $this->form->fill(collect($themes->options($this->theme))->map(fn (mixed $value) => ThemeManager::isUploadedFile($value) ? null : $value)->all());
    }

    public function getTitle(): string|Htmlable
    {
        $theme = app(ThemeManager::class)->all()->get($this->theme);

        return __(':name theme', ['name' => $theme?->label() ?? $this->theme]);
    }

    public function getSubheading(): ?string
    {
        return app(ThemeManager::class)->active()?->slug === $this->theme
            ? __('Changes show on the site as soon as you save.')
            : __('This theme is not active. Activate it on the Themes page to see these settings on the site.');
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [Themes::getUrl() => __('Themes'), __('Settings')];
    }

    public function form(Schema $schema): Schema
    {
        $sections = app(ThemeManager::class)->settingSections($this->theme);

        return $schema
            ->statePath('data')
            ->components(array_map(fn (array $section) => Section::make(Manifest::text($section['label'] ?? ''))
                ->description(Manifest::text($section['description'] ?? null))
                ->collapsible()
                ->schema(array_map(fn (array $field) => $this->field($field), array_values(array_filter($section['fields'], fn ($f) => isset($f['key'], $f['type']))))),
                $sections));
    }

    /** @return list<Action> */
    protected function extraFormActions(): array
    {
        return [Action::make('view')->label(__('View site'))->color('gray')->url(route('home'))->openUrlInNewTab()];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $themes = app(ThemeManager::class);
        $previous = $themes->options($this->theme);
        $values = $this->form->getState();

        foreach ($themes->settingFields($this->theme) as $field) {
            // Choices are stored as the option's string key ("0" can arrive as 0); one left empty keeps what was saved.
            if (in_array($field['type'], ['select', 'layout', 'palette'], true) && array_key_exists($field['key'], $values)) {
                $values[$field['key']] = $values[$field['key']] === null ? $previous[$field['key']] ?? $field['default'] ?? null : (string) $values[$field['key']];
            }

            if ($field['type'] !== 'image' || ! array_key_exists($field['key'], $values)) {
                continue;
            }

            $key = $field['key'];
            $old = $previous[$key] ?? null;

            // Only photos this person can see (the picker offers no others).
            if (filled($values[$key]) && ! Photo::query()->visibleTo(auth()->user())->whereKey((int) $values[$key])->exists()) {
                $values[$key] = null;
            }

            // An image uploaded in older versions is kept until a photo replaces it, then its file is removed.
            if (ThemeManager::isUploadedFile($old)) {
                if (blank($values[$key])) {
                    $values[$key] = $old;
                } else {
                    Storage::disk(ThemeManager::UPLOAD_DISK)->delete($old);
                }
            }
        }

        $themes->saveOptions($this->theme, [...$previous, ...$values]);

        // Which options changed (by their labels as written in theme.json, translated when shown), not their values.
        $changed = collect($themes->settingSections($this->theme))
            ->flatMap(fn (array $section) => collect($section['fields'] ?? [])
                ->filter(fn (array $field) => isset($field['key']) && array_key_exists($field['key'], $values) && ($previous[$field['key']] ?? null) != $values[$field['key']])
                ->map(fn (array $field) => array_values(array_filter([$section['label'] ?? null, $field['label'] ?? Str::headline($field['key'])]))))
            ->unique(fn (array $parts) => implode("\0", $parts))
            ->values();

        if ($changed->isNotEmpty()) {
            ActivityLog::settingsChanged([['theme' => $themes->all()->get($this->theme)?->name ?? $this->theme, 'options' => $changed->all()]]);
        }

        Notification::make()->title(__('Theme settings saved'))->success()->send();
    }

    /** @param array<string, mixed> $field */
    private function field(array $field): Component
    {
        $key = $field['key'];
        $label = Manifest::text($field['label'] ?? null) ?? str($key)->headline()->lower()->ucfirst()->value();
        $options = $field['type'] === 'palette'
            ? collect(app(ThemeManager::class)->palettes($this->theme))->map(fn ($p, $k) => Manifest::text($p['label'] ?? $k))->all()
            : array_map(fn (mixed $option) => Manifest::text($option), (array) ($field['options'] ?? []));
        $pictures = $this->pictures($field, $options);

        $component = match ($pictures === null ? $field['type'] : 'pictures') {
            'pictures' => ToggleButtons::make($key)->options($pictures)->inline()->extraAttributes(['class' => 'og-picks']),
            'textarea' => Textarea::make($key)->rows(4),
            'toggle' => Toggle::make($key),
            'select' => Select::make($key)->options($options)->selectablePlaceholder(false),
            'layout', 'palette' => ToggleButtons::make($key)->options($options)->inline(),
            'image' => MediaPickerField::make($key)
                ->chooseLabel(__('Choose image'))
                ->confirmLabel(__('Use this image'))
                ->pickerHeading(__('Choose an image'))
                ->uploadTo('site-images'),
            'pages' => Select::make($key)
                ->multiple()
                ->options(fn () => ContentPage::published()->orderBy('sort_order')->pluck('title', 'id'))
                ->helperText(Manifest::text($field['help'] ?? null) ?? __('Published pages, in the order you pick them. Create pages under Gallery → Pages.')),
            'tags' => Select::make($key)
                ->multiple()
                ->searchable()
                ->options(fn () => Tag::query()->orderBy('name')->pluck('name', 'id'))
                ->helperText(Manifest::text($field['help'] ?? null) ?? __('Tags, in the order you pick them.')),
            'colors' => Grid::make(2)->schema([
                Section::make(__('Light mode'))->compact()->schema($this->colorPickers($key, 'light', (array) ($field['tokens'] ?? []))),
                Section::make(__('Dark mode'))->compact()->schema($this->colorPickers($key, 'dark', (array) ($field['tokens'] ?? []))),
            ]),
            'css' => CodeEditor::make($key)->language(Language::Css),
            default => TextInput::make($key),
        };

        if ($component instanceof ToggleButtons) {
            // A second click on the picked button would unpick it: drop that click.
            $component->extraAttributes(['x-on:click.capture' => "\$event.target.closest('[aria-pressed=true]') && \$event.stopPropagation()"], merge: true);
        }

        if ($component instanceof Grid) {
            $component->columnSpanFull();
        } else {
            // Manifest texts are translated already (Manifest::text()).
            $component->label($label)->translateLabel(false)->default($field['default'] ?? null);

            if (isset($field['help']) && ! in_array($field['type'], ['pages', 'tags'], true)) {
                $component->helperText(Manifest::text($field['help']));
            }

            if ($field['type'] === 'image' && ThemeManager::isUploadedFile(app(ThemeManager::class)->options($this->theme)[$key] ?? null)) {
                $component->helperText(trim(Manifest::text($field['help'] ?? null).' '.__('An image uploaded earlier is still shown. Choose one here to replace it.')));
            }
        }

        if ($conditions = (array) ($field['visible_if'] ?? [])) {
            $component->visible(function (Get $get) use ($conditions) {
                foreach ($conditions as $other => $expected) {
                    if ($get($other) != $expected) {
                        return false;
                    }
                }

                return true;
            });
        }

        // Let the palette and fields that others depend on refresh the form.
        $dependedOn = collect(app(ThemeManager::class)->settingFields($this->theme))->flatMap(fn ($f) => array_keys((array) ($f['visible_if'] ?? [])));
        if ($field['type'] === 'palette' || $dependedOn->contains($key)) {
            $component->live();
        }

        return $component;
    }

    /**
     * Pictures for a choice's options, as button labels (filament.partials.theme-option), or null
     * unless every option has one: the theme's sketch (ThemeManager::optionPreview()), a sample of the
     * face for a font choice, the light and dark colours of a palette. Samples and colours follow the
     * saved options, not ones changed in the form since.
     *
     * @param  array<string, mixed>  $field
     * @param  array<int|string, string>  $options  labels by value
     * @return array<int|string, HtmlString>|null
     */
    private function pictures(array $field, array $options): ?array
    {
        if ($options === [] || ! in_array($field['type'], ['select', 'layout', 'palette'], true)) {
            return null;
        }

        $themes = app(ThemeManager::class);
        $saved = $themes->options($this->theme);
        $variables = collect($field['css_variables'] ?? [])->filter(fn ($set) => is_array($set))->flatMap(fn (array $set) => array_keys($set))->push($field['css_variable'] ?? null);
        $font = $field['type'] === 'select' && $variables->intersect(['--og-font-sans', '--og-font-display'])->isNotEmpty();
        // Palettes are drawn in their own colours: custom colours are left out.
        $noCustomColours = collect($themes->settingFields($this->theme))->where('type', 'colors')->mapWithKeys(fn (array $f) => [$f['key'] => null])->all();
        $pictures = [];

        foreach ($options as $value => $label) {
            $value = (string) $value;

            if ($field['type'] === 'palette') {
                [$light, $dark] = $themes->resolvedVariables($this->theme, [...$saved, ...$noCustomColours, $field['key'] => $value]);
                $accents = array_slice(array_filter((array) ($field['accents'] ?? []), 'is_string'), 0, 4);
                $picture = ['light' => $this->swatchColours($light, [], $accents), 'dark' => $this->swatchColours(array_merge($light, $dark), ['#1B1B1B', '#252525', '#EDEDED', '#323232'], $accents), 'round' => (float) ($light['--og-radius'] ?? 6) > 0];
            } elseif ($font) {
                [$light] = $themes->resolvedVariables($this->theme, [...$saved, $field['key'] => $value]);
                $picture = ['display' => $variables->contains('--og-font-display'), 'fonts' => collect(['--og-font-sans', '--og-font-display', '--og-font-display-weight', '--og-font-display-stretch'])
                    ->mapWithKeys(fn (string $name) => [$name => $themes->normalizeValue((string) ($light[$name] ?? '')) ?? 'initial'])->all()];
            } else {
                $svg = $themes->optionPreview($this->theme, $field, $value);
                $picture = $svg === null ? null : ['svg' => $svg];
            }

            if ($picture === null) {
                return null;
            }

            $pictures[$value] = new HtmlString(view('filament.partials.theme-option', [...$picture, 'label' => $label])->render());
        }

        return $pictures;
    }

    /**
     * One mode's colours for a palette swatch, as hex: core's defaults where the theme sets none.
     * The tiles at the bottom show the field's `accents` (variables such as tape colours), else the line colour.
     *
     * @param  array<string, string>  $vars
     * @param  list<string>  $defaults  canvas, surface, ink and line, if not core's light ones
     * @param  array<int, string>  $accents
     * @return array{canvas: string, surface: string, ink: string, line: string, primary: string, header: string, tiles: list<string>}
     */
    private function swatchColours(array $vars, array $defaults, array $accents): array
    {
        [$canvas, $surface, $ink, $line] = $defaults ?: ['#FFFFFF', '#F3F3F3', '#1A1A1A', '#E3E3E3'];
        $hex = fn (string $token, string $fallback): string => AdminTheme::hex((string) ($vars["--og-{$token}"] ?? '')) ?? $fallback;
        $colours = ['canvas' => $hex('canvas', $canvas), 'surface' => $hex('surface', $surface), 'ink' => $hex('ink', $ink), 'line' => $hex('line', $line)];
        $tiles = array_values(array_filter(array_map(fn (string $name) => AdminTheme::hex((string) ($vars[$name] ?? '')), $accents)));

        return [...$colours, 'primary' => $hex('primary', $colours['ink']), 'header' => $hex('header-canvas', $colours['surface']), 'tiles' => $tiles ?: [$colours['line'], $colours['line']]];
    }

    /**
     * @param  list<string>  $tokens
     * @return list<ColorPicker>
     */
    private function colorPickers(string $key, string $mode, array $tokens): array
    {
        $names = ['canvas' => __('Background'), 'surface' => __('Surface'), 'ink' => __('Text'), 'muted' => __('Secondary text'), 'line' => __('Lines'), 'primary' => __('Primary'), 'on-primary' => __('Text on primary'), 'field' => __('Field borders'), 'mark' => __('Marks'), 'header-canvas' => __('Header background'), 'header-ink' => __('Header text'), 'header-line' => __('Header lines')];

        return array_map(fn (string $token) => ColorPicker::make("{$key}.{$mode}.{$token}")
            ->label($names[$token] ?? $token)
            ->hex(), $tokens);
    }
}

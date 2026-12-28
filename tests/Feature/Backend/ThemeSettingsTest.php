<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Extensions\ThemeManager;
use App\Filament\Pages\ThemeSettings;
use App\Models\Album;
use App\Models\Page as ContentPage;
use App\Models\Tag;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

describe('as an admin', function () {
    beforeEach(function () {
        Storage::fake('local');
        actingAsRole(Role::Admin);
    });

    it('saves theme settings from the admin and keeps an image uploaded in older versions', function () {
        Storage::disk('local')->put('themes/default/old.jpg', 'x');
        themeOptions(['auth_image' => 'themes/default/old.jpg']);

        Livewire::test(ThemeSettings::class)
            ->assertSee('An image uploaded earlier is still shown. Choose one here to replace it.')
            ->set('data.palette', 'exp')
            ->set('data.header_layout', 'minimal')
            ->set('data.radius', '')
            ->set('data.font', 'system-ui, sans-serif')
            ->call('save')
            ->assertHasNoErrors();

        expect(app(ThemeManager::class)->option('palette'))->toBe('exp')
            ->and(app(ThemeManager::class)->option('header_layout'))->toBe('minimal')
            ->and(app(ThemeManager::class)->cssVariables())
            ->toContain('--og-radius: 14px;', '--og-font-sans: system-ui, sans-serif;') // corners from the palette, typeface chosen
            ->and(app(ThemeManager::class)->option('auth_image'))->toBe('themes/default/old.jpg');
        Storage::disk('local')->assertExists('themes/default/old.jpg');
    });

    it('warns about unsaved changes and counts the saved data as saved', function () {
        $page = Livewire::test(ThemeSettings::class);
        $opened = $page->get('savedDataHash');

        $page->set('data.palette', 'exp')->assertSet('savedDataHash', $opened);

        $page->call('saveAndRemember')->assertHasNoErrors();

        expect($page->get('savedDataHash'))->not->toBe($opened);
    });

    it('replaces an image uploaded in older versions with a chosen photo and removes the old file', function () {
        Storage::fake('gallery');
        Storage::disk('local')->put('themes/default/old.jpg', 'x');
        themeOptions(['auth_image' => 'themes/default/old.jpg']);
        $photo = galleryPhoto(Album::factory()->create(), name: 'Lake.jpg');

        Livewire::test(ThemeSettings::class)
            ->set('data.auth_image', $photo->id)
            ->call('save')
            ->assertHasNoErrors();

        expect((int) app(ThemeManager::class)->option('auth_image'))->toBe($photo->id);
        Storage::disk('local')->assertMissing('themes/default/old.jpg');
    });

    it('does not save a photo the person cannot see', function () {
        Storage::fake('gallery');
        Storage::disk('local')->put('themes/default/old.jpg', 'x');
        themeOptions(['auth_image' => 'themes/default/old.jpg']);
        $hidden = galleryPhoto(Album::factory()->visibility(Visibility::Private)->create(), name: 'Secret.jpg');
        $this->actingAs(userWithPermissions('theme-manager', [Permission::ManageThemes]));

        Livewire::test(ThemeSettings::class)
            ->set('data.auth_image', $hidden->id)
            ->set('data.landing_image', $hidden->id)
            ->call('save')
            ->assertHasNoErrors();

        expect(app(ThemeManager::class)->option('landing_image'))->toBeNull()
            ->and(app(ThemeManager::class)->option('auth_image'))->toBe('themes/default/old.jpg');
        Storage::disk('local')->assertExists('themes/default/old.jpg');
    });

    it('offers published pages to the theme\'s page picker in the order set on the pages list', function () {
        $late = ContentPage::factory()->create(['title' => 'Apple']);
        $early = ContentPage::factory()->create(['title' => 'Zebra']);
        ContentPage::factory()->draft()->create(['title' => 'Draft']);
        $early->forceFill(['sort_order' => 0])->save();

        Livewire::test(ThemeSettings::class)
            ->assertFormFieldExists('header_pages', fn (Select $field) => $field->getOptions() === [$early->id => 'Zebra', $late->id => 'Apple']);
    });

    it('saves the Default theme\'s tag filter with the chosen tags by id', function () {
        $beach = Tag::create(['name' => 'Beach', 'normalized' => 'beach']);
        $city = Tag::create(['name' => 'City', 'normalized' => 'city']);

        Livewire::test(ThemeSettings::class)
            ->assertFormFieldExists('tag_filter_tags', fn (Select $field) => $field->getOptions() === [$beach->id => 'Beach', $city->id => 'City'])
            ->set('data.tag_filter', 'chosen')
            ->set('data.tag_filter_tags', [$city->id, $beach->id])
            ->call('save')
            ->assertHasNoErrors();

        expect(app(ThemeManager::class)->option('tag_filter'))->toBe('chosen')
            ->and(array_map('intval', app(ThemeManager::class)->option('tag_filter_tags')))->toBe([$city->id, $beach->id]);
    });

    it('offers the field border and mark pickers only to the themes that list those tokens, Default and Scrapbook with both', function () {
        themeOptions(['custom_colors' => true]);
        Livewire::test(ThemeSettings::class)->assertSee('Field borders')->assertSee('Marks');

        app(ThemeManager::class)->saveOptions('salon', ['custom_colors' => true]);
        Livewire::withQueryParams(['theme' => 'salon'])->test(ThemeSettings::class)->assertSee('Field borders')->assertDontSee('Marks');

        app(ThemeManager::class)->saveOptions('scrapbook', ['custom_colors' => true]);
        Livewire::withQueryParams(['theme' => 'scrapbook'])->test(ThemeSettings::class)->assertSee('Field borders')->assertSee('Marks');
    });

    it('labels the header colour pickers of the Default theme', function () {
        themeOptions(['custom_colors' => true]);

        Livewire::test(ThemeSettings::class)->assertSee('Header background')->assertSee('Header text')->assertSee('Header lines');
    });

    it('lists the Default theme\'s home page, typeface, cover shape and photo view settings', function () {
        Livewire::test(ThemeSettings::class)
            ->assertSee('Home page')
            ->assertSee('Show the landing page above the albums')
            ->assertSee('Heading typeface')
            ->assertSee('Cover shape')
            ->assertSee('Photo view');
    });

    it('lists the Salon theme\'s landing page and login settings, and names its album index section apart from them', function () {
        Livewire::withQueryParams(['theme' => 'salon'])->test(ThemeSettings::class)
            ->assertSee('Landing page')
            ->assertSee('(when registration is open)')
            ->assertSee('Login and registration')
            ->assertSee('Heading typeface')
            ->assertSee('Photo view');
    });

    it('saves the Scrapbook settings, including CSS values bound to its own tokens', function () {
        useScrapbookTheme();
        $grid = 'linear-gradient(rgb(var(--og-ink) / 0.08) 1px, transparent 1px), linear-gradient(90deg, rgb(var(--og-ink) / 0.08) 1px, transparent 1px)';

        Livewire::test(ThemeSettings::class)
            ->assertSee('Colours and paper')
            ->set('data.palette', 'sea')
            ->set('data.paper', $grid)
            ->set('data.tilt', '0.5')
            ->call('save')
            ->assertHasNoErrors();

        expect(app(ThemeManager::class)->cssVariables())
            ->toContain('--og-pop-1: 157 184 232;', "--og-paper: {$grid};", '--og-tilt: 0.5;');
    });

    it('draws the Default theme\'s layout choices as picture buttons with the theme\'s sketches', function () {
        $sketch = trim(file_get_contents(base_path('themes/default/assets/previews/header-layout-minimal.svg')));

        Livewire::test(ThemeSettings::class)
            ->assertSeeHtml('og-picks')
            ->assertSeeHtml($sketch);
    });

    it('keeps the saved choice when a layout, select or palette arrives empty', function (string $key, string $saved) {
        themeOptions([$key => $saved]);

        Livewire::test(ThemeSettings::class)
            ->set("data.{$key}", null)
            ->call('save')
            ->assertHasNoErrors();

        expect(app(ThemeManager::class)->option($key))->toBe($saved);
    })->with([
        'a layout' => ['header_layout', 'minimal'],
        'a select' => ['radius', '14px'],
        'a palette' => ['palette', 'exp'],
    ]);

    it('draws the accents of a Scrapbook palette as tiles in its swatch', function () {
        Livewire::withQueryParams(['theme' => 'scrapbook'])->test(ThemeSettings::class)
            ->assertSeeHtml('fill="#9DB8E8"') // Sea's first accent
            ->assertSeeHtml('fill="#BFA27A"'); // Kraft's last accent
    });

    describe('with a temporary theme', function () {
        afterEach(fn () => File::deleteDirectory(app(ThemeManager::class)->path()));

        $pickTheme = fn (array $field = [], array $extra = []) => array_merge(['name' => 'Pick', 'settings' => [['label' => 'Look', 'fields' => [array_merge([
            'key' => 'pick',
            'type' => 'select',
            'label' => 'Pick',
            'default' => '',
            'options' => ['' => 'Auto', '0' => 'None', '1' => 'One'],
            'previews' => ['' => 'previews/auto.svg', '0' => 'previews/none.svg', '1' => 'previews/one.svg'],
        ], $field)]]]], $extra);
        $pickFiles = fn () => array_map(fn (string $name) => themeAsset('pick', "previews/{$name}.svg", "<svg><title>{$name} sketch</title></svg>"), ['auto', 'none', 'one']);

        it('falls back to the normal component when a picture is missing or rejected', function (?string $broken) use ($pickTheme, $pickFiles) {
            useThemeManifests(['pick' => $pickTheme()], 'pick');
            $pickFiles();
            $broken === null ? File::delete(app(ThemeManager::class)->path().'/pick/assets/previews/one.svg') : themeAsset('pick', 'previews/one.svg', $broken);

            Livewire::withQueryParams(['theme' => 'pick'])->test(ThemeSettings::class)
                ->assertFormFieldExists('pick', fn ($field) => $field instanceof Select)
                ->assertDontSeeHtml('og-picks')
                ->assertDontSeeHtml('auto sketch');
        })->with([
            'a missing file' => [null],
            'a script' => ['<svg><script>alert(1)</script></svg>'],
            'an event handler' => ['<svg onload="alert(1)"></svg>'],
            'an id' => ['<svg><rect id="one"/></svg>'],
            'not an svg' => ['<div>one</div>'],
        ]);

        it('shows a child theme the pictures of its parent', function () use ($pickTheme, $pickFiles) {
            useThemeManifests(['pick' => $pickTheme(), 'child' => ['name' => 'Child', 'parent' => 'pick']], 'child');
            $pickFiles();

            Livewire::withQueryParams(['theme' => 'child'])->test(ThemeSettings::class)
                ->assertSeeHtml('og-picks')
                ->assertSeeHtml('<svg><title>none sketch</title></svg>');
        });

        it('keeps a picked option with an empty or zero value picked and saves it back, not as null', function (string $value) use ($pickTheme, $pickFiles) {
            $themes = useThemeManifests(['pick' => $pickTheme()], 'pick');
            $pickFiles();
            $themes->saveOptions('pick', ['pick' => $value]);

            Livewire::withQueryParams(['theme' => 'pick'])->test(ThemeSettings::class)
                ->assertSet('data.pick', $value)
                ->call('save')
                ->assertHasNoErrors();

            expect($themes->option('pick'))->toBe($value);
        })->with(['empty' => [''], 'zero' => ['0']]);

        it('draws two tiles in the line colour for a palette without accents', function () {
            useThemeManifests(['swatch' => [
                'name' => 'Swatch',
                'palettes' => ['only' => ['label' => 'Only', 'variables' => ['--og-line' => '#123456']]],
                'settings' => [['label' => 'Look', 'fields' => [['key' => 'palette', 'type' => 'palette', 'label' => 'Palette', 'default' => 'only']]]],
            ]], 'swatch');

            $html = Livewire::withQueryParams(['theme' => 'swatch'])->test(ThemeSettings::class)->html();

            expect(preg_match_all('/y="74"[^>]*fill="#123456"/', $html))->toBe(4); // two tiles, light and dark
        });
    });
});

it('shows a theme\'s own texts from its language files in the reader\'s language', function () {
    $this->actingAs(userWithRole(Role::SuperAdmin, ['locale' => 'de']));

    $this->get(route('filament.admin.pages.themes.settings', ['theme' => 'default']))
        ->assertOk()
        ->assertSee('Farben')
        ->assertSee('Schwarz-Weiß');
});

it('calls Salon\'s album index section "Albenübersicht" in German and leaves "Startseite" to its landing page', function () {
    $this->actingAs(userWithRole(Role::SuperAdmin, ['locale' => 'de']));

    $this->get(route('filament.admin.pages.themes.settings', ['theme' => 'salon']))
        ->assertOk()
        ->assertSee('Albenübersicht')
        ->assertSee('Startseite')
        ->assertSee('Anmeldung und Registrierung');
});

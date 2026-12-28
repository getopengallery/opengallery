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

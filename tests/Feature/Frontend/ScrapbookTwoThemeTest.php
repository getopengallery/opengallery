<?php

use App\Models\Setting;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('gallery'));

it('renders albums and photos with its own blocks, stylesheet and tokens', function () {
    useTheme('scrapbook-2');
    $album = scrapbookAlbumWithPhoto();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('theme.asset', ['theme' => 'scrapbook-2', 'path' => 'scrapbook-2.css']).'?v=', false)
        ->assertSee('--og-pop-1: 240 144 122;', false)
        ->assertSee('--og-tilt: 1;', false)
        ->assertSee('--og-tape: block;', false)
        ->assertSee('--og-aged: 0;', false)
        ->assertSee('class="sb-board sb-wobble"', false)
        ->assertSee('Summer fair');

    $this->get(route('albums.show', $album))
        ->assertOk()
        ->assertSee('Candy floss');

    $this->get('/themes/scrapbook-2/scrapbook-2.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
});

it('ships the stylesheet and self-hosted fonts its tokens and styles point at', function () {
    $css = file_get_contents(base_path('themes/scrapbook-2/assets/scrapbook-2.css'));

    preg_match_all('/url\(["\']?(?:\.\/)?(fonts\/[^"\')]+)["\']?\)/', $css, $fonts);

    expect($fonts[1])->not->toBeEmpty();

    foreach ($fonts[1] as $font) {
        expect(base_path('themes/scrapbook-2/assets/'.$font))->toBeFile();
    }
});

it('writes its tilt, tape, aged and paper settings as CSS variables', function () {
    $themes = useTheme('scrapbook-2', ['tilt' => '0', 'tape' => 'none', 'aged' => '0.5', 'paper' => 'none']);

    expect($themes->cssVariables())->toContain('--og-tilt: 0;', '--og-tape: none;', '--og-aged: 0.5;', '--og-paper: none;');

    $themes->saveOptions('scrapbook-2', ['tilt' => '1.6', 'tape' => '', 'aged' => '0.25']);

    expect($themes->cssVariables())->toContain('--og-tilt: 1.6;', '--og-tape: block;', '--og-aged: 0.25;');
});

it('follows its palette and photo layout settings', function () {
    $themes = useTheme('scrapbook-2', ['palette' => 'sea', 'photo_grid_layout' => 'polaroids']);
    $album = scrapbookAlbumWithPhoto();

    expect($themes->cssVariables())->toContain('--og-pop-1: 157 184 232;')
        ->and($themes->blockView('photo-grid'))->toBe('blocks.photo-grid.polaroids');

    $this->get(route('albums.show', $album))->assertOk()->assertSee('sb-polaroid', false);

    $themes->saveOptions('scrapbook-2', []);

    expect($themes->blockView('photo-grid'))->toBe('blocks.photo-grid');
});

it('shows guests its landing page and login, and its own not-found page', function () {
    Setting::put(SiteSettings::PUBLIC_ALBUMS, false);
    SiteSettings::apply();
    useTheme('scrapbook-2', ['landing_heading' => 'Welcome to the fair']);

    $this->get(route('home'))->assertOk()->assertSee('Welcome to the fair');
    $this->get(route('login'))->assertOk()->assertSee('sb-tape', false);
    $this->get('/this-page-does-not-exist')->assertNotFound();
});

<?php

use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Support\SiteSettings;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('gallery');
    Storage::fake('local');
});

it('renders albums and photos with its own blocks, stylesheet and tokens', function () {
    $themes = useTheme('salon');
    $album = scrapbookAlbumWithPhoto();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('theme.asset', ['theme' => 'salon', 'path' => 'salon.css']).'?v=', false)
        ->assertSee('--og-index-columns: 4;', false)
        ->assertSee('--og-titles: 1;', false)
        ->assertSee('class="sl-index"', false)
        ->assertSee('Summer fair');

    $this->get(route('albums.show', $album))->assertOk()->assertSee('sl-figures', false)->assertDontSee('sl-figures--pairs', false);
    $this->get('/themes/salon/salon.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
    expect(base_path('resources/css/fonts/archivo-latin-wdth-wght.woff2'))->toBeFile()
        ->and(base_path('resources/css/fonts/OFL-Archivo.txt'))->toBeFile()
        ->and($themes->cssVariables())->toContain("--og-font-display: 'Archivo'", '--og-viewer-canvas: var(--og-canvas);');
});

it('shows the first album cover as the hero on the first page, with its caption and introduction', function () {
    useTheme('salon', ['featured_caption' => 'Morning at the pier', 'intro' => 'Quiet pictures from the coast.']);
    $album = Album::factory()->visibility(Visibility::Public)->create(['title' => 'Summer fair']);
    $photo = galleryPhoto($album, width: 800, height: 600);
    $album->update(['cover_photo_id' => $photo->id]);
    $preview = route('media.show', [$photo->getFirstMedia(Photo::COLLECTION), 'preview']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('class="sl-hero"', false)
        ->assertSee('src="'.$preview.'" alt="" class="sl-hero-img"', false)
        ->assertSee('Morning at the pier')
        ->assertSee('Quiet pictures from the coast.');
});

it('prefers the featured photo setting over an album cover', function () {
    Storage::disk('local')->put('themes/salon/hero.jpg', 'jpeg');
    useTheme('salon', ['featured_photo' => 'themes/salon/hero.jpg']);
    scrapbookAlbumWithPhoto();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('src="'.route('theme.upload', ['path' => 'themes/salon/hero.jpg']).'" alt="" class="sl-hero-img"', false);
});

it('has no hero without a photograph, on a search, or past the first page, but keeps the albums', function () {
    useTheme('salon', ['featured_caption' => 'Morning at the pier', 'intro' => 'Quiet pictures from the coast.']);

    // No featured photo and no album cover.
    Album::factory()->visibility(Visibility::Public)->create(['title' => 'Summer fair']);
    $this->get(route('home'))->assertOk()->assertDontSee('sl-hero', false)->assertDontSee('Quiet pictures')->assertSee('Summer fair');

    Storage::disk('local')->put('themes/salon/hero.jpg', 'jpeg');
    useTheme('salon', ['featured_photo' => 'themes/salon/hero.jpg', 'featured_caption' => 'Morning at the pier']);
    $this->get(route('home'))->assertOk()->assertSee('sl-hero', false);

    $this->get(route('home', ['q' => 'Summer']))->assertOk()->assertDontSee('sl-hero', false)->assertSee('Summer fair');

    Album::factory()->count(24)->visibility(Visibility::Public)->create();
    $this->get(route('home', ['page' => 2]))->assertOk()->assertDontSee('sl-hero', false)->assertDontSee('Morning at the pier');
});

it('omits the caption and introduction when they are empty', function () {
    Storage::disk('local')->put('themes/salon/hero.jpg', 'jpeg');
    useTheme('salon', ['featured_photo' => 'themes/salon/hero.jpg']);

    $this->get(route('home'))->assertOk()->assertSee('sl-hero', false)->assertDontSee('sl-hero-caption', false)->assertDontSee('sl-intro', false);
});

it('writes its index columns and title settings as CSS variables', function () {
    $themes = useTheme('salon', ['index_columns' => '3', 'titles' => '0']);

    expect($themes->cssVariables())->toContain('--og-index-columns: 3;', '--og-titles: 0;');

    $this->get(route('home'))->assertOk()->assertSee('--og-index-columns: 3;', false)->assertSee('--og-titles: 0;', false);
});

it('shows photographs in pairs when chosen', function () {
    $themes = useTheme('salon', ['photo_grid_layout' => 'pairs']);
    $album = scrapbookAlbumWithPhoto();

    expect($themes->blockView('photo-grid'))->toBe('blocks.photo-grid.pairs');

    $this->get(route('albums.show', $album))->assertOk()->assertSee('sl-figures sl-figures--pairs', false);
});

it('switches to its linen palette', function () {
    $themes = useTheme('salon', ['palette' => 'linen']);

    expect($themes->cssVariables())->toContain('--og-canvas: 220 216 207;');
});

it('offers the column picker next to the index title unless it is switched off', function (bool $enabled) {
    Storage::disk('local')->put('themes/salon/hero.jpg', 'jpeg');
    useTheme('salon', ['featured_photo' => 'themes/salon/hero.jpg', 'column_picker' => $enabled]);
    scrapbookAlbumWithPhoto();

    $page = $this->get(route('home'))->assertOk();

    if ($enabled) {
        $page->assertSee('<fieldset class="sl-columns"', false);
        expect(substr_count($page->getContent(), 'name="salon-columns"'))->toBe(5);
    } else {
        $page->assertDontSee('sl-columns', false);
    }
})->with([true, false]);

it('writes the line under a tile title as the year, the photo count or nothing', function (string $line, array $shown) {
    useTheme('salon', ['meta_line' => $line]);
    scrapbookAlbumWithPhoto();
    $lines = [
        'year' => '<span class="sl-year">'.now()->format('Y').'</span>',
        'count' => '<span class="sl-year" aria-hidden="true">1</span>',
    ];

    $page = $this->get(route('home'))->assertOk();

    foreach ($lines as $name => $html) {
        $page->{in_array($name, $shown) ? 'assertSee' : 'assertDontSee'}($html, false);
    }

    // Pinned tiles show their count as the line, except on "none".
    $pinned = Blade::render('<x-block name="pinned-tile" href="#" title="Favorites" :count="7" :photo="null" icon="M0 0" />');

    $pinnedCount = '<span class="sl-year" aria-hidden="true">7</span>';

    $line === 'none' ? expect($pinned)->not->toContain($pinnedCount) : expect($pinned)->toContain($pinnedCount);
})->with([
    'year' => ['year', ['year']],
    'count' => ['count', ['count']],
    'none' => ['none', []],
]);

it('lets the photo filter setting replace the unfiltered default in the CSS variables', function () {
    $themes = useTheme('salon');

    expect($themes->cssVariables())->toContain('--og-photo-filter: none;');

    $themes->saveOptions('salon', ['photo_filter' => 'grayscale(1) contrast(1.05)']);

    expect($themes->cssVariables())->toContain('--og-photo-filter: grayscale(1) contrast(1.05);')->not->toContain('--og-photo-filter: none;');
});

it('sets the serif heading typeface, and the black viewer colours only while the photo view is always dark', function () {
    $themes = useTheme('salon', ['heading_font' => 'serif', 'photo_view' => 'dark']);

    $this->get(route('home'))
        ->assertSee("--og-font-display: ui-serif, Georgia, 'Times New Roman', serif;", false)
        ->assertSee('--og-font-display-weight: 400;', false)
        ->assertDontSee('--og-font-display-weight: 650;', false)
        ->assertSee('--og-viewer-canvas: 0 0 0;', false)
        ->assertSee('--og-viewer-mark: var(--og-viewer-ink);', false)
        ->assertDontSee('--og-viewer-canvas: var(--og-canvas);', false);

    $themes->saveOptions('salon', ['heading_font' => '', 'photo_view' => '']);

    $this->get(route('home'))
        ->assertSee("--og-font-display: 'Archivo'", false)
        ->assertSee('--og-font-display-weight: 650;', false)
        ->assertDontSee('ui-serif', false)
        ->assertDontSee('--og-viewer-canvas: 0 0 0;', false)
        ->assertSee('--og-viewer-canvas: var(--og-canvas);', false); // the viewer follows the page colours
});

it('shows photographs as an exhibition when chosen', function () {
    $themes = useTheme('salon', ['photo_grid_layout' => 'exhibition']);
    $album = scrapbookAlbumWithPhoto();

    expect($themes->blockView('photo-grid'))->toBe('blocks.photo-grid.exhibition');

    $this->get(route('albums.show', $album))->assertOk()->assertSee('sl-figures sl-figures--exhibition', false);
});

it('writes a quiet pager with the range, Previous and the size of the next step', function (int $page, array $texts, array $missing) {
    useTheme('salon');
    Album::factory()->count(30)->visibility(Visibility::Public)->create();

    $response = $this->get(route('home', ['page' => $page]))->assertOk()->assertSee('class="sl-pager"', false);

    foreach ($texts as $text) {
        $response->assertSee($text);
    }
    foreach ($missing as $text) {
        $response->assertDontSee($text);
    }
})->with([
    'first page' => [1, ['1 to 24 of 30', 'Show the next 6'], ['Previous']],
    'last page' => [2, ['25 to 30 of 30', 'Previous'], ['Show the next']],
]);

it('keeps the numbering going on the next page', function (string $layout, string $class) {
    useTheme('salon', ['photo_grid_layout' => $layout]);
    $photos = new LengthAwarePaginator([galleryPhoto(Album::factory()->visibility(Visibility::Public)->create())], 61, 60, 2);

    expect(Blade::render('<x-block name="photo-grid" :photos="$photos" />', ['photos' => $photos]))
        ->toContain('counter-reset: sl 60"', $class);

})->with([
    'one column' => ['default', 'sl-figures"'],
    'pairs' => ['pairs', 'sl-figures--pairs'],
    'exhibition' => ['exhibition', 'sl-figures--exhibition'],
]);

it('keeps the numbering of the album index going on the next page', function () {
    useTheme('salon');
    Album::factory()->count(25)->visibility(Visibility::Public)->create();

    $this->get(route('home', ['page' => 2]))->assertOk()->assertSee('class="sl-index" style="counter-reset: sl 24"', false);
});

it('writes the place and the year under a tile title when asked for, leaving out a missing place', function () {
    useTheme('salon', ['meta_line' => 'place']);
    Album::factory()->visibility(Visibility::Public)->create(['place' => 'Dolomites', 'starts_on' => '2024-08-01', 'sort_order' => 1]);
    Album::factory()->visibility(Visibility::Public)->create(['place' => null, 'starts_on' => '2023-05-01', 'sort_order' => 2]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<span class="sl-year">Dolomites, 2024</span>', false)
        ->assertSee('<span class="sl-year">2023</span>', false);
});

it('lists place, year and photographs beside the title of an album, and its owner links in a bar of their own', function () {
    useTheme('salon');
    $album = scrapbookAlbumWithPhoto();
    $album->update(['place' => 'Dolomites', 'starts_on' => '2024-08-01', 'visibility' => Visibility::Unlisted]);

    $this->get(route('albums.shared', $album->share_token))
        ->assertOk()
        ->assertSeeInOrder(['class="sl-facts"', '<dt>Place</dt><dd>Dolomites</dd>', '<dt>Year</dt><dd>2024</dd>', '<dt>Photographs</dt><dd>1</dd>', '<dt>Visible to</dt>'], false)
        ->assertDontSee('sl-owner', false);

    $this->actingAs(userWithRole(Role::Admin))->get(route('albums.shared', $album->share_token))
        ->assertOk()
        ->assertSee('Only you see this bar.')
        ->assertSee('Edit album');
});

it('ends an album with the next series in the home order, and with nothing after the last one', function () {
    useTheme('salon');
    [$first, $second, $third] = collect([1, 2, 3])->map(fn (int $order) => Album::factory()->visibility(Visibility::Public)->create(['sort_order' => $order, 'title' => "Series {$order}"]));

    $this->get(route('albums.show', $first))->assertOk()->assertSee('class="sl-next-title">Series 2', false)->assertSee('Next series')->assertSee(route('albums.show', $second), false);
    $this->get(route('albums.show', $second))->assertOk()->assertSee('class="sl-next-title">Series 3', false);
    $this->get(route('albums.show', $third))->assertOk()->assertDontSee('Next series');
});

it('never follows an album with a collection, but goes from one collection to the next', function () {
    useTheme('salon');
    $album = Album::factory()->visibility(Visibility::Public)->create(['sort_order' => 1]);
    $first = Album::factory()->collection()->visibility(Visibility::Public)->create(['sort_order' => 2, 'title' => 'Shelf 1']);
    Album::factory()->collection()->visibility(Visibility::Public)->create(['sort_order' => 3, 'title' => 'Shelf 2']);

    $this->get(route('albums.show', $album))->assertOk()->assertDontSee('Next series')->assertDontSee('Shelf');
    $this->get(route('albums.show', $first))->assertOk()->assertSee('class="sl-next-title">Shelf 2', false);
});

it('goes on to the next sibling inside an album, without naming one the visitor may not see', function () {
    useTheme('salon');
    $parent = Album::factory()->visibility(Visibility::Public)->create();
    [$first, $hidden, $last] = [
        Album::factory()->visibility(Visibility::Public)->create(['parent_id' => $parent->id, 'title' => 'Day 1']),
        Album::factory()->visibility(Visibility::Private)->create(['parent_id' => $parent->id, 'title' => 'Day 2 secret']),
        Album::factory()->visibility(Visibility::Public)->create(['parent_id' => $parent->id, 'title' => 'Day 3']),
    ];

    $this->get(route('albums.show', $first))->assertOk()->assertSee('class="sl-next-title">Day 3', false)->assertDontSee('Day 2 secret');
    $this->get(route('albums.show', $last))->assertOk()->assertDontSee('Next series');

    $this->actingAs($hidden->owner)->get(route('albums.show', $first))->assertOk()->assertSee('class="sl-next-title">Day 2 secret', false);
});

it('shows more albums in place, keeping the pager for visitors without JavaScript', function () {
    useTheme('salon');
    Album::factory()->count(25)->visibility(Visibility::Public)->create();

    $page = $this->get(route('home'))->assertOk()->assertSee('data-og-more="albums"', false)->assertSee('Show the next 1');

    expect(substr_count($page->getContent(), 'rel="next"'))->toBe(2)
        ->and($page->getContent())->toContain('<div class="mt-14" x-show="false">');
});

it('lays the landing page out beside a photograph or over it, and over nothing without one', function () {
    Storage::disk('local')->put('themes/salon/lake.jpg', 'jpeg');
    $url = route('theme.upload', ['path' => 'themes/salon/lake.jpg']);
    applySiteSettings([SiteSettings::PUBLIC_ALBUMS => false]);

    useTheme('salon', ['landing_layout' => 'split', 'landing_heading' => 'Hello, Smith family', 'landing_image' => 'themes/salon/lake.jpg']);
    $this->get(route('home'))->assertOk()->assertSee('class="sl-landing-split"', false)->assertSee('Hello, Smith family')->assertSee('src="'.$url.'" alt="" class="sl-print"', false);

    useTheme('salon', ['landing_layout' => 'cover', 'landing_heading' => 'Hello, Smith family', 'landing_image' => 'themes/salon/lake.jpg']);
    $this->get(route('home'))->assertOk()->assertSee('sl-landing-hero', false)->assertSee('src="'.$url.'" alt="" class="sl-hero-img"', false)->assertDontSee('sl-landing-split', false);

    useTheme('salon', ['landing_layout' => 'cover', 'landing_heading' => 'Hello, Smith family']);
    $this->get(route('home'))->assertOk()->assertSee('sl-landing-hero', false)->assertSee('Hello, Smith family')->assertDontSee('<img', false)->assertDontSee('sl-hero-img', false);
});

it('offers Create account on the landing page only when the theme setting is on and registration is open', function (bool $show, bool $registration, bool $shown) {
    config(['gallery.registration_enabled' => $registration]);
    applySiteSettings([SiteSettings::PUBLIC_ALBUMS => false]);
    useTheme('salon', ['landing_layout' => 'split', 'landing_show_register' => $show]);

    $html = $this->get(route('home'))->assertOk()->getContent();
    $landing = Str::betweenFirst($html, '<section class="sl-landing-split"', '</section>');

    expect($landing)->toContain('>Log in</a>');
    $shown ? expect($landing)->toContain('Create account') : expect($landing)->not->toContain('Create account');
})->with([
    'default' => [false, true, false],
    'switched on' => [true, true, true],
    'registration closed' => [true, false, false],
]);

it('puts the login form beside a photograph with its caption, or on a panel over it', function () {
    Storage::disk('local')->put('themes/salon/lake.jpg', 'jpeg');
    $url = route('theme.upload', ['path' => 'themes/salon/lake.jpg']);

    useTheme('salon', ['auth_layout' => 'split', 'auth_image' => 'themes/salon/lake.jpg', 'auth_caption' => 'Lake Garda, 2024']);
    $this->get(route('login'))->assertOk()
        ->assertSee('class="sl-auth-split"', false)
        ->assertSee('<figure class="sl-auth-figure">', false)
        ->assertSee('src="'.$url.'" alt="" class="sl-print"', false)
        ->assertSee('<figcaption>Lake Garda, 2024</figcaption>', false)
        ->assertDontSee('sl-auth-cover', false);

    useTheme('salon', ['auth_layout' => 'cover', 'auth_image' => 'themes/salon/lake.jpg', 'auth_caption' => 'Lake Garda, 2024']);
    $this->get(route('login'))->assertOk()
        ->assertSee('class="sl-auth-cover"', false)
        ->assertSee('class="sl-auth-panel"', false)
        ->assertSee('src="'.$url.'" alt="" class="sl-hero-img"', false)
        ->assertSee('<p class="sl-hero-caption">Lake Garda, 2024</p>', false)
        ->assertDontSee('sl-auth-split', false);
});

it('leaves out the photograph and the caption of the login page when there is no photograph', function (string $layout) {
    useTheme('salon', ['auth_layout' => $layout, 'auth_caption' => 'Lake Garda, 2024']);

    $page = $this->get(route('login'))->assertOk()->assertSee('sl-auth-'.$layout, false)->assertDontSee('sl-auth-figure', false)->assertDontSee('<img', false);

    $page->assertDontSee('Lake Garda, 2024');
})->with(['split', 'cover']);

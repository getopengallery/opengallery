<?php

use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(fn () => Storage::fake('gallery'));

it('renders albums and photos with its own blocks, stylesheet and tokens', function () {
    useTheme('scrapbook');
    $album = scrapbookAlbumWithPhoto();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('theme.asset', ['theme' => 'scrapbook', 'path' => 'scrapbook.css']).'?v=', false)
        ->assertSee('--og-pop-1: 240 144 122;', false)
        ->assertSee('--og-tilt: 1;', false)
        ->assertSee('--og-tape: block;', false)
        ->assertSee('--og-aged: 0;', false)
        ->assertSee('class="sb-board sb-wobble"', false)
        ->assertSee('Summer fair');

    $this->get(route('albums.show', $album))
        ->assertOk()
        ->assertSee('Candy floss');

    $this->get('/themes/scrapbook/scrapbook.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
});

it('ships the stylesheet and self-hosted fonts its tokens and styles point at', function () {
    $css = file_get_contents(base_path('themes/scrapbook/assets/scrapbook.css'));

    preg_match_all('/url\(["\']?(?:\.\/)?(fonts\/[^"\')]+)["\']?\)/', $css, $fonts);

    expect($fonts[1])->not->toBeEmpty();

    foreach ($fonts[1] as $font) {
        expect(base_path('themes/scrapbook/assets/'.$font))->toBeFile();
    }
});

it('writes its tilt, tape, aged and paper settings as CSS variables', function () {
    $themes = useTheme('scrapbook', ['tilt' => '0', 'tape' => 'none', 'aged' => '0.5', 'paper' => 'none']);

    expect($themes->cssVariables())->toContain('--og-tilt: 0;', '--og-tape: none;', '--og-aged: 0.5;', '--og-paper: none;');

    $themes->saveOptions('scrapbook', ['tilt' => '1.6', 'tape' => '', 'aged' => '0.25']);

    expect($themes->cssVariables())->toContain('--og-tilt: 1.6;', '--og-tape: block;', '--og-aged: 0.25;');
});

it('follows its palette and photo layout settings', function () {
    $themes = useTheme('scrapbook', ['palette' => 'sea', 'photo_grid_layout' => 'polaroids']);
    $album = scrapbookAlbumWithPhoto();

    expect($themes->cssVariables())->toContain('--og-pop-1: 157 184 232;')
        ->and($themes->blockView('photo-grid'))->toBe('blocks.photo-grid.polaroids');

    $this->get(route('albums.show', $album))->assertOk()->assertSee('sb-polaroid', false);

    $themes->saveOptions('scrapbook', []);

    expect($themes->blockView('photo-grid'))->toBe('blocks.photo-grid');
});

it('shows guests its landing collage, notebook login and own not-found page', function () {
    Setting::put(SiteSettings::PUBLIC_ALBUMS, false);
    SiteSettings::apply();
    useTheme('scrapbook', ['landing_heading' => 'Welcome to the fair']);

    $this->get(route('home'))->assertOk()->assertSee('Welcome to the fair')->assertSee('sb-collage', false);
    $this->get(route('login'))->assertOk()->assertSee('sb-auth-card', false)->assertSee('sb-tape', false)->assertSee('Psst, the good photos are inside.');
    $this->get('/this-page-does-not-exist')->assertNotFound()->assertSee('This page wandered off');
});

it('keeps the chosen spot of an album cover in view in its tile', function () {
    useTheme('scrapbook');
    $album = Album::factory()->visibility(Visibility::Public)->create();
    // A portrait photo in the 4:3 tile can only move up and down.
    $photo = galleryPhoto($album, width: 160, height: 240);
    $album->update(['cover_photo_id' => $photo->id]);

    $this->get(route('home'))->assertOk()->assertDontSee('object-position', false);

    $album->update(['cover_focus' => ['photo' => $photo->id, 'x' => 60, 'y' => 30]]);
    $this->get(route('home'))->assertOk()->assertSee('style="object-position: 60% ', false);
});

it('keeps the Favorites tile among the albums on My albums', function () {
    useTheme('scrapbook');
    $user = User::factory()->create();
    $album = scrapbookAlbumWithPhoto();
    $user->favoritePhotos()->attach($album->photos()->first());

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('favorites.index').'" class="sb-polaroid"', false)
        ->assertSee('1 photo');
});

it('opens the home page with the newest album as a spread, labelled by its age', function (string $label, int $daysOld) {
    useTheme('scrapbook');
    $newest = Album::factory()->visibility(Visibility::Public)->create(['title' => 'Newest one', 'created_at' => now()->subDays($daysOld)]);
    Album::factory()->visibility(Visibility::Public)->create(['title' => 'Older one', 'created_at' => now()->subDays($daysOld + 5)]);

    $page = $this->get(route('home'))->assertOk()
        ->assertSee('href="'.route('albums.show', $newest).'" class="og-btn-primary sb-spread-open"', false)
        ->assertSee('Open the album')
        ->assertSee('All albums')
        ->getContent();
    $spread = Str::betweenFirst($page, 'id="latest-album"', '</section>');

    expect($spread)->toContain('Newest one')->not->toContain('Older one')
        ->and(Str::before($page, 'id="latest-album"'))->toContain($label)
        ->and($page)->not->toContain($label === 'Newest album' ? 'Added this week' : 'Newest album');
})->with([
    'this week' => ['Added this week', 1],
    'older' => ['Newest album', 10],
]);

it('gives the newest album the spread even when the admin order puts it after the first page', function () {
    useTheme('scrapbook');
    Album::factory()->count(24)->visibility(Visibility::Public)->create(['sort_order' => 1, 'created_at' => now()->subDays(20)]);
    Album::factory()->visibility(Visibility::Public)->create(['title' => 'Last in order', 'sort_order' => 999, 'created_at' => now()->subDay()]);

    $page = $this->get(route('home'))->assertOk()->getContent();

    expect(Str::betweenFirst($page, 'id="latest-album"', '</section>'))->toContain('Last in order');
});

it('leaves the spread out when switched off, on a search and past the first page', function (array $options, array $query) {
    useTheme('scrapbook', $options);
    Album::factory()->count(24)->visibility(Visibility::Public)->create();
    Album::factory()->visibility(Visibility::Public)->create(['title' => 'Summer fair']);

    $this->get(route('home', $query))->assertOk()->assertDontSee('id="latest-album"', false)->assertDontSee('All albums');
})->with([
    'switched off' => [['latest_album' => false], []],
    'search' => [[], ['q' => 'Summer']],
    'page 2' => [[], ['page' => 2]],
]);

it('keeps a password album out of the spread unless the visitor may open it', function () {
    useTheme('scrapbook');
    $album = Album::factory()->visibility(Visibility::Public)->create(['title' => 'Secret album', 'password' => 'secret']);

    $this->get(route('home'))->assertOk()->assertDontSee('id="latest-album"', false)->assertSee('Needs a password', false);

    $this->actingAs($album->owner)->get(route('home'))->assertOk()->assertSee('id="latest-album"', false);
});

it('draws a collection as a folder and an album as a polaroid', function () {
    useTheme('scrapbook');
    Album::factory()->visibility(Visibility::Public)->create();
    Album::factory()->collection()->visibility(Visibility::Public)->create(['title' => 'Travel']);

    $page = $this->get(route('home'))->assertOk()->getContent();

    expect(substr_count($page, 'class="sb-folder"'))->toBe(1)
        ->and(substr_count($page, 'class="sb-polaroid"'))->toBe(1)
        ->and(Str::betweenFirst($page, 'class="sb-folder"', '</a>'))->toContain('Travel');
});

it('swaps the handwritten caption font for the printed one when chosen', function () {
    $themes = useTheme('scrapbook');

    expect($themes->cssVariables())->toContain('--og-caption-font: 500 1.6rem/1.1 var(--og-font-hand);');

    $themes->saveOptions('scrapbook', ['handwriting' => '600 1rem/1.3 var(--og-font-sans)']);

    expect($themes->cssVariables())->toContain('--og-caption-font: 600 1rem/1.3 var(--og-font-sans);')->not->toContain('var(--og-font-hand);');
});

it('numbers its pages in round stickers with Previous and Next links where they apply', function (int $page, bool $hasPrevious, bool $hasNext) {
    useTheme('scrapbook');

    $html = (new LengthAwarePaginator(range(1, 10), 50, 10, $page, ['path' => '/albums']))->links()->toHtml();

    expect($html)->toContain('class="sb-pager"', '<span aria-current="page" class="sb-pager-page">'.$page.'</span>')
        ->and(str_contains($html, 'Previous page'))->toBe($hasPrevious)
        ->and(str_contains($html, 'Next page'))->toBe($hasNext);
})->with([
    'first' => [1, false, true],
    'middle' => [3, true, true],
    'last' => [5, true, false],
]);

it('stamps when and where the photos were taken on the album page', function () {
    useTheme('scrapbook');
    $album = Album::factory()->visibility(Visibility::Public)->create(['place' => 'Dolomites', 'starts_on' => '2025-08-12']);

    $this->get(route('albums.show', $album))->assertOk()->assertSee('<p class="sb-stamp">August 12, 2025 · Dolomites</p>', false);
    $this->get(route('albums.show', Album::factory()->visibility(Visibility::Public)->create()))->assertOk()->assertDontSee('sb-stamp', false);
});

it('names who added the photos of the spread to signed-in visitors only', function () {
    useTheme('scrapbook');
    $album = Album::factory()->visibility(Visibility::Public)->create();
    galleryPhoto($album, User::factory()->create(['name' => 'Zora']));

    $this->get(route('home'))->assertOk()->assertDontSee('added by')->assertDontSee('Zora');
    $this->actingAs(User::factory()->create())->get(route('home'))->assertOk()->assertSee(', added by Zora');
});

it('offers to start the slideshow from the spread only when it is on and the album has several photos', function (int $photos, bool $enabled, bool $offered) {
    useTheme('scrapbook');
    applySiteSettings([SiteSettings::SLIDESHOW_ENABLED => $enabled]);
    $album = Album::factory()->visibility(Visibility::Public)->create();
    Photo::factory()->count($photos)->inAlbum($album)->create();

    $page = $this->get(route('home'))->assertOk()->assertSee('id="latest-album"', false);

    $offered
        ? $page->assertSee(route('albums.show', $album).'#slideshow', false)->assertSee('Start the slideshow')
        : $page->assertDontSee('#slideshow', false);
})->with([
    'several photos' => [2, true, true],
    'one photo' => [1, true, false],
    'slideshow off' => [2, false, false],
]);

it('shows the tag chips once, under the spread heading, and filters by them', function () {
    useTheme('scrapbook');
    $beach = tagged(Album::factory()->visibility(Visibility::Public)->create(['title' => 'Beach trip']), 'Beach');
    Album::factory()->visibility(Visibility::Public)->create(['title' => 'Mountain trip']);

    $page = $this->get(route('home'))->assertOk()->assertSee('name="tag" value="Beach"', false);
    expect(substr_count($page->getContent(), 'aria-label="Filter albums"'))->toBe(1);

    $filtered = $this->get(route('home', ['tag' => 'Beach']))->assertOk()->assertSee('aria-pressed="true"', false)->assertDontSee('id="latest-album"', false);
    expect(foundAlbums($filtered))->toBe([$beach->id]);
});

it('shows more albums in place, keeping the pager for visitors without JavaScript', function () {
    useTheme('scrapbook');
    Album::factory()->count(25)->visibility(Visibility::Public)->create();

    $page = $this->get(route('home'))->assertOk()->assertSee('data-og-more="albums"', false)->assertSee('Show 1 more album');

    expect(substr_count($page->getContent(), 'rel="next"'))->toBe(2)
        ->and($page->getContent())->toContain('<div class="mt-14" x-show="false">', 'class="sb-pager"');

    $page->assertDontSee('Show earlier albums');
    $this->get(route('home', ['page' => 2]))->assertOk()
        ->assertSee('<a href="'.route('home', ['page' => 1]).'" rel="prev"', false)
        ->assertSee('Show earlier albums');
});

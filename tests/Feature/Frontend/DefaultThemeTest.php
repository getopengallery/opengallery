<?php

use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Tag;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('gallery'));

it('renders its stylesheet, line colour, three-per-row album grid and sticky header by default', function () {
    $themes = useTheme('default');
    $album = scrapbookAlbumWithPhoto();

    expect($themes->blockView('album-grid'))->toBe('blocks.album-grid.three')
        ->and($themes->option('header_sticky'))->toBeTrue()
        ->and($themes->cssVariables())->toContain('--og-line: 211 215 218;', '--og-viewer-canvas: var(--og-canvas);', '--og-mark-shape: 10px 5px 11px 6px / 6px 11px 5px 10px;', '--og-mark-tilt: -0.6deg;');

    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('theme.asset', ['theme' => 'default', 'path' => 'default.css']).'?v=', false)
        ->assertSee('lg:grid-cols-3', false)
        ->assertSee('class="d2-tile group block rounded-og"', false)
        ->assertSee('class="sticky top-0 z-40 bg-canvas"', false)
        ->assertSee('Summer fair');

    $this->get(route('albums.show', $album))->assertOk()->assertSee('Candy floss');
    $this->get('/themes/default/default.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
});

it('draws a collection as a stack and an album as a single cover', function () {
    useTheme('default');
    Album::factory()->visibility(Visibility::Public)->create(['title' => 'Plain album']);
    Album::factory()->collection()->visibility(Visibility::Public)->create(['title' => 'Travel']);

    $page = $this->get(route('home'))->assertOk()->getContent();

    expect(substr_count($page, 'class="d2-stack"'))->toBe(1);
});

it('lets the admin switch to the other album layouts and turn the sticky header off, keeping the rest of its settings', function () {
    $themes = useTheme('default', ['album_grid_layout' => 'large', 'header_sticky' => false]);
    scrapbookAlbumWithPhoto();

    expect($themes->blockView('album-grid'))->toBe('blocks.album-grid.large')
        ->and(collect($themes->settingFields('default'))->firstWhere('key', 'album_grid_layout')['options'])
        ->toHaveKeys(['default', 'large', 'three'])
        ->and(collect($themes->settingFields('default'))->pluck('key'))->toContain('palette', 'footer_text');

    $this->get(route('home'))->assertOk()->assertDontSee('lg:grid-cols-3', false)->assertDontSee('sticky top-0');

    $themes->saveOptions('default', ['album_grid_layout' => 'default']);

    expect($themes->blockView('album-grid'))->toBe('blocks.album-grid');
});

it('numbers its pages in one row, with Previous and Next switched off at either end', function (int $page, bool $hasPrevious, bool $hasNext) {
    useTheme('default');

    $html = (new LengthAwarePaginator(range(1, 10), 50, 10, $page, ['path' => '/albums']))->links()->toHtml();

    expect($html)->toContain('class="d2-pager tabular-nums"', '<span aria-current="page">'.$page.'</span>')
        ->and(str_contains($html, 'rel="prev"'))->toBe($hasPrevious)
        ->and(str_contains($html, 'rel="next"'))->toBe($hasNext)
        ->and(substr_count($html, 'class="d2-pager-off"'))->toBe((int) ! $hasPrevious + (int) ! $hasNext);
})->with([
    'first' => [1, false, true],
    'middle' => [3, true, true],
    'last' => [5, true, false],
]);

it('counts the albums and photos on the home page under the heading, with tag chips to filter them', function () {
    useTheme('default');
    $beach = tagged(Album::factory()->visibility(Visibility::Public)->create(), 'Beach');
    Photo::factory()->count(2)->inAlbum($beach)->create();
    Photo::factory()->inAlbum(Album::factory()->visibility(Visibility::Public)->create())->create();

    $this->get(route('home'))->assertOk()->assertSee('2 albums and 3 photos')->assertSee('name="tag" value="Beach"', false);
    $this->get(route('home', ['tag' => 'Beach']))->assertOk()->assertSee('1 album and 2 photos');
});

it('shows only the chosen tags as chips, in the chosen order, or none when the tag filter is off', function () {
    useTheme('default');
    tagged(Album::factory()->visibility(Visibility::Public)->create(), 'Beach', 'City', 'Forest');
    $ids = fn (string ...$names) => array_map(fn (string $name) => Tag::where('name', $name)->value('id'), $names);
    $unused = Tag::create(['name' => 'Unused', 'normalized' => 'unused']);

    themeOptions(['tag_filter' => 'chosen', 'tag_filter_tags' => [...$ids('Forest', 'Beach'), $unused->id]]);
    $page = $this->get(route('home'))->assertOk()->assertSee('aria-label="Filter albums"', false)->assertDontSee('value="City"', false)->assertDontSee('value="Unused"', false)->getContent();
    expect(strpos($page, 'value="Forest"'))->toBeLessThan(strpos($page, 'value="Beach"'));

    themeOptions(['tag_filter' => 'off']);
    $this->get(route('home'))->assertOk()->assertDontSee('aria-label="Filter albums"', false)->assertSee('1 album');
});

it('draws the Favorites tile on My albums like an album tile and still links to the favorites page', function () {
    useTheme('default');
    $member = userWithRole(Role::User);
    $member->favoritePhotos()->attach(favoritesPublicPhoto());

    $this->actingAs($member)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('<a href="'.route('favorites.index').'" class="d2-tile group block rounded-og">', false)
        ->assertSee('d2-cover aspect-[var(--og-cover-ratio,4/3)]', false)
        ->assertDontSee('aspect-[3/2]', false)
        ->assertSee('1 photo');
});

<?php

use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('gallery'));

it('renders its stylesheet, line colour, three-per-row album grid and sticky header on top of Default', function () {
    $themes = useTheme('default-2');
    $album = scrapbookAlbumWithPhoto();

    expect($themes->blockView('album-grid'))->toBe('blocks.album-grid.three')
        ->and($themes->option('header_sticky'))->toBeTrue()
        ->and($themes->cssVariables())->toContain('--og-line: 232 232 232;');

    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('theme.asset', ['theme' => 'default-2', 'path' => 'default-2.css']).'?v=', false)
        ->assertSee('lg:grid-cols-3', false)
        ->assertSee('class="d2-tile group block rounded-og"', false)
        ->assertSee('class="sticky top-0 z-40 bg-canvas"', false)
        ->assertSee('Summer fair');

    $this->get(route('albums.show', $album))->assertOk()->assertSee('Candy floss');
    $this->get('/themes/default-2/default-2.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
});

it('draws a collection as a stack and an album as a single cover', function () {
    useTheme('default-2');
    Album::factory()->visibility(Visibility::Public)->create(['title' => 'Plain album']);
    Album::factory()->collection()->visibility(Visibility::Public)->create(['title' => 'Travel']);

    $page = $this->get(route('home'))->assertOk()->getContent();

    expect(substr_count($page, 'class="d2-stack"'))->toBe(1);
});

it('keeps the parent settings, lets the admin switch back to the parent layouts and turn the sticky header off', function () {
    $themes = useTheme('default-2', ['album_grid_layout' => 'large', 'header_sticky' => false]);
    scrapbookAlbumWithPhoto();

    expect($themes->blockView('album-grid'))->toBe('blocks.album-grid.large')
        ->and(collect($themes->settingFields('default-2'))->firstWhere('key', 'album_grid_layout')['options'])
        ->toHaveKeys(['default', 'large', 'three'])
        ->and(collect($themes->settingFields('default-2'))->pluck('key'))->toContain('palette', 'footer_text');

    $this->get(route('home'))->assertOk()->assertDontSee('lg:grid-cols-3', false)->assertDontSee('sticky top-0');
});

it('numbers its pages in one row, with Previous and Next switched off at either end', function (int $page, bool $hasPrevious, bool $hasNext) {
    useTheme('default-2');

    $html = (new LengthAwarePaginator(range(1, 10), 50, 10, $page, ['path' => '/albums']))->links()->toHtml();

    expect($html)->toContain('class="d2-pager"', '<span aria-current="page">'.$page.'</span>')
        ->and(str_contains($html, 'rel="prev"'))->toBe($hasPrevious)
        ->and(str_contains($html, 'rel="next"'))->toBe($hasNext)
        ->and(substr_count($html, 'class="d2-pager-off"'))->toBe((int) ! $hasPrevious + (int) ! $hasNext);
})->with([
    'first' => [1, false, true],
    'middle' => [3, true, true],
    'last' => [5, true, false],
]);

it('counts the albums and photos on the home page under the heading, with tag chips to filter them', function () {
    useTheme('default-2');
    $beach = tagged(Album::factory()->visibility(Visibility::Public)->create(), 'Beach');
    Photo::factory()->count(2)->inAlbum($beach)->create();
    Photo::factory()->inAlbum(Album::factory()->visibility(Visibility::Public)->create())->create();

    $this->get(route('home'))->assertOk()->assertSee('2 albums and 3 photos')->assertSee('name="tag" value="Beach"', false);
    $this->get(route('home', ['tag' => 'Beach']))->assertOk()->assertSee('1 album and 2 photos');
});

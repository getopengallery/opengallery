<?php

use App\Enums\Visibility;
use App\Models\Album;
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

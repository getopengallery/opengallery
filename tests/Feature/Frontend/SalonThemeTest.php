<?php

use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('gallery');
    Storage::fake('local');
});

it('renders albums and photos with its own blocks, stylesheet and tokens', function () {
    useTheme('salon');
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
    expect(base_path('themes/salon/assets/fonts/jost-latin-wght-normal.woff2'))->toBeFile();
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

    expect($themes->cssVariables())->toContain('--og-canvas: 245 242 236;');
});

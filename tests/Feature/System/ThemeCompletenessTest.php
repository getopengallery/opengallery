<?php

use App\Enums\Visibility;
use App\Extensions\ThemeManager;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Every folder in themes/ with a theme.json; datasets are read before the app boots, so no base_path().
dataset('bundled themes', array_map(
    fn (string $manifest) => basename(dirname($manifest)),
    glob(dirname(__DIR__, 3).'/themes/*/theme.json'),
));

beforeEach(fn () => Storage::fake('gallery'));

it('draws an album tile with its cover, and a placeholder without one', function (string $slug) {
    $themes = app(ThemeManager::class);
    $themes->activate($slug);
    $themes->boot();
    // A home page spread for the newest album would link to it as well; themes without the setting ignore it.
    $themes->saveOptions($slug, ['latest_album' => false]);
    $album = Album::factory()->visibility(Visibility::Public)->create(['title' => 'Summer fair']);
    $tile = fn (): string => Str::betweenFirst($this->get(route('home'))->assertOk()->getContent(), 'href="'.route('albums.show', $album).'"', '</a>');

    $bare = $tile();
    expect($bare)->toContain('Summer fair')->not->toContain('<img');

    $photo = galleryPhoto($album, width: 800, height: 600);
    $album->update(['cover_photo_id' => $photo->id]);
    $media = $photo->getFirstMedia(Photo::COLLECTION);

    $covered = $tile();
    expect($covered)
        ->toContain('src="'.route('media.show', [$media, 'thumb']).'"')
        ->toContain('srcset="'.route('media.show', [$media, 'small']).' ')
        ->toContain('sizes="')
        // The placeholder is the one drawing the tile loses once it has a cover.
        ->and(substr_count($bare, '<svg'))->toBe(substr_count($covered, '<svg') + 1);
})->with('bundled themes');

it('draws a pinned tile with the photo of its entry, and a placeholder without one', function (string $slug) {
    $themes = app(ThemeManager::class);
    $themes->activate($slug);
    $themes->boot();
    $user = User::factory()->create();
    $photo = galleryPhoto(Album::factory()->visibility(Visibility::Public)->create(), width: 800, height: 600);
    $user->favoritePhotos()->attach($photo);
    $media = $photo->getFirstMedia(Photo::COLLECTION);

    $page = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
    $favorites = Str::betweenFirst(Str::after($page, 'aria-labelledby="pinned"'), 'href="'.route('favorites.index').'"', '</a>');

    expect($favorites)
        ->toContain('src="'.route('media.show', [$media, 'thumb']).'"')
        ->toContain('srcset="'.route('media.show', [$media, 'small']).' ');

    // Favorites only shows with photos, so an entry without one is drawn directly.
    $empty = Blade::render('<x-block name="pinned-tile" href="#" title="Empty entry" :count="0" :photo="null" icon="M0 0" />');

    expect($empty)->toContain('Empty entry')->not->toContain('<img')
        ->and(substr_count($empty, '<svg'))->toBe(substr_count($favorites, '<svg') + 1);
})->with('bundled themes');

it('locks the tile of a password album for those without direct access', function (string $slug) {
    $themes = app(ThemeManager::class);
    $themes->activate($slug);
    $themes->boot();
    $themes->saveOptions($slug, ['latest_album' => false]);
    $album = Album::factory()->visibility(Visibility::Public)->create(['password' => 'secret']);
    $tile = fn (): string => Str::betweenFirst($this->get(route('home'))->assertOk()->getContent(), 'href="'.route('albums.show', $album).'"', '</a>');

    expect($tile())->toContain('aria-label="Needs a password"');

    $this->actingAs($album->owner);

    expect($tile())->toContain($album->title)->not->toContain('Needs a password');
})->with('bundled themes');

it('keeps the header colour scope and the phone menu in every header layout', function (string $slug) {
    $themes = app(ThemeManager::class);
    $themes->activate($slug);
    $themes->boot();
    $field = collect($themes->settingFields($slug))->firstWhere('key', 'header_layout');
    $layouts = $field ? array_keys($field['options']) : [null];
    $headers = [];

    // Layouts add their own classes to the shared frame.
    expect(Blade::render('<x-header-frame class="extra">x</x-header-frame>'))->toContain('class="og-header extra"');

    foreach ($layouts as $layout) {
        $themes->saveOptions($slug, $layout === null ? [] : ['header_layout' => $layout]);

        preg_match('/<header\b[^>]*>.*?<\/header>/s', $this->get(route('home'))->assertOk()->getContent(), $header);

        expect($header[0] ?? '')
            // Attribute values are skipped whole: the shared behaviour has a ">" in it.
            ->toMatch('/^<header(?:[^>"]|"[^"]*")*\sclass="og-header[ "]/')
            // Open state, focus into the menu, click outside, Escape back to the button.
            ->toContain('x-data="{ open: false }"', '#site-menu :is(a, button)', '@click.outside="open = false"')
            ->toContain('@keydown.escape.window=', "[aria-controls=site-menu]')?.focus(); open = false\"")
            ->toContain('aria-controls="site-menu"', 'id="site-menu"');

        $headers[] = $header[0];
    }

    // An option without its own view would silently fall back to another layout.
    expect(array_unique($headers))->toHaveCount(count($layouts));
})->with('bundled themes');

it('has English and German texts for every theme.json text', function (string $slug) {
    app(ThemeManager::class)->boot();

    preg_match_all('/"(theme-'.preg_quote($slug, '/').'::[^"]+)"/', file_get_contents(base_path("themes/{$slug}/theme.json")), $matches);

    $missing = [];

    foreach (['en', 'de'] as $locale) {
        foreach ($matches[1] as $key) {
            Lang::hasForLocale($key, $locale) || $missing[] = "{$locale}: {$key}";
        }
    }

    expect($missing)->toBe([]);
})->with('bundled themes');

<?php

use App\Enums\PhotoOrder;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Setting;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('reads the settings from the cache store once per page view, not for every setting', function () {
    config(['cache.default' => 'database']);
    Album::factory()->visibility(Visibility::Public)->create();
    DB::enableQueryLog();

    $this->get(route('home'))->assertOk();

    // The cache starts empty: one read finds nothing, the settings are stored, one read gets them back.
    // Every other setting the page needs comes from memory (before: one read per setting, ~90).
    $cacheReads = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "cache"'));
    expect($cacheReads)->toHaveCount(2);
});

it('returns a changed setting at once, in the same request', function () {
    Setting::put('site.name', 'Before');
    Setting::get('site.name');

    Setting::put('site.name', 'After');

    expect(Setting::get('site.name'))->toBe('After');
});

it('stores several values with one lookup and drops the cached settings once', function () {
    config(['cache.default' => 'database']);
    Setting::put('site.name', 'Before');
    Setting::put('site.locale', 'en');
    Setting::get('site.name');
    DB::enableQueryLog();

    Setting::putMany(['site.name' => 'After', 'site.locale' => 'en', 'uploads.accepted_types' => ['image/png']]);

    $queries = collect(DB::getQueryLog())->pluck('query');
    expect($queries->filter(fn (string $query) => str_contains($query, 'select * from "settings" where "settings"."key" in')))->toHaveCount(1)
        // Only the value that was not stored yet is looked up on its own.
        ->and($queries->filter(fn (string $query) => str_starts_with($query, 'select * from "settings" where ("key" = ?)')))->toHaveCount(1)
        ->and($queries->filter(fn (string $query) => str_starts_with($query, 'delete from "cache"')))->toHaveCount(1)
        ->and($queries->filter(fn (string $query) => str_starts_with($query, 'update "settings"')))->toHaveCount(1)
        ->and(Setting::get('site.name'))->toBe('After')
        ->and(Setting::get('site.locale'))->toBe('en')
        ->and(Setting::get('uploads.accepted_types'))->toBe(['image/png']);
});

it('drops the cached settings also when several values are stored again unchanged', function () {
    Setting::put('site.name', 'Cached');
    Setting::get('site.name');
    // A row changed behind the model's back is only seen once the cached values are dropped.
    DB::table('settings')->insert(['key' => 'site.description', 'value' => '"Stored"']);

    Setting::putMany(['site.name' => 'Cached']);

    expect(Setting::get('site.description'))->toBe('Stored');
});

it('shows the values stored so far to code that runs while several are stored', function () {
    Setting::putMany(['first' => 'old', 'second' => 'old']);
    Setting::get('first');
    $seen = [];
    Setting::saved(function (Setting $setting) use (&$seen) {
        $seen[$setting->key] = [Setting::get('first'), Setting::get('second')];
    });

    Setting::putMany(['first' => 'new', 'second' => 'new']);

    expect($seen)->toBe(['first' => ['new', 'old'], 'second' => ['new', 'new']]);
});

it('keeps and shows the values stored before one that cannot be written', function () {
    Setting::putMany(['first' => 'old', 'second' => 'old', 'third' => 'old']);
    Setting::get('first');
    Setting::saving(function (Setting $setting) {
        if ($setting->key === 'second') {
            throw new RuntimeException('The disk is full.');
        }
    });

    expect(fn () => Setting::putMany(['first' => 'new', 'second' => 'new', 'third' => 'new']))->toThrow(RuntimeException::class)
        ->and(Setting::get('first'))->toBe('new')
        ->and(Setting::get('second'))->toBe('old')
        ->and(Setting::get('third'))->toBe('old');

    // Outside putMany() every write drops the cached values at once, for other requests too.
    Setting::put('third', 'later');

    expect(Cache::has('gallery.settings'))->toBeFalse()
        ->and(Setting::get('third'))->toBe('later');
});

it('keeps an order chosen explicitly for an album', function () {
    config(['gallery.default_photo_order' => PhotoOrder::TitleAsc->value]);

    expect(Album::factory()->create(['photo_order' => PhotoOrder::UploadedDesc])->photo_order)->toBe(PhotoOrder::UploadedDesc);
});

it('starts with downloads off and favorites, information and the slideshow on', function () {
    expect(SiteSettings::downloadsEnabled())->toBeFalse()
        ->and(SiteSettings::favoritesEnabled())->toBeTrue()
        ->and(SiteSettings::photoInfoEnabled())->toBeTrue()
        ->and(SiteSettings::slideshowEnabled())->toBeTrue()
        ->and(SiteSettings::slideshowSeconds())->toBe(5);
});

it('keeps a stored value inside the range', function (mixed $stored, int $expected) {
    Setting::put(SiteSettings::SLIDESHOW_SECONDS, $stored);

    expect(SiteSettings::slideshowSeconds())->toBe($expected);
})->with([[1, 2], [500, 60], [0, 5]]);

<?php

use App\Enums\ActivityType;
use App\Enums\Role;
use App\Filament\Clusters\Settings\Pages\GeneralSettings;
use App\Filament\Forms\Components\ImageUpload;
use App\Models\ActivityEvent;
use App\Models\Setting;
use App\Support\Locales;
use App\Support\SiteSettings;
use App\Support\WebApp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    actingAsRole(Role::Admin);
});

it('shows the menu group and the page as breadcrumbs', function () {
    $page = Livewire::test(GeneralSettings::class)
        ->assertSeeHtmlInOrder(['fi-breadcrumbs-item-label', 'Settings', 'fi-breadcrumbs-item-label', 'General']);

    expect($page->instance()->getBreadcrumbs())->toBe(['Settings', 'General']);
});

it('saves the site name, favicon and logo, and tells the image fields their image is stored', function () {
    Livewire::test(GeneralSettings::class)
        ->set('data.name', 'Lighthouse Family Photos')
        ->set('data.favicon', UploadedFile::fake()->image('icon.png', 64, 64))
        ->set('data.logo', UploadedFile::fake()->image('logo.png', 200, 40))
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched(ImageUpload::SAVED_EVENT, statePath: 'data.logo');

    expect(Setting::get(SiteSettings::NAME))->toBe('Lighthouse Family Photos')
        ->and(SiteSettings::assetPath('favicon'))->not->toBeNull()
        ->and(SiteSettings::assetPath('logo'))->not->toBeNull()
        ->and(config('app.name'))->toBe('Lighthouse Family Photos');
});

it('shows the stored logo in the image field without the old upload widget', function () {
    Storage::disk('local')->put('branding/logo.png', UploadedFile::fake()->image('logo.png')->getContent());
    Setting::put(SiteSettings::LOGO, 'branding/logo.png');

    $component = Livewire::test(GeneralSettings::class);

    $component->assertOk()
        ->assertSeeHtml('ogImageUpload(')
        ->assertSeeHtml('is-on-light')
        ->assertSeeHtml('is-on-dark')
        ->assertDontSeeHtml('fileUploadFormComponent');
    expect($component->html())->toContain('branding')
        ->and($component->html())->toContain('Up to 1 MB')
        ->and($component->html())->toContain('PNG, SVG, WebP or JPG');
});

it('keeps the not saved state and stores nothing when the form is invalid', function () {
    Livewire::test(GeneralSettings::class)
        ->set('data.name', '')
        ->set('data.logo', UploadedFile::fake()->image('logo.png', 200, 40))
        ->call('save')
        ->assertHasErrors(['data.name'])
        ->assertNotDispatched(ImageUpload::SAVED_EVENT);

    expect(SiteSettings::assetPath('logo'))->toBeNull();
});

it('still rejects a favicon the field does not accept on the server', function (Closure $file) {
    Livewire::test(GeneralSettings::class)
        ->set('data.favicon', $file())
        ->call('save')
        ->assertHasErrors(['data.favicon']);

    expect(SiteSettings::assetPath('favicon'))->toBeNull();
})->with([
    'a file type it does not accept' => [fn () => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
    'a file over its limit' => [fn () => UploadedFile::fake()->image('icon.png', 64, 64)->size(300)],
]);

it('saves the default language', function () {
    Livewire::test(GeneralSettings::class)
        ->set('data.locale', 'de')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get(SiteSettings::LOCALE))->toBe('de')
        ->and(Locales::default())->toBe('de');
});

it('rejects a default language core has no translation for', function () {
    Livewire::test(GeneralSettings::class)
        ->set('data.locale', 'xx')
        ->call('save')
        ->assertHasErrors(['data.locale']);

    expect(Setting::get(SiteSettings::LOCALE))->toBeNull();
});

it('logs the changed fields once and deletes a replaced logo', function () {
    Storage::disk('local')->put('branding/old.png', UploadedFile::fake()->image('old.png')->getContent());
    Storage::disk('local')->put('branding/icon.png', UploadedFile::fake()->image('icon.png')->getContent());
    Setting::put(SiteSettings::LOGO, 'branding/old.png');
    Setting::put(SiteSettings::FAVICON, 'branding/icon.png');

    Livewire::test(GeneralSettings::class)
        ->set('data.name', 'Lighthouse Family Photos')
        ->set('data.locale', 'de')
        ->set('data.logo', [])
        ->set('data.logo', [UploadedFile::fake()->image('logo.png', 200, 40)])
        ->call('save')
        ->assertHasNoErrors();

    $logged = ActivityEvent::query()->where('type', ActivityType::SettingsChanged)->get();
    expect($logged)->toHaveCount(1)
        ->and($logged->first()->properties)->toBe(['fields' => ['Site name', 'Default language', 'Logo']])
        ->and(Setting::get(SiteSettings::LOGO))->toStartWith('branding/')->not->toBe('branding/old.png')
        ->and(Storage::disk('local')->exists('branding/old.png'))->toBeFalse()
        ->and(Setting::get(SiteSettings::FAVICON))->toBe('branding/icon.png')
        ->and(Storage::disk('local')->exists('branding/icon.png'))->toBeTrue();
});

it('keeps and shows what was stored before a value that cannot be written', function () {
    Storage::disk('local')->put('branding/icon.png', UploadedFile::fake()->image('icon.png')->getContent());
    Setting::put(SiteSettings::NAME, 'Before');
    Setting::put(SiteSettings::FAVICON, 'branding/icon.png');
    SiteSettings::apply();
    Setting::saving(function (Setting $setting) {
        if ($setting->key === SiteSettings::LOCALE) {
            throw new RuntimeException('The disk is full.');
        }
    });

    $component = Livewire::test(GeneralSettings::class)
        ->set('data.name', 'After')
        ->set('data.locale', 'de')
        ->set('data.favicon', [])
        ->set('data.favicon', [UploadedFile::fake()->image('new.png', 64, 64)]);

    expect(fn () => $component->call('save'))->toThrow(RuntimeException::class, 'The disk is full.')
        ->and(Setting::get(SiteSettings::NAME))->toBe('After')
        ->and(Setting::query()->find(SiteSettings::NAME)->value)->toBe('After')
        ->and(Setting::get(SiteSettings::LOCALE))->toBeNull()
        ->and(Setting::get(SiteSettings::FAVICON))->toBe('branding/icon.png')
        ->and(Storage::disk('local')->exists('branding/icon.png'))->toBeTrue()
        ->and(config('app.name'))->toBe('Before')
        ->and(ActivityEvent::query()->where('type', ActivityType::SettingsChanged)->exists())->toBeFalse();
});

it('reads the stored settings once while saving, however many fields the page has', function () {
    config(['cache.default' => 'database']);
    Setting::put(SiteSettings::NAME, 'Before');
    $component = Livewire::test(GeneralSettings::class)->set('data.name', 'After');
    DB::enableQueryLog();

    $component->call('save')->assertHasNoErrors();

    $queries = collect(DB::getQueryLog())->pluck('query');
    // Reading the settings again after the save (SiteSettings::apply()) is the only full read.
    expect($queries->filter(fn (string $query) => $query === 'select "value", "key" from "settings"'))->toHaveCount(1)
        ->and($queries->filter(fn (string $query) => str_starts_with($query, 'delete from "cache"')))->toHaveCount(1);
});

it('makes square icons from an uploaded app icon', function () {
    Livewire::test(GeneralSettings::class)
        ->set('data.app_icon', UploadedFile::fake()->image('icon.png', 800, 600))
        ->call('save')
        ->assertHasNoErrors();

    $manifest = $this->get(route('web-app.manifest'))->json();
    $icon = $this->get(WebApp::iconUrl(512));

    expect(collect($manifest['icons'])->pluck('src')->unique()->values()->all())
        ->toBe([WebApp::iconUrl(192), WebApp::iconUrl(512)])
        ->and(collect($manifest['icons'])->pluck('purpose')->unique()->all())->toBe(['any']);
    $icon->assertOk()->assertHeader('Content-Type', 'image/png');
    expect(getimagesizefromstring($icon->streamedContent())[0])->toBe(512)
        ->and(getimagesizefromstring($icon->streamedContent())[1])->toBe(512);
});

it('forgets the generated icons when the app icon is removed', function () {
    Storage::disk('local')->put('branding/icon.png', UploadedFile::fake()->image('icon.png', 600, 600)->getContent());
    Setting::put(SiteSettings::APP_ICON, 'branding/icon.png');
    $url = WebApp::iconUrl(192);
    $this->get($url)->assertOk();

    Livewire::test(GeneralSettings::class)->set('data.app_icon', null)->call('save')->assertHasNoErrors();

    expect(Storage::disk('local')->allFiles('branding'))->toBe([])
        ->and(WebApp::iconUrl(192))->toBe(asset('web-app/icon-192.png'));
    $this->get($url)->assertNotFound();
});

it('saves the search engine settings and adds the verification tags', function () {
    Livewire::test(GeneralSettings::class)
        ->assertSee('User-agent: GPTBot')
        ->set('data.block_ai_crawlers', false)
        ->set('data.robots_extra', "User-agent: Example-Bot\nDisallow: /")
        ->assertDontSee('User-agent: GPTBot')
        ->assertSee('User-agent: Example-Bot')
        ->set('data.description', 'Our family photos.')
        ->set('data.google_verification', '<meta name="google-site-verification" content="abc123_XYZ" />')
        ->set('data.bing_verification', 'BING42')
        ->call('save')
        ->assertHasNoErrors();

    expect(SiteSettings::description())->toBe('Our family photos.')
        ->and(SiteSettings::blocksAiCrawlers())->toBeFalse()
        ->and(SiteSettings::robotsExtra())->toBe("User-agent: Example-Bot\nDisallow: /")
        ->and(SiteSettings::googleVerification())->toBe('abc123_XYZ');

    $this->get(route('home'))
        ->assertSee('<meta name="google-site-verification" content="abc123_XYZ">', false)
        ->assertSee('<meta name="msvalidate.01" content="BING42">', false)
        ->assertSee('<meta property="og:description" content="Our family photos.">', false);
});

it('keeps the verification codes while search engines are turned off', function () {
    Setting::put(SiteSettings::GOOGLE_VERIFICATION, 'abc123');
    Setting::put(SiteSettings::BING_VERIFICATION, 'BING42');

    Livewire::test(GeneralSettings::class)
        ->set('data.search_indexing', false)
        ->call('save')
        ->assertHasNoErrors();

    expect(SiteSettings::searchIndexing())->toBeFalse()
        ->and(SiteSettings::googleVerification())->toBe('abc123')
        ->and(SiteSettings::bingVerification())->toBe('BING42');
});

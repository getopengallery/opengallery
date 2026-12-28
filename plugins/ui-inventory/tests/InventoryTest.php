<?php

use App\Enums\Role;
use App\Extensions\ThemeManager;
use App\Models\Album;
use App\Models\Setting;
use Plugins\UiInventory\Http\InventoryController;
use Plugins\UiInventory\InventoryThemeManager;

/** Runs the app as if APP_ENV were $env and APP_DEBUG were $debug (without building the production caches into bootstrap/cache). */
$runAs = function (string $env, bool $debug): void {
    app()->detectEnvironment(fn () => $env);
    config(['app.debug' => $debug, 'gallery.optimize' => false]);
};

describe('the gate', function () use ($runAs) {
    it('answers 404 everywhere except locally with debug on', function (string $env, bool $debug, int $status) use ($runAs) {
        $runAs($env, $debug);
        actingAsRole(Role::Admin);

        $this->get('/_inventory')->assertStatus($status);
        $this->get('/_inventory/frame/login')->assertStatus($status);
        $this->get('/admin/ui-inventory')->assertStatus($status);
    })->with([
        'testing, debug on' => ['testing', true, 404],
        'testing, debug off' => ['testing', false, 404],
        'production, debug on' => ['production', true, 404],
        'production, debug off' => ['production', false, 404],
        'local, debug off' => ['local', false, 404],
        'local, debug on' => ['local', true, 200],
    ]);

    it('answers 404 for a frame that does not exist', function () use ($runAs) {
        $runAs('local', true);

        $this->get('/_inventory/frame/no-such-frame')->assertNotFound();
    });
});

describe('the theme manager', function () {
    beforeEach(function () {
        $this->themes = app(ThemeManager::class);
        $this->themes->activate('default');
    });

    $manager = fn (string $choice, array $overrides = []) => new InventoryThemeManager(config('gallery.themes_path'), config('gallery.default_theme'), $choice, $overrides);

    it('shows the chosen theme, no theme for core, and the stored one otherwise', function () use ($manager) {
        expect($manager('salon')->active()->slug)->toBe('salon')
            ->and($manager('core')->active())->toBeNull()
            ->and($manager('nonexistent')->active()->slug)->toBe('default')
            ->and($manager('')->active()->slug)->toBe('default')
            ->and(Setting::get(ThemeManager::SETTING))->toBe('default');
    });

    it('applies option overrides only for keys the theme has', function () use ($manager) {
        $own = array_key_first($manager('salon')->options('salon'));

        $options = $manager('salon', [$own => 'overridden', 'not-an-option' => 'x'])->options('salon');

        expect($options[$own])->toBe('overridden')
            ->and($options)->not->toHaveKey('not-an-option');
    });
});

describe('the site page', function () use ($runAs) {
    beforeEach(function () use ($runAs) {
        $runAs('local', true);
        actingAsRole(Role::Admin);
        Album::factory()->count(3)->create();
    });

    it('renders in each bundled theme with its stylesheet', function (string $slug) {
        useTheme($slug);

        $this->get('/_inventory')->assertOk()->assertSee("themes/{$slug}/{$slug}.css", false);
    })->with(['default', 'salon', 'scrapbook']);

    it('renders every frame', function () {
        useTheme('default');

        foreach (InventoryController::FRAMES as $frame) {
            $this->get("/_inventory/frame/{$frame}")->assertOk();
        }
    });
});

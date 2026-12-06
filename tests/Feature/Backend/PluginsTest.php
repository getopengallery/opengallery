<?php

use App\Enums\ActivityType;
use App\Enums\Role;
use App\Extensions\PluginManager;
use App\Filament\Pages\Plugins;
use App\Models\ActivityEvent;
use App\Support\AppVersion;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Plugins\IdentityProviders\Filament\Settings as IdentityProviderSettings;

describe('as an admin', function () {
    beforeEach(fn () => actingAsRole(Role::Admin));

    it('lists the plugins, linking the settings of an enabled one, and filters and searches them', function () {
        $page = Livewire::test(Plugins::class);
        $table = $page->instance()->getTable();

        $page->assertSee(IdentityProviderSettings::getUrl())
            ->assertSee('Enabled in the server configuration');
        // A plugin that is off has no settings to open.
        expect($table->getRecordUrl($table->getLivewire()->getTableRecord('identity-providers')))->toBe(IdentityProviderSettings::getUrl())
            ->and($table->getRecordUrl($table->getLivewire()->getTableRecord('example')))->toBeNull();

        $page->filterTable('status', 'inactive')
            ->assertDontSee('Identity providers')
            ->assertSee('Example Plugin')
            ->resetTableFilters()
            ->searchTable('example')
            ->assertSee('Example Plugin')
            ->assertDontSee('Identity providers');
    });

    it('turns plugins on and off with the switch in their row, then reloads the list', function () {
        Livewire::test(Plugins::class)
            ->call('updateTableColumnState', 'active', 'example', true)
            ->assertRedirect(Plugins::getUrl());
        expect(app(PluginManager::class)->isEnabled('example'))->toBeTrue();

        Livewire::test(Plugins::class)->call('updateTableColumnState', 'active', 'example', false);
        expect(app(PluginManager::class)->isEnabled('example'))->toBeFalse();
    });

    it('turns several plugins on and off at once, logs each, and leaves one enabled in the server configuration alone', function () {
        $manager = app(PluginManager::class);
        $selectAll = fn () => Livewire::test(Plugins::class)->selectTableRecords(['example', 'face-tagging', 'identity-providers']);

        expect(Livewire::test(Plugins::class)->instance()->getTable()->isRecordSelectable(['locked' => true]))->toBeFalse();

        $selectAll()->callAction(TestAction::make('enable')->table()->bulk())->assertRedirect(Plugins::getUrl());
        expect($manager->isEnabled('example'))->toBeTrue()
            ->and($manager->isEnabled('face-tagging'))->toBeTrue()
            ->and($manager->isEnabledByConfig('identity-providers'))->toBeTrue()
            ->and(ActivityEvent::where('type', ActivityType::PluginEnabled)->count())->toBe(2);

        $selectAll()->callAction(TestAction::make('disable')->table()->bulk());
        expect($manager->isEnabled('example'))->toBeFalse()
            ->and($manager->isEnabled('face-tagging'))->toBeFalse()
            ->and($manager->isEnabled('identity-providers'))->toBeTrue()
            ->and(ActivityEvent::where('type', ActivityType::PluginDisabled)->count())->toBe(2);
    });

    it('locks the switch of a plugin enabled in the server configuration', function () {
        Livewire::test(Plugins::class)
            ->call('updateTableColumnState', 'active', 'identity-providers', false);
        expect(app(PluginManager::class)->isEnabled('identity-providers'))->toBeTrue();

        Livewire::test(Plugins::class)->call('toggle', 'identity-providers')->assertStatus(422);
    });
});

describe('plugins that need a newer OpenGallery version', function () {
    beforeEach(function () {
        adminUseExtensionSandbox();
        foreach (['future' => ['Too New', '99.0'], 'current' => ['Fits Fine', '0.1'], 'future-on' => ['Already On', '99.0']] as $slug => [$name, $requires]) {
            File::ensureDirectoryExists($this->root.'/plugins/'.$slug);
            File::put($this->root.'/plugins/'.$slug.'/plugin.json', '{"name": "'.$name.'", "requires_opengallery": "'.$requires.'"}');
        }
        $this->versionFile = tempnam(sys_get_temp_dir(), 'og-version-');
        File::put($this->versionFile, '1.0.0');
        AppVersion::useFile($this->versionFile);
        app(PluginManager::class)->enable('future-on');
        actingAsRole(Role::Admin);
    });

    afterEach(function () {
        AppVersion::useFile(null);
        File::delete($this->versionFile);
        adminRemoveExtensionSandbox();
    });

    it('flags them, refuses to turn them on, skips them in bulk and lets an enabled one be turned off', function () {
        $plugins = app(PluginManager::class);

        Livewire::test(Plugins::class)
            ->assertSee('Needs OpenGallery 99.0')
            ->assertSee('OpenGallery 0.1 or later')
            ->call('toggle', 'future')->assertStatus(422);
        expect($plugins->isEnabled('future'))->toBeFalse();

        Livewire::test(Plugins::class)
            ->selectTableRecords(['future', 'current'])
            ->callAction(TestAction::make('enable')->table()->bulk());
        expect($plugins->isEnabled('future'))->toBeFalse()
            ->and($plugins->isEnabled('current'))->toBeTrue();

        // Already on: it keeps running, and can be turned off.
        expect($plugins->isEnabled('future-on'))->toBeTrue();
        Livewire::test(Plugins::class)->call('toggle', 'future-on');
        expect($plugins->isEnabled('future-on'))->toBeFalse();
    });

    it('filters the list by compatibility', function () {
        Livewire::test(Plugins::class)
            ->filterTable('compatibility', 'incompatible')
            ->assertSee('Too New')
            ->assertDontSee('Fits Fine')
            ->filterTable('compatibility', 'compatible')
            ->assertSee('Fits Fine')
            ->assertDontSee('Too New');
    });
});

describe('uploading a plugin', function () {
    beforeEach(function () {
        adminUseExtensionSandbox();
        actingAsRole(Role::Admin);
    });

    afterEach(fn () => adminRemoveExtensionSandbox());

    it('installs an uploaded plugin switched off, named after the zip when its files are at the top', function () {
        Livewire::test(Plugins::class)
            ->callAction('upload', data: ['package' => extensionZip([
                'plugin.json' => '{"name": "Watermark", "provider": "Plugins\\\\Watermark\\\\Provider"}',
                'src/Provider.php' => '<?php',
            ], 'watermark (1).zip')])
            ->assertHasNoActionErrors();

        $plugins = app(PluginManager::class);
        expect($plugins->all()->has('watermark'))->toBeTrue()
            ->and($plugins->isEnabled('watermark'))->toBeFalse()
            ->and(is_file($this->root.'/plugins/watermark/src/Provider.php'))->toBeTrue()
            ->and(ActivityEvent::where('type', ActivityType::PluginInstalled)->exists())->toBeTrue();
    });
});

it('shows a plugin\'s own texts from its language files in the reader\'s language', function () {
    $this->actingAs(userWithRole(Role::SuperAdmin, ['locale' => 'de']));

    $this->get(route('filament.admin.pages.plugins'))
        ->assertOk()
        ->assertSee('Identitätsanbieter')
        ->assertDontSee('identity-providers::plugin.name');
});

<?php

use App\Enums\ActivityType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UpdateChannel;
use App\Filament\Clusters\Settings\Pages\UpdateSettings;
use App\Models\ActivityEvent;
use App\Support\AppVersion;
use App\Support\DatabaseExport;
use App\Support\SiteSettings;
use App\Support\UpdateCheck;
use App\Support\Updates\UpdateInstaller;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->root = storage_path('framework/testing/update-'.Str::lower(Str::random(10)));
    File::ensureDirectoryExists($this->root);
    UpdateInstaller::usePaths("{$this->root}/updates", "{$this->root}/maintenance.php");
    DatabaseExport::useRoot("{$this->root}/exports");

    $this->versionFile = "{$this->root}/VERSION";
    File::put($this->versionFile, '1.0.0');
    AppVersion::useFile($this->versionFile);

    config([
        'gallery.update_repository' => 'getopengallery/opengallery',
        'gallery.update_install' => true,
    ]);
});

afterEach(function () {
    UpdateInstaller::usePaths(null, null);
    DatabaseExport::useRoot(null);
    AppVersion::useFile(null);
    File::deleteDirectory($this->root);
});

describe('as an admin', function () {
    beforeEach(fn () => actingAsRole(Role::Admin));

    it('shows the System menu group and the page as breadcrumbs', function () {
        Livewire::test(UpdateSettings::class)
            ->assertSeeHtmlInOrder(['fi-breadcrumbs-item-label', 'System', 'fi-breadcrumbs-item-label', 'Updates']);
    });

    it('saves the choice and checks right away when turned on', function () {
        Http::fake([UPDATE_API => Http::response([githubRelease('v1.2.0-dev.1', prerelease: true)])]);

        Livewire::test(UpdateSettings::class)
            ->set('data.update_checks', true)
            ->set('data.update_channel', UpdateChannel::Dev->value)
            ->call('save')
            ->assertHasNoErrors();

        expect(SiteSettings::updateChecksEnabled())->toBeTrue()
            ->and(SiteSettings::updateChannel())->toBe(UpdateChannel::Dev)
            ->and(UpdateCheck::available()['version'])->toBe('1.2.0-dev.1');
        Http::assertSentCount(1);
    });

    it('sends no request when saved with checks off', function () {
        Http::fake();

        Livewire::test(UpdateSettings::class)
            ->set('data.update_checks', false)
            ->call('save')
            ->assertHasNoErrors();

        expect(SiteSettings::updateChecksEnabled())->toBeFalse();
        Http::assertNothingSent();
    });

    it('shows the update with a link to its release', function () {
        turnOnUpdateChecks();
        Http::fake([UPDATE_API => Http::response([githubRelease('v1.1.0')])]);
        UpdateCheck::run();

        Livewire::test(UpdateSettings::class)
            ->assertSeeHtmlInOrder(['Installed version:', 'href="https://github.com/getopengallery/opengallery/releases/tag/v1.0.0"', '1.0.0</a>'])
            ->assertSee('Version 1.1.0 is available')
            ->assertSee('https://github.com/getopengallery/opengallery/releases/tag/v1.1.0')
            ->assertDontSee('evil.example')
            ->assertDontSee('alert(1)');
    });

    it('shows the installed version as plain text when it has no release page', function (string $version) {
        File::put($this->versionFile, $version);

        Livewire::test(UpdateSettings::class)
            ->assertSee("Installed version: {$version}")
            ->assertDontSeeHtml('/releases/tag/');
    })->with(['0.2.0-dev', 'dev']);

    it('reports the result of a manual check', function (array $response, int $status, string $title) {
        turnOnUpdateChecks();
        Http::fake([UPDATE_API => Http::response($response, $status)]);

        Livewire::test(UpdateSettings::class)->call('checkNow');

        Notification::assertNotified($title);
    })->with([
        'update' => [[['tag_name' => 'v1.1.0', 'prerelease' => false, 'draft' => false]], 200, 'Version 1.1.0 is available'],
        'current' => [[['tag_name' => 'v1.0.0', 'prerelease' => false, 'draft' => false]], 200, 'This gallery is up to date'],
        'failure' => [['message' => 'rate limit'], 403, 'The update check failed. Try again later.'],
    ]);

    it('refuses a manual check while checks are off', function () {
        Http::fake();

        Livewire::test(UpdateSettings::class)->call('checkNow')->assertForbidden();

        Http::assertNothingSent();
    });

    it('forbids the install steps', function (string $method) {
        Livewire::test(UpdateSettings::class)->call($method, ...($method === 'startInstall' ? ['password'] : []))->assertForbidden();
    })->with(['startInstall', 'advanceInstall', 'handOverInstall']);
});

it('offers the install and the database download only to super administrators', function (Role $role, bool $offered) {
    actingAsRole($role);
    offerRelease('1.1.0');

    $page = Livewire::test(UpdateSettings::class);

    $offered
        ? $page->assertSee(['Install update', 'Download database'])
        : $page->assertDontSee('Install update')->assertDontSee('Download database');
})->with([
    'super admin' => [Role::SuperAdmin, true],
    'administrator' => [Role::Admin, false],
]);

describe('as a super admin', function () {
    beforeEach(fn () => actingAsRole(Role::SuperAdmin));

    it('needs the current password and limits wrong attempts', function () {
        offerRelease('1.1.0');
        Http::fake();
        $page = Livewire::test(UpdateSettings::class);

        foreach (range(1, 5) as $attempt) {
            $page->call('startInstall', 'wrong password');
        }
        Notification::assertNotified('The password is not correct.');

        $page->call('startInstall', 'password');

        Notification::assertNotified('Too many attempts. Try again in a minute.');
        Http::assertNothingSent();
        expect(UpdateInstaller::isRunning())->toBeFalse();
    });

    it('shows the progress of an update being prepared as a named progress bar', function () {
        File::ensureDirectoryExists("{$this->root}/updates");
        File::put("{$this->root}/updates/state.json", json_encode(['phase' => UpdateInstaller::PHASE_DOWNLOADING, 'version' => '1.1.0']));

        Livewire::test(UpdateSettings::class)->assertSeeHtml('role="progressbar" aria-label="Update progress"');
    });

    it('shows how the last update ended', function (string $status, string $text) {
        File::put("{$this->root}/update-result.json", json_encode([
            'status' => $status, 'version' => '1.1.0', 'from' => '1.0.0', 'at' => now()->getTimestamp(), 'detail' => null,
        ]));

        Livewire::test(UpdateSettings::class)->assertSee($text);
    })->with([
        'updated' => ['updated', 'Updated to version 1.1.0'],
        'restored' => ['restored', 'The update to version 1.1.0 failed'],
    ]);
});

describe('the database download', function () {
    it('is forbidden to everyone but super administrators, whatever their permissions', function (Role|array $type) {
        $export = writtenDatabaseExport();
        $this->actingAs(userWithRoleOrPermissions($type));

        Livewire::test(UpdateSettings::class)->assertDontSee('Download database')->call('startDatabaseExport', 'password')->assertForbidden();
        Livewire::test(UpdateSettings::class)->call('advanceDatabaseExport')->assertForbidden();
        $this->withSession(['database_export' => $export->id()])->get(route('database-export.download'))->assertForbidden();

        expect($export->file())->toBeFile()
            ->and(File::directories(DatabaseExport::root()))->toHaveCount(1);
    })->with([
        'administrator' => [Role::Admin],
        'every permission' => [Permission::cases()],
    ]);

    it('sends guests to the login page', function () {
        $export = writtenDatabaseExport();

        $this->withSession(['database_export' => $export->id()])->get(route('database-export.download'))->assertRedirect(route('login'));

        expect($export->file())->toBeFile();
    });

    describe('for a super administrator', function () {
        beforeEach(function () {
            $this->admin = actingAsRole(Role::SuperAdmin);
            $this->download = TestAction::make('downloadDatabase')->schemaComponent(schema: 'form');
        });

        it('is written after the password, downloaded once, removed and logged', function () {
            $this->freezeTime();
            $page = Livewire::test(UpdateSettings::class)
                ->callAction($this->download, ['password' => 'password'])
                ->assertHasNoActionErrors()
                ->assertSee('Creating the database file');
            $export = DatabaseExport::find($page->get('databaseExport'));

            $steps = 0;
            do {
                $result = $page->call('advanceDatabaseExport')->effects['returns'][0];
            } while (! isset($result['url']) && ++$steps < 100);

            expect($result)->toBe(['percent' => 100, 'url' => route('database-export.download')]);
            expect(ActivityEvent::where('type', ActivityType::DatabaseDownloaded)->exists())->toBeFalse();

            $response = $this->get(route('database-export.download'))
                ->assertOk()
                ->assertDownload('opengallery-database-'.now()->format('Y-m-d-His').'.sql.gz')
                ->assertHeader('Content-Type', 'application/gzip');
            expect(exportedSql($response->baseResponse->getFile()->getPathname()))
                ->toMatch('/CREATE TABLE ["`]users["`]/')
                ->toContain($this->admin->email, '-- The export is complete.');

            // Sending the content is what removes the file.
            ob_start();
            $response->baseResponse->sendContent();
            ob_end_clean();

            expect(is_file($export->file()))->toBeFalse();
            $this->get(route('database-export.download'))->assertNotFound();

            $entry = ActivityEvent::where('type', ActivityType::DatabaseDownloaded)->sole();
            expect($entry->user_id)->toBe($this->admin->id)
                ->and($entry->summary())->toBe("{$this->admin->name} downloaded a copy of the database");
        });

        it('is not handed out without the session that asked for it, or before it is complete', function () {
            $export = writtenDatabaseExport();

            $this->get(route('database-export.download'))->assertNotFound();

            $unfinished = DatabaseExport::create();
            $unfinished->start();
            $this->withSession(['database_export' => $unfinished->id()])->get(route('database-export.download'))->assertNotFound();

            expect($export->file())->toBeFile()
                ->and(ActivityEvent::where('type', ActivityType::DatabaseDownloaded)->exists())->toBeFalse();
        });

        it('needs the current password and limits wrong attempts', function () {
            $page = Livewire::test(UpdateSettings::class)
                ->callAction($this->download, ['password' => 'wrong password'])
                ->assertActionMounted($this->download);
            Notification::assertNotified('The password is not correct.');

            foreach (range(2, 5) as $attempt) {
                $page->call('startDatabaseExport', 'wrong password');
            }
            $page->call('startDatabaseExport', 'password')->assertReturned(false)->assertSet('databaseExport', null);

            Notification::assertNotified('Too many attempts. Try again in a minute.');
            expect(File::exists(DatabaseExport::root()))->toBeFalse();
        });

        it('is refused while an update is being prepared', function () {
            File::ensureDirectoryExists("{$this->root}/updates");
            File::put("{$this->root}/updates/state.json", json_encode(['phase' => UpdateInstaller::PHASE_DOWNLOADING, 'version' => '1.1.0']));

            Livewire::test(UpdateSettings::class)->call('startDatabaseExport', 'password')->assertReturned(false)->assertSet('databaseExport', null);

            Notification::assertNotified('An update is being prepared. Try again afterwards.');
            expect(File::exists(DatabaseExport::root()))->toBeFalse();
        });

        it('says so when the file cannot be created', function () {
            Exceptions::fake();
            // A file where the folder of all exports should be.
            DatabaseExport::useRoot($this->versionFile);

            Livewire::test(UpdateSettings::class)->call('startDatabaseExport', 'password')->assertReturned(false)->assertSet('databaseExport', null);

            Notification::assertNotified('The database file could not be created.');
            Exceptions::assertReported(RuntimeException::class);
        });

        it('reports an export that disappeared while it was being written', function () {
            Exceptions::fake();
            $page = Livewire::test(UpdateSettings::class)->call('startDatabaseExport', 'password')->assertReturned(true);
            DatabaseExport::find($page->get('databaseExport'))->delete();

            $page->call('advanceDatabaseExport')->assertReturned(['error' => 'The database file could not be created.']);

            Exceptions::assertReported(RuntimeException::class);
        });

        it('does not let the browser choose which export the page works on', function () {
            Livewire::test(UpdateSettings::class)->set('databaseExport', str_repeat('a', 32));
        })->throws(CannotUpdateLockedPropertyException::class);
    });
});

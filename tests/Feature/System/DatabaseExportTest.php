<?php

use App\Support\DatabaseExport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->folder = storage_path('framework/testing/export-'.Str::lower(Str::random(10)));
    File::ensureDirectoryExists("{$this->folder}/migrations");
    config(['database.connections.backup_test' => backupConnectionConfig($this->folder)]);
    DB::purge('backup_test');
    dropBackupTestTables();

    $schema = Schema::connection('backup_test');
    $schema->create('bk_albums', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->json('options')->nullable();
    });
    $schema->create('bk_photos', function (Blueprint $table) {
        $table->id();
        $table->foreignId('album_id')->constrained('bk_albums');
        $table->string('name')->index();
        $table->text('caption')->nullable();
        $table->binary('thumbnail')->nullable();
        $table->double('ratio')->nullable();
        $table->timestamp('taken_at')->nullable();
    });
    $schema->create('bk_pivot', function (Blueprint $table) {
        $table->unsignedBigInteger('left_id');
        $table->unsignedBigInteger('right_id');
        $table->primary(['left_id', 'right_id']);
    });
    $schema->create('bk_settings', function (Blueprint $table) {
        $table->string('key')->primary();
        $table->text('value')->nullable();
    });
    $schema->create('cache', function (Blueprint $table) {
        $table->string('key')->primary();
        $table->text('value');
    });
    $schema->create('sessions', function (Blueprint $table) {
        $table->string('id')->primary();
        $table->text('payload');
    });
    $schema->create('bk_other_app', function (Blueprint $table) {
        $table->id();
        $table->string('value');
    });

    File::put("{$this->folder}/migrations/2026_01_01_create.php", <<<'PHP'
        <?php
        Schema::create('bk_albums', fn ($table) => null);
        Schema::create('bk_photos', fn ($table) => null);
        Schema::create('bk_pivot', fn ($table) => null);
        Schema::create('bk_settings', fn ($table) => null);
        Schema::create('cache', fn ($table) => null);
        Schema::create('sessions', fn ($table) => null);
        PHP);

    $this->paths = ["{$this->folder}/migrations"];
    $this->export = new DatabaseExport("{$this->folder}/export", 'backup_test');
});

afterEach(function () {
    DatabaseExport::useRoot(null);
    dropBackupTestTables();
    DB::purge('backup_test');
    File::deleteDirectory($this->folder);
});

it('imports every value exactly after being written in several portions', function () {
    $db = DB::connection('backup_test');
    $text = "Überraschung 📷 \"double\" 'single' back\\slash \\' \\n\nsecond line\r\n; DROP TABLE bk_albums; --";
    $db->table('bk_albums')->insert(['id' => 7, 'title' => $text, 'options' => '{"a":[1,2],"q":"\"x\""}']);
    $db->table('bk_photos')->insert(['id' => 3, 'album_id' => 7, 'name' => 'binary', 'caption' => $text, 'thumbnail' => "\0\x01'\\\xFF\xFE\0".random_bytes(64), 'ratio' => 0.1 + 0.2, 'taken_at' => '2026-03-04 05:06:07']);
    $db->table('bk_photos')->insert(['id' => 4, 'album_id' => 7, 'name' => 'nulls', 'caption' => null, 'thumbnail' => null, 'ratio' => null, 'taken_at' => null]);
    $db->table('bk_photos')->insert(collect(range(10, 1210))->map(fn (int $id) => ['id' => $id, 'album_id' => 7, 'name' => "photo {$id}", 'ratio' => -1.5])->all());
    $db->table('bk_pivot')->insert(collect(range(1, 1100))->map(fn (int $id) => ['left_id' => $id % 5, 'right_id' => $id])->all());
    $db->table('bk_settings')->insert([['key' => "it's.a\\key", 'value' => $text], ['key' => 'empty', 'value' => ''], ['key' => 'missing', 'value' => null]]);
    $rows = backupTestRows();

    $this->export->start($this->paths);
    expect($this->export->isComplete())->toBeFalse();
    $calls = runExport($this->export);

    expect($calls)->toBeGreaterThan(3)
        ->and($this->export->isComplete())->toBeTrue()
        ->and($this->export->percent())->toBe(100);

    $schema = Schema::connection('backup_test');
    $db->table('bk_photos')->delete();
    $db->table('bk_pivot')->delete();
    $db->table('bk_albums')->update(['title' => 'changed afterwards']);
    $schema->table('bk_photos', fn (Blueprint $table) => $table->string('added_later')->nullable());
    $schema->drop('bk_settings');

    importExport($this->export);

    expect(backupTestRows())->toBe($rows)
        ->and($schema->hasColumn('bk_photos', 'added_later'))->toBeFalse()
        ->and($schema->hasIndex('bk_photos', ['name']))->toBeTrue()
        ->and($schema->hasIndex('bk_pivot', ['left_id', 'right_id'], 'primary'))->toBeTrue()
        ->and(collect($schema->getForeignKeys('bk_photos'))->pluck('foreign_table')->all())->toBe(['bk_albums']);
    expect(fn () => DB::connection('backup_test')->table('bk_photos')->insert(['album_id' => 999, 'name' => 'no such album']))
        ->toThrow(Exception::class);
});

it('leaves out rows added to a table while it is being written, and still completes', function () {
    $db = DB::connection('backup_test');
    $db->table('bk_albums')->insert(['id' => 1, 'title' => 'Live']);
    $db->table('bk_photos')->insert(collect(range(1, 600))->map(fn (int $id) => ['id' => $id, 'album_id' => 1, 'name' => "photo {$id}"])->all());
    $this->export->start($this->paths);

    // The album, then the first 500 photos.
    expect($this->export->advance(microtime(true) - 1))->toBeFalse()
        ->and($this->export->advance(microtime(true) - 1))->toBeFalse()
        ->and($this->export->percent())->toBeGreaterThan(0)->toBeLessThan(100);
    $db->table('bk_photos')->insert(['id' => 601, 'album_id' => 1, 'name' => 'uploaded meanwhile']);
    runExport($this->export);
    importExport($this->export);

    $photos = DB::connection('backup_test')->table('bk_photos');
    expect($photos->count())->toBe(600)
        ->and($photos->max('id'))->toBe(600);
});

it('writes cache and sessions without their rows and leaves other applications\' tables alone', function () {
    $db = DB::connection('backup_test');
    $db->table('cache')->insert(['key' => 'k', 'value' => 'stale-cache-marker']);
    $db->table('sessions')->insert(['id' => 's', 'payload' => 'secret-session-marker']);
    $db->table('bk_other_app')->insert(['id' => 1, 'value' => 'other-app-marker']);

    $this->export->start($this->paths);
    runExport($this->export);

    expect(exportedSql($this->export->file()))
        ->not->toContain('bk_other_app')
        ->not->toContain('other-app-marker')
        ->not->toContain('stale-cache-marker')
        ->not->toContain('secret-session-marker');

    $schema = Schema::connection('backup_test');
    $schema->drop('cache');
    $schema->drop('sessions');
    importExport($this->export);

    $db = DB::connection('backup_test');
    expect($db->table('cache')->count())->toBe(0)
        ->and($db->table('sessions')->count())->toBe(0)
        ->and($db->table('bk_other_app')->value('value'))->toBe('other-app-marker');
});

it('cannot advance an export that was not started', function () {
    $this->export->advance(microtime(true) + 1);
})->throws(RuntimeException::class, 'The database file could not be created.');

it('removes exports older than an hour and keeps newer ones', function () {
    DatabaseExport::useRoot("{$this->folder}/exports");
    $this->freezeTime();
    [$old, $newer] = collect(['a', 'b'])->map(fn (string $letter) => new DatabaseExport(DatabaseExport::root().'/'.str_repeat($letter, 32), 'backup_test'))->all();
    File::ensureDirectoryExists(DatabaseExport::root());
    $old->start($this->paths);
    // A folder whose export has not written its state yet.
    File::makeDirectory($bare = DatabaseExport::root().'/'.str_repeat('c', 32));
    $this->travel(2)->minutes();
    $newer->start($this->paths);

    DatabaseExport::prune();
    expect(is_file($old->file()))->toBeTrue()
        ->and(is_dir($bare))->toBeTrue();

    $this->travel(59)->minutes();
    DatabaseExport::prune();

    expect(DatabaseExport::find($old->id()))->toBeNull()
        ->and(is_dir($bare))->toBeFalse()
        ->and(DatabaseExport::find($newer->id()))->not->toBeNull();
});

it('finds an export only by an id of 32 letters and digits', function (string $id, bool $found) {
    DatabaseExport::useRoot("{$this->folder}/exports");
    // The folder exists in every case, so only the id decides.
    File::ensureDirectoryExists(DatabaseExport::root());
    File::ensureDirectoryExists(DatabaseExport::root()."/{$id}");

    expect(DatabaseExport::find($id) !== null)->toBe($found);
})->with([
    'valid' => [str_repeat('aZ09', 8), true],
    'empty' => ['', false],
    'the folder above' => ['..', false],
    'a path' => ['../'.str_repeat('a', 32), false],
    'too short' => [str_repeat('a', 31), false],
    'too long' => [str_repeat('a', 33), false],
    'other characters' => [str_repeat('a', 31).'-', false],
]);

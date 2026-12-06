<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The migration that gave every photo one owner album. Undone, the database is
 * back in the shape before it: `album_photo` lists every album a photo is in and
 * photos have no `album_id`, `sort_order` or collections.
 */
function photoOwnershipMigration(): Migration
{
    return require database_path('migrations/2026_12_06_100000_move_photos_into_one_album_and_add_collections.php');
}

/**
 * Undoes that migration and replaces what it wrote to `album_photo` with $links.
 * Needs useFileDatabase(): both ways rebuild `photos` on SQLite.
 *
 * @param  list<array{album_id: int, photo_id: int, sort_order?: int, created_at?: string}>  $links
 */
function downgradeToAlbumPhotoLinks(Migration $migration, array $links): void
{
    $migration->down();

    DB::table('album_photo')->delete();
    DB::table('album_photo')->insert(array_map(fn (array $link): array => $link + ['sort_order' => 0, 'created_at' => '2026-01-01 00:00:00'], $links));
}

/**
 * The state a run of `up()` leaves when it stops after the new columns and some owners were set:
 * `photos.album_id` exists (still optional) and holds $owners (photo id => album id).
 *
 * @param  array<int, int>  $owners
 */
function interruptAfterOwners(Migration $migration, array $owners): void
{
    Schema::withoutForeignKeyConstraints(fn () => (new ReflectionMethod($migration, 'addSchema'))->invoke($migration));

    foreach ($owners as $photo => $album) {
        DB::table('photos')->where('id', $photo)->update(['album_id' => $album]);
    }
}

/**
 * Makes the default connection a copy of the migrated schema in a file: a test runs inside a transaction, and SQLite
 * ignores `PRAGMA foreign_keys = off` there, so a migration that rebuilds `photos` would cascade away its child rows.
 * Undo with restoreTestDatabase(), before the test ends.
 */
function useFileDatabase(): void
{
    static $template = null;

    if ($template === null) {
        $template = sys_get_temp_dir().'/og-schema-'.getmypid().'.sqlite';
        touch($template);
        config(['database.connections.schema' => [...config('database.connections.sqlite'), 'database' => $template]]);
        Artisan::call('migrate', ['--database' => 'schema', '--force' => true]);
        DB::purge('schema');
        register_shutdown_function(fn () => @unlink($template));
    }

    $copy = sys_get_temp_dir().'/og-test-'.Str::lower(Str::random(10)).'.sqlite';
    copy($template, $copy);
    config(['database.connections.file' => [...config('database.connections.sqlite'), 'database' => $copy]]);
    DB::setDefaultConnection('file');
}

/** Back to the in-memory database, and removes the file made by useFileDatabase(). */
function restoreTestDatabase(): void
{
    $path = config('database.connections.file.database');

    DB::purge('file');
    DB::setDefaultConnection('sqlite');
    @unlink($path);
}

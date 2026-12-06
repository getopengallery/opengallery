<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
 * The link tables are made again without foreign keys: SQLite rebuilds `photos`
 * to add `album_id` and to make it required, which with `ON DELETE CASCADE`
 * links would empty them (MySQL, the supported database, alters in place).
 *
 * @param  list<array{album_id: int, photo_id: int, sort_order?: int, created_at?: string}>  $links
 */
function downgradeToAlbumPhotoLinks(Migration $migration, array $links): void
{
    $migration->down();

    Schema::drop('album_photo');
    Schema::create('album_photo', function (Blueprint $table) {
        $table->unsignedBigInteger('album_id');
        $table->unsignedBigInteger('photo_id');
        $table->unsignedInteger('sort_order')->default(0);
        $table->timestamp('created_at')->useCurrent();
        $table->primary(['album_id', 'photo_id']);
    });
    // Made here too, as `change()` on `photos` rebuilds it and would cascade away the links as well.
    Schema::create('collection_photo', function (Blueprint $table) {
        $table->unsignedBigInteger('album_id');
        $table->unsignedBigInteger('photo_id');
        $table->unsignedInteger('sort_order')->default(0);
        $table->timestamp('created_at')->useCurrent();
        $table->primary(['album_id', 'photo_id']);
    });

    DB::table('album_photo')->insert(array_map(fn (array $link): array => $link + ['sort_order' => 0, 'created_at' => '2026-01-01 00:00:00'], $links));
}

/**
 * What `up()` does without its last step, which makes `photos.album_id` required,
 * with $covers (album id => photo id) set once the new columns are there: SQLite
 * rebuilds `photos` for each of those steps and clears every cover on the way, so
 * what the migration does to covers is only visible without them.
 *
 * @param  array<int, int>  $covers
 */
function convertAlbumPhotoLinks(Migration $migration, array $covers = []): void
{
    (new ReflectionMethod($migration, 'addSchema'))->invoke($migration);

    foreach ($covers as $album => $photo) {
        DB::table('albums')->where('id', $album)->update(['cover_photo_id' => $photo]);
    }

    (new ReflectionMethod($migration, 'convert'))->invoke($migration);
}

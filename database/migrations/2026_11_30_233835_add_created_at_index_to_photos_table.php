<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The media library and the photo picker read photos newest first, a page at a
 * time. With this index the database reads them in that order and stops after
 * the page, instead of sorting the whole library for every page. deleted_at
 * comes second, so that counting photos by date needs no table row. It must not
 * come first: almost every photo has it null, and the database would then look
 * up nearly the whole library through the index where reading the table is
 * faster.
 *
 * The index may be there already: MySQL and MariaDB keep it when a later part
 * of the same upgrade fails and the upgrade is run again.
 */
return new class extends Migration
{
    private const COLUMNS = ['created_at', 'deleted_at'];

    public function up(): void
    {
        if (Schema::hasIndex('photos', self::COLUMNS)) {
            return;
        }

        Schema::table('photos', function (Blueprint $table) {
            $table->index(self::COLUMNS);
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('photos', self::COLUMNS)) {
            return;
        }

        Schema::table('photos', function (Blueprint $table) {
            $table->dropIndex(self::COLUMNS);
        });
    }
};

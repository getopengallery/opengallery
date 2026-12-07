<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The order of pages in the admin list and in the theme's page picker,
 * changed by drag and drop. Existing pages start in title order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('members_only')->index();
        });

        DB::table('pages')->orderBy('title')->orderBy('id')->pluck('id')
            ->each(fn (int $id, int $index) => DB::table('pages')->where('id', $id)->update(['sort_order' => $index + 1]));
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};

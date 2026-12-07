<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where and when an album's photos were taken, as the admin writes them down.
 * Themes show them under the title; nothing is worked out from the photos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->string('place')->nullable()->after('description');
            $table->date('starts_on')->nullable()->after('place');
            $table->date('ends_on')->nullable()->after('starts_on');
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn(['place', 'starts_on', 'ends_on']);
        });
    }
};

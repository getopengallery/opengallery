<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The spot of the cover photo an album keeps in view: {photo, x, y} in percent
 * (App\Support\FocusPoint). It names the photo it was set for, so a new cover
 * starts in the middle again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->json('cover_focus')->nullable()->after('cover_photo_id');
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn('cover_focus');
        });
    }
};

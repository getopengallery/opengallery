<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The face tagging plugin's own tables; core tables are not changed.
 * Embeddings (face descriptors) are biometric data: they live only in
 * face_tagging_faces and go with their photo, persona or the plugin's data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('face_tagging_personas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('name', 50);
            // The tag its photos get: the name, with " (2)" etc. when another persona has it.
            $table->string('label', 50);
            $table->string('label_key', 50)->unique();
            $table->timestamps();
        });

        Schema::create('face_tagging_faces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('photo_id')->index()->constrained()->cascadeOnDelete();
            // Cascades, so a persona can never be deleted and leave its embeddings behind.
            $table->foreignId('persona_id')->nullable()->constrained('face_tagging_personas')->cascadeOnDelete();
            // The face's box in pixels of the scanned preview, whose size is kept to crop it.
            $table->unsignedInteger('x');
            $table->unsignedInteger('y');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('image_width');
            $table->unsignedInteger('image_height');
            $table->float('score');
            // Base64 of the normalised descriptor (Plugins\FaceTagging\Embedding); null once dismissed.
            $table->text('embedding')->nullable();
            // Someone put it into its persona; only such faces are compared against, so wrong matches do not spread.
            $table->boolean('confirmed')->default(false);
            // A person took it out of a persona: never assigned automatically again.
            $table->boolean('locked')->default(false);
            $table->boolean('dismissed')->default(false);
            $table->timestamps();
            $table->index(['persona_id', 'dismissed']);
        });

        // Photos that were looked at; a photo with a preview and no row here is waiting.
        Schema::create('face_tagging_scans', function (Blueprint $table) {
            $table->foreignId('photo_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('faces')->default(0);
            $table->string('error', 200)->nullable();
            $table->timestamps();
        });

        // The photo tags this plugin added itself, so it never removes one a person added.
        Schema::create('face_tagging_tag_links', function (Blueprint $table) {
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            $table->foreignId('persona_id')->index()->constrained('face_tagging_personas')->cascadeOnDelete();
            $table->string('tag', 50);
            $table->primary(['photo_id', 'persona_id']);
        });

        Schema::create('face_tagging_audit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('details', 255);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('face_tagging_audit');
        Schema::dropIfExists('face_tagging_tag_links');
        Schema::dropIfExists('face_tagging_scans');
        Schema::dropIfExists('face_tagging_faces');
        Schema::dropIfExists('face_tagging_personas');
    }
};

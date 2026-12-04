<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures and short videos that posts carry.
 *
 * A `media` row is a stored asset — a Pixabay photo downloaded to our own
 * storage (never hot-linked), a news thumbnail, or a member's upload. The
 * same asset can be reused by many posts, so it is deduplicated by source.
 *
 * `post_media` ties assets to a post, in order. It carries the post's
 * network so the same row-level security that isolates posts isolates the
 * media shown with them. The assets themselves hold no private data and are
 * served as public files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 8);                 // image | video
            $table->string('source', 12);              // pixabay | news | upload
            $table->string('source_ref', 190)->nullable();
            $table->string('path');                    // stored file on the public disk
            $table->string('poster_path')->nullable(); // a video's still frame
            $table->unsignedInteger('width')->default(0);
            $table->unsignedInteger('height')->default(0);
            $table->unsignedInteger('duration')->nullable();
            $table->string('alt', 300)->nullable();
            $table->string('credit', 120)->nullable();
            $table->string('credit_url', 300)->nullable();
            $table->timestamps();

            $table->unique(['source', 'source_ref']);
        });

        Schema::create('post_media', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(0);

            $table->primary(['post_id', 'media_id']);
            $table->index(['post_id', 'position']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $rule = '(app_network_scope() IS NULL OR network_id::text = app_network_scope())';
        DB::statement('ALTER TABLE post_media ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE post_media FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY network_isolation ON post_media USING {$rule} WITH CHECK {$rule}");
    }

    public function down(): void
    {
        Schema::dropIfExists('post_media');
        Schema::dropIfExists('media');
    }
};

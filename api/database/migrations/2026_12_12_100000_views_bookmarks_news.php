<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Views and bookmarks on posts, and indexes for the news panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        // How often members of one network have seen a post. One row per
        // network, so a shared post never shows another network's readers.
        Schema::create('post_view_counts', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('views_count')->default(0);
            $table->primary(['post_id', 'network_id']);
        });

        // Posts a member has saved to read again. Private to that member.
        Schema::create('bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'post_id']);
        });

        // The news panel counts the posts and replies about each story.
        Schema::table('posts', function (Blueprint $table) {
            $table->index('event_id');
            $table->index('root_id');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $rules = [
            'post_view_counts' => '(app_network_scope() IS NULL OR network_id::text = app_network_scope())',
            'bookmarks' => '(app_network_scope() IS NULL OR (EXISTS (SELECT 1 FROM users u WHERE u.id = bookmarks.user_id) AND EXISTS (SELECT 1 FROM posts p WHERE p.id = bookmarks.post_id)))',
        ];

        foreach ($rules as $table => $rule) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("DROP POLICY IF EXISTS network_isolation ON {$table}");
            DB::statement("CREATE POLICY network_isolation ON {$table} USING {$rule} WITH CHECK {$rule}");
        }
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['event_id']);
            $table->dropIndex(['root_id']);
        });

        Schema::dropIfExists('bookmarks');
        Schema::dropIfExists('post_view_counts');
    }
};

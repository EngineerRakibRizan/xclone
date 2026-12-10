<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a business needs to run its own network:
 *  - an official account that its staff post and answer messages as
 *  - a pinned announcement
 *  - reports from members, for moderation
 *  - a marker of what each member of staff has already seen
 *  - a hidden staff account, used when the platform owner steps into a
 *    network's dashboard
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The business's own account. One per network.
            $table->boolean('is_official')->default(false);
            // Never listed, suggested, counted or searchable: the platform owner's way in.
            $table->boolean('is_hidden')->default(false);
            // Staff only: activity up to this moment has been seen.
            $table->timestamp('staff_seen_at')->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX users_one_official_per_network ON users (network_id) WHERE is_official');

        Schema::table('networks', function (Blueprint $table) {
            $table->foreignId('pinned_post_id')->nullable()->constrained('posts')->nullOnDelete();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            // spam, abuse, scam, wrong, other
            $table->string('reason', 12);
            $table->string('note', 500)->nullable();
            // open, removed (the post was taken down), dismissed
            $table->string('status', 10)->default('open');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            // One report per member per post.
            $table->unique(['post_id', 'reporter_id']);
            $table->index(['network_id', 'status', 'id']);
        });

        // A business sees its own reports and nobody else's.
        $rule = "(app_network_scope() IS NULL OR network_id::text = app_network_scope())";
        DB::statement('ALTER TABLE reports ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE reports FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY network_isolation ON reports USING {$rule} WITH CHECK {$rule}");
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::table('networks', fn (Blueprint $table) => $table->dropConstrainedForeignId('pinned_post_id'));
        DB::statement('DROP INDEX IF EXISTS users_one_official_per_network');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['is_official', 'is_hidden', 'staff_seen_at']));
    }
};

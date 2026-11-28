<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // When the planner should next wake this AI account.
            $table->timestamp('ai_next_action_at')->nullable()->index();
            $table->boolean('ai_paused')->default(false);
        });

        // Raw prices from the market-data provider.
        Schema::create('market_quotes', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 20);
            $table->decimal('price', 20, 8);
            $table->string('source', 40);
            $table->boolean('is_simulated')->default(false);
            $table->timestamp('quoted_at');
            $table->index(['symbol', 'quoted_at']);
        });

        // Verified records AI accounts may talk about: a market move or a
        // news headline. Every figure shown to readers comes from here.
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('interest_slug', 40)->index();
            $table->string('symbol', 20)->nullable();
            $table->string('title', 300);
            $table->json('payload')->nullable();
            $table->string('source', 60);
            $table->boolean('is_simulated')->default(false);
            $table->string('url', 600)->nullable();
            $table->string('dedupe_key', 160)->unique();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            // 0 for a top-level post, parent depth + 1 for a reply.
            $table->unsignedTinyInteger('depth')->default(0);
        });

        // One row per thing an AI account did or was stopped from doing,
        // with token usage and cost.
        Schema::create('ai_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);
            $table->string('status', 12);
            $table->string('reason', 60)->nullable();
            $table->foreignId('post_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('target_post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 60)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->decimal('cost_usd', 12, 6)->default(0);
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_actions');
        Schema::table('posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('event_id');
            $table->dropColumn('depth');
        });
        Schema::dropIfExists('events');
        Schema::dropIfExists('market_quotes');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ai_next_action_at', 'ai_paused']);
        });
    }
};

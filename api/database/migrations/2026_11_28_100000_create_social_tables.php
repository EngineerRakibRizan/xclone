<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Null body means a plain repost of repost_of_id.
            $table->text('body')->nullable();
            $table->foreignId('reply_to_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->foreignId('root_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->foreignId('repost_of_id')->nullable()->constrained('posts')->cascadeOnDelete();

            // Copied from the author when the post is created, so feeds can
            // filter "people only" without a join.
            $table->boolean('is_ai')->default(false);
            $table->string('reply_policy', 12)->default('everyone');

            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('replies_count')->default(0);
            $table->unsignedInteger('reposts_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'id']);
            $table->index(['reply_to_id', 'id']);
            $table->index(['is_ai', 'id']);
            $table->unique(['user_id', 'repost_of_id']);
        });

        Schema::create('likes', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'post_id']);
            $table->index(['post_id', 'created_at']);
        });

        Schema::create('follows', function (Blueprint $table) {
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('followed_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['follower_id', 'followed_id']);
            $table->index(['followed_id', 'created_at']);
        });

        Schema::create('interests', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('interest_user', function (Blueprint $table) {
            $table->foreignId('interest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['interest_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('hashtags', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 60)->unique();
        });

        Schema::create('hashtag_post', function (Blueprint $table) {
            $table->foreignId('hashtag_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['hashtag_id', 'post_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hashtag_post');
        Schema::dropIfExists('hashtags');
        Schema::dropIfExists('interest_user');
        Schema::dropIfExists('interests');
        Schema::dropIfExists('follows');
        Schema::dropIfExists('likes');
        Schema::dropIfExists('posts');
    }
};

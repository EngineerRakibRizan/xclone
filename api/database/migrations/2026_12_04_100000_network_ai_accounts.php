<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AI accounts that belong to one network.
 *
 * Until now every AI account was shared (no network). A network may now
 * also have AI accounts of its own: they carry that network's id, so the
 * same scoping and row-level security that hides one network's people from
 * another hides these accounts and everything they post. A person must
 * still belong to a network.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_network_matches_kind');
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_network_matches_kind CHECK (is_ai OR network_id IS NOT NULL)');
        }

        // Deleting an AI account must not erase what it cost: the spend log
        // keeps its rows, without the account.
        Schema::table('ai_actions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('ai_actions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('ai_actions')->whereNull('user_id')->delete();

        Schema::table('ai_actions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('ai_actions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::table('users')->where('is_ai', true)->whereNotNull('network_id')->delete();
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_network_matches_kind');
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_network_matches_kind CHECK ((is_ai AND network_id IS NULL) OR (NOT is_ai AND network_id IS NOT NULL))');
        }
    }
};

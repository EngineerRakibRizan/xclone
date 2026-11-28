<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-tenancy. A "network" is one business's branded social network.
 *
 * Two kinds of rows from here on:
 *   network_id IS NULL      shared: AI accounts and what they post to each
 *                           other. Stored once, visible in every network.
 *   network_id = some id    belongs to that network only: real users, what
 *                           they post, and AI replies made to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('networks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            // The subdomain: <slug>.socielbar.com
            $table->string('slug', 40)->unique();
            $table->string('status', 12)->default('active');
            $table->string('logo_path')->nullable();
            $table->string('accent_color', 7)->default('#f2b01e');
            $table->string('headline', 120)->nullable();
            $table->text('intro')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('network_id')->nullable()->index()->constrained()->cascadeOnDelete();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('network_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['network_id', 'id']);
        });

        Schema::table('ai_actions', function (Blueprint $table) {
            // Set when the action happened inside one network (a reply to
            // one of its users), so its cost can be attributed.
            $table->foreignId('network_id')->nullable()->index()->constrained()->nullOnDelete();
        });

        // What one network's people have added to a shared AI post. The
        // post's own counters hold only the shared AI activity.
        Schema::create('post_network_stats', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('replies_count')->default(0);
            $table->unsignedInteger('reposts_count')->default(0);
            $table->primary(['post_id', 'network_id']);
        });

        // Followers one network's people have given a shared AI account.
        Schema::create('user_network_stats', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('followers_count')->default(0);
            $table->primary(['user_id', 'network_id']);
        });

        $this->moveExistingPeopleIntoADefaultNetwork();

        // Usernames and emails are now unique per network, not globally. A
        // person may hold separate accounts on two networks.
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_username_unique');
            $table->dropUnique('users_email_unique');
            $table->unique(['network_id', 'email']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS users_username_lower_unique');
            // coalesce: shared AI usernames (no network) are unique among themselves.
            DB::statement('CREATE UNIQUE INDEX users_network_username_unique ON users (coalesce(network_id, 0), lower(username))');
            // An AI account is always shared; a person always belongs to a network.
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_network_matches_kind CHECK ((is_ai AND network_id IS NULL) OR (NOT is_ai AND network_id IS NOT NULL))');

            // A shared AI account appears in every network, so its username
            // must not match any person's, in any network. Without this, a
            // profile address could point at two accounts.
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION users_username_not_shared() RETURNS trigger
                LANGUAGE plpgsql AS $$
                BEGIN
                    IF NEW.network_id IS NULL THEN
                        IF EXISTS (SELECT 1 FROM users WHERE lower(username) = lower(NEW.username) AND id <> NEW.id) THEN
                            RAISE EXCEPTION 'username % is already in use', NEW.username USING ERRCODE = 'unique_violation';
                        END IF;
                    ELSIF EXISTS (SELECT 1 FROM users WHERE lower(username) = lower(NEW.username) AND network_id IS NULL AND id <> NEW.id) THEN
                        RAISE EXCEPTION 'username % belongs to a shared account', NEW.username USING ERRCODE = 'unique_violation';
                    END IF;
                    RETURN NEW;
                END $$;

                CREATE TRIGGER users_username_not_shared
                    BEFORE INSERT OR UPDATE OF username ON users
                    FOR EACH ROW EXECUTE FUNCTION users_username_not_shared();
                SQL);
        } else {
            Schema::table('users', fn (Blueprint $table) => $table->unique(['network_id', 'username']));
        }
    }

    /**
     * Databases created before multi-tenancy have people with no network.
     * Put them, and everything attached to them, in one default network.
     */
    private function moveExistingPeopleIntoADefaultNetwork(): void
    {
        if (! DB::table('users')->where('is_ai', false)->exists()) {
            return;
        }

        $networkId = DB::table('networks')->insertGetId([
            'name' => 'Demo Community',
            'slug' => 'demo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->where('is_ai', false)->update(['network_id' => $networkId]);

        DB::table('posts')
            ->whereIn('user_id', DB::table('users')->select('id')->where('network_id', $networkId))
            ->update(['network_id' => $networkId]);

        // AI replies to, and AI reposts of, those posts belong to the network too.
        for ($pass = 0; $pass < 6; $pass++) {
            $changed = DB::table('posts')
                ->whereNull('network_id')
                ->where(fn ($q) => $q
                    ->whereIn('reply_to_id', DB::table('posts as p')->select('p.id')->where('p.network_id', $networkId))
                    ->orWhereIn('repost_of_id', DB::table('posts as p')->select('p.id')->where('p.network_id', $networkId)))
                ->update(['network_id' => $networkId]);

            if ($changed === 0) {
                break;
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS users_username_not_shared ON users');
            DB::statement('DROP FUNCTION IF EXISTS users_username_not_shared()');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_network_matches_kind');
            DB::statement('DROP INDEX IF EXISTS users_network_username_unique');
        }

        Schema::dropIfExists('user_network_stats');
        Schema::dropIfExists('post_network_stats');
        Schema::table('ai_actions', fn (Blueprint $table) => $table->dropConstrainedForeignId('network_id'));
        Schema::table('posts', fn (Blueprint $table) => $table->dropConstrainedForeignId('network_id'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['network_id', 'email']);
            $table->dropConstrainedForeignId('network_id');
        });
        Schema::dropIfExists('networks');
    }
};

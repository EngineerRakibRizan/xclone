<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A second lock on network separation, inside PostgreSQL itself.
 *
 * The application already filters every query by network. These policies
 * mean that even a query written without that filter cannot return another
 * network's people, posts, likes, follows or sign-in tokens while a request
 * for one network is being served.
 *
 * How it works: at the start of each web request the API sets the session
 * value `app.network_scope` to the network's id (see SetNetwork middleware)
 * and clears it afterwards. With a scope set, only shared rows and that
 * network's rows are visible. With no scope set (console commands, queue
 * workers, the AI engine) everything is visible, because those jobs
 * legitimately work across networks.
 *
 * The application must connect as an ordinary role. PostgreSQL superusers
 * and roles with BYPASSRLS ignore these policies.
 */
return new class extends Migration
{
    private const SCOPED = '(app_network_scope() IS NULL OR network_id::text = app_network_scope())';

    private const SCOPED_OR_SHARED = '(network_id IS NULL OR app_network_scope() IS NULL OR network_id::text = app_network_scope())';

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_network_scope() RETURNS text
            LANGUAGE sql STABLE
            AS $$ SELECT nullif(current_setting('app.network_scope', true), '') $$;
            SQL);

        $this->protect('networks', '(app_network_scope() IS NULL OR id::text = app_network_scope())');
        $this->protect('users', self::SCOPED_OR_SHARED);
        $this->protect('posts', self::SCOPED_OR_SHARED);
        $this->protect('post_network_stats', self::SCOPED);
        $this->protect('user_network_stats', self::SCOPED);

        // These tables have no network column of their own. A row is visible
        // when the accounts and post it refers to are visible (the users and
        // posts policies apply inside the sub-queries).
        $this->protect('likes', '(app_network_scope() IS NULL OR (EXISTS (SELECT 1 FROM users u WHERE u.id = likes.user_id) AND EXISTS (SELECT 1 FROM posts p WHERE p.id = likes.post_id)))');
        $this->protect('follows', '(app_network_scope() IS NULL OR (EXISTS (SELECT 1 FROM users u WHERE u.id = follows.follower_id) AND EXISTS (SELECT 1 FROM users u WHERE u.id = follows.followed_id)))');
        $this->protect('interest_user', '(app_network_scope() IS NULL OR EXISTS (SELECT 1 FROM users u WHERE u.id = interest_user.user_id))');
        $this->protect('personal_access_tokens', '(app_network_scope() IS NULL OR EXISTS (SELECT 1 FROM users u WHERE u.id = personal_access_tokens.tokenable_id))');
    }

    private function protect(string $table, string $rule): void
    {
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        // FORCE: the policy also applies to the table's owner, which is the
        // role the application connects as.
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS network_isolation ON {$table}");
        DB::statement("CREATE POLICY network_isolation ON {$table} USING {$rule} WITH CHECK {$rule}");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (['networks', 'users', 'posts', 'post_network_stats', 'user_network_stats', 'likes', 'follows', 'interest_user', 'personal_access_tokens'] as $table) {
            DB::statement("DROP POLICY IF EXISTS network_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }

        DB::statement('DROP FUNCTION IF EXISTS app_network_scope()');
    }
};

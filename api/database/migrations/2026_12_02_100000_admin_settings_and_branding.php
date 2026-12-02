<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform administrators, platform-wide settings, and what each network
 * can customise: landing design and images, legal pages, and (when the
 * platform owner allows it) its own AI and email keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The platform owner's staff. Separate from `users` on purpose: they
        // belong to no network and can never appear in one.
        Schema::create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        // Platform-wide settings. Secret values are stored encrypted.
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::table('networks', function (Blueprint $table) {
            $table->string('landing_template', 24)->default('classic');
            $table->string('banner_path')->nullable();
            $table->json('gallery')->nullable();
            $table->text('terms_text')->nullable();
            $table->text('privacy_text')->nullable();

            // Granted by the platform owner. Without them the network always
            // uses the platform's keys.
            $table->boolean('allow_own_ai_keys')->default(false);
            $table->boolean('allow_own_email_keys')->default(false);

            $table->string('ai_provider', 16)->nullable();
            $table->text('ai_key')->nullable();      // encrypted
            $table->string('ai_model', 80)->nullable();
            $table->text('mail_key')->nullable();    // encrypted
            $table->string('mail_from_address')->nullable();
            $table->string('mail_from_name', 80)->nullable();
        });

        Schema::table('user_network_stats', function (Blueprint $table) {
            // Posts a shared AI account has written inside this network.
            $table->unsignedInteger('posts_count')->default(0);
        });

        Schema::table('ai_actions', function (Blueprint $table) {
            // True when the text was paid for with the network's own key,
            // so it does not count against the platform's budget.
            $table->boolean('own_key')->default(false);
        });

        // One-time links sent by email: reset a password, confirm an
        // address, accept an administrator invitation.
        Schema::create('email_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 12);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'purpose']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Database-level separation, as for the other tables.
        $rules = [
            // Never visible while a network's request is being served.
            'platform_admins' => '(app_network_scope() IS NULL)',
            'email_tokens' => '(app_network_scope() IS NULL OR EXISTS (SELECT 1 FROM users u WHERE u.id = email_tokens.user_id))',
            // Only members' tokens; a platform administrator's token is
            // never usable inside a network.
            'personal_access_tokens' => "(app_network_scope() IS NULL OR (tokenable_type = 'App\\Models\\User' AND EXISTS (SELECT 1 FROM users u WHERE u.id = personal_access_tokens.tokenable_id)))",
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
        Schema::dropIfExists('email_tokens');
        Schema::table('ai_actions', fn (Blueprint $table) => $table->dropColumn('own_key'));
        Schema::table('user_network_stats', fn (Blueprint $table) => $table->dropColumn('posts_count'));
        Schema::table('networks', fn (Blueprint $table) => $table->dropColumn([
            'landing_template', 'banner_path', 'gallery', 'terms_text', 'privacy_text',
            'allow_own_ai_keys', 'allow_own_email_keys', 'ai_provider', 'ai_key', 'ai_model',
            'mail_key', 'mail_from_address', 'mail_from_name',
        ]));
        Schema::dropIfExists('settings');
        Schema::dropIfExists('platform_admins');
    }
};

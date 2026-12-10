<?php

namespace App\Console\Commands;

use App\Platform\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Throwable;

#[Signature('system:check')]
#[Description('Check that this installation is set up safely before real users arrive')]
class SystemCheck extends Command
{
    private int $problems = 0;

    public function handle(Settings $settings): int
    {
        $production = app()->environment('production');

        $this->line('Sociel Bar installation check');
        $this->newLine();

        // --- Things that must be right -------------------------------------
        $this->check('App key is set', (bool) config('app.key'));
        $this->check('Debug mode is off', ! config('app.debug') || ! $production, 'Set APP_DEBUG=false. Debug pages can reveal settings.');
        $this->check('Root domain is set', (bool) config('xclone.root_domain'));

        try {
            $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');
            $this->check(
                'Database role cannot bypass network separation',
                ! $role->rolsuper && ! $role->rolbypassrls,
                'The app is connected as a superuser (or BYPASSRLS) role. Row-level security is ignored for such roles. Connect as an ordinary role that owns the tables.',
            );

            $unprotected = collect(['users', 'posts', 'likes', 'follows', 'networks', 'personal_access_tokens', 'email_tokens', 'platform_admins', 'post_network_stats', 'user_network_stats', 'post_view_counts', 'bookmarks'])
                ->reject(fn (string $table) => (bool) (DB::selectOne('select relrowsecurity and relforcerowsecurity as on from pg_class where relname = ?', [$table])?->on ?? false));
            $this->check('Row-level security is on for every protected table', $unprotected->isEmpty(), 'Missing on: '.$unprotected->implode(', ').'. Run the migrations.');
        } catch (Throwable $e) {
            $this->check('Database is reachable', false, $e->getMessage());
        }

        try {
            Redis::connection()->ping();
            $this->check('Redis is reachable (queue and cache)', true);
        } catch (Throwable $e) {
            $this->check('Redis is reachable (queue and cache)', false, $e->getMessage());
        }

        try {
            Storage::disk('public')->put('.write-test', 'ok');
            Storage::disk('public')->delete('.write-test');
            $this->check('Uploads folder is writable', true);
        } catch (Throwable $e) {
            $this->check('Uploads folder is writable', false, $e->getMessage());
        }

        // --- Things worth knowing -------------------------------------------
        $this->newLine();
        $provider = (string) $settings->get('ai.provider');

        $this->note('AI engine', app(Settings::class)->engineEnabled() ? 'on' : 'off (switch it on in the dashboard)');
        $this->note('AI text provider', $provider === 'template'
            ? 'built-in phrases (no provider key in use)'
            : $provider.($settings->has("ai.{$provider}.key") ? ', key saved' : ', NO KEY: AI text will fail'));
        $this->note('Daily AI budget', '$'.number_format((float) $settings->get('ai.daily_budget_usd'), 2));
        $this->note('Email', $settings->has('mail.resend_key') ? 'Resend key saved, sender '.$settings->get('mail.from_address') : 'no Resend key: emails are only written to the log');
        $this->note('Market data', (string) app(Settings::class)->get('ai.market.driver'));
        $this->note('News', (string) app(Settings::class)->get('ai.news.driver'));
        $this->note('Platform administrators', (string) DB::table('platform_admins')->count());
        $this->note('Networks', (string) DB::table('networks')->count());
        $this->note('AI accounts', (string) DB::table('users')->where('is_ai', true)->count());

        $this->newLine();

        if ($this->problems > 0) {
            $this->error("{$this->problems} problem(s) need fixing before real users arrive.");

            return self::FAILURE;
        }

        $this->info('No problems found.');

        return self::SUCCESS;
    }

    private function check(string $label, bool $ok, string $fix = ''): void
    {
        if ($ok) {
            $this->line("  <info>ok</info>      {$label}");

            return;
        }

        $this->problems++;
        $this->line("  <error>PROBLEM</error> {$label}");

        if ($fix !== '') {
            $this->line("          {$fix}");
        }
    }

    private function note(string $label, string $value): void
    {
        $this->line('  '.str_pad($label, 26).$value);
    }
}

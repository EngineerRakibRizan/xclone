<?php

namespace Tests\Feature;

use App\Models\Network;
use App\Models\PlatformAdmin;
use App\Models\Post;
use App\Models\User;
use App\Platform\Settings;
use App\Social\PostPublisher;
use App\Tenancy\CurrentNetwork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The platform owner's dashboard, and each network's own admin panel.
 */
class AdminTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    private Network $acme;

    private User $acmeAdmin;

    private User $acmeMember;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);
        $this->acme = Network::factory()->create(['name' => 'Acme Trading', 'slug' => 'acme']);
        $this->acmeAdmin = User::factory()->in($this->acme)->create(['username' => 'acme_admin', 'email' => 'admin@acme.example']);
        $this->acmeAdmin->forceFill(['role' => 'network_admin'])->save();
        $this->acmeMember = User::factory()->in($this->acme)->create(['username' => 'acme_member']);
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    private function as(User $user, ?Network $network = null): static
    {
        $this->app['auth']->forgetGuards();

        return $this->onNetwork($network ?? $this->acme)->withToken($user->createToken('web')->plainTextToken);
    }

    // --- Who gets in ---------------------------------------------------------

    public function test_only_platform_administrators_reach_the_dashboard(): void
    {
        $this->postJson('/api/admin/v1/auth/login', ['email' => 'owner@socielbar.com', 'password' => 'wrong'])->assertUnprocessable();
        $token = $this->postJson('/api/admin/v1/auth/login', ['email' => 'Owner@socielbar.com', 'password' => 'a-long-dashboard-password'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/admin/v1/me')->assertOk()->assertJsonPath('data.email', 'owner@socielbar.com');

        // No token, a member's token, and a network administrator's token are all refused.
        $this->app['auth']->forgetGuards();
        $this->withToken('')->getJson('/api/admin/v1/networks')->assertUnauthorized();

        foreach ([$this->acmeMember, $this->acmeAdmin] as $user) {
            $this->app['auth']->forgetGuards();
            $this->withToken($user->createToken('web')->plainTextToken)->getJson('/api/admin/v1/networks')->assertUnauthorized();
            $this->withToken($user->createToken('web')->plainTextToken)->putJson('/api/admin/v1/settings', ['ai' => ['provider' => 'template']])->assertUnauthorized();
        }

        // A member's network login never works on the dashboard.
        $this->postJson('/api/admin/v1/auth/login', ['email' => 'admin@acme.example', 'password' => 'password'])->assertUnprocessable();
    }

    public function test_a_dashboard_token_is_not_a_member_of_any_network(): void
    {
        $this->asOwner()->onNetwork($this->acme)->getJson('/api/v1/me')->assertUnauthorized();
        $this->asOwner()->onNetwork($this->acme)->getJson('/api/v1/feed')->assertUnauthorized();
        $this->asOwner()->onNetwork($this->acme)->postJson('/api/v1/posts', ['body' => 'Hello'])->assertUnauthorized();
        $this->asOwner()->onNetwork($this->acme)->getJson('/api/v1/manage/members')->assertUnauthorized();

        // Inside a network's request the database hides administrators and their tokens.
        $seen = app(CurrentNetwork::class)->run($this->acme, fn () => [
            DB::table('platform_admins')->count(),
            DB::table('personal_access_tokens')->where('tokenable_type', PlatformAdmin::class)->count(),
        ]);
        $this->assertSame([0, 0], $seen);
    }

    public function test_the_admin_create_command(): void
    {
        $this->artisan('admin:create', ['email' => 'second@socielbar.com', '--name' => 'Second'])
            ->expectsOutputToContain('Password:')->assertSuccessful();
        $this->artisan('admin:create', ['email' => 'second@socielbar.com'])->assertFailed();
        $this->artisan('admin:create', ['email' => 'third@socielbar.com', '--password' => 'short'])->assertFailed();

        $this->assertSame(2, PlatformAdmin::query()->count());
    }

    public function test_the_installation_check_passes_on_a_correct_setup_and_fails_on_a_bad_one(): void
    {
        $this->artisan('system:check')
            ->expectsOutputToContain('Database role cannot bypass network separation')
            ->expectsOutputToContain('No problems found.')
            ->assertSuccessful();

        // Debug mode left on in production is reported as a problem.
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.debug' => true]);

        $this->artisan('system:check')->expectsOutputToContain('Debug mode is off')->assertFailed();
    }

    // --- Networks --------------------------------------------------------------

    public function test_the_owner_creates_a_network_from_a_name_and_a_logo(): void
    {
        $response = $this->asOwner()->post('/api/admin/v1/networks', [
            'name' => 'XYZ Trading',
            'landing_template' => 'terminal',
            'admin_email' => 'boss@xyz.example',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ], ['Accept' => 'application/json'])->assertCreated();

        $response->assertJsonPath('data.slug', 'xyztrading')
            ->assertJsonPath('data.landing_template', 'terminal')
            ->assertJsonPath('data.administrators.0.email', 'boss@xyz.example')
            ->assertJsonPath('admin_invited', true);
        $this->assertNotNull($response->json('data.logo_url'));

        $this->asOwner()->getJson('/api/admin/v1/networks?q=xyz')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.people_count', 1);

        // Bad input creates nothing.
        $this->asOwner()->postJson('/api/admin/v1/networks', ['name' => 'Fine', 'slug' => 'api'])->assertUnprocessable();
        $this->asOwner()->postJson('/api/admin/v1/networks', ['name' => 'Fine', 'landing_template' => 'nope'])->assertUnprocessable();
        $this->asOwner()->post('/api/admin/v1/networks', ['name' => 'Fine', 'logo' => UploadedFile::fake()->create('x.svg', 4, 'image/svg+xml')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame(3, Network::query()->count());
    }

    public function test_the_owner_edits_suspends_and_reactivates_a_network(): void
    {
        $id = $this->acme->id;

        $this->asOwner()->patchJson("/api/admin/v1/networks/{$id}", [
            'name' => 'Acme Global', 'accent_color' => '#0B8F62', 'landing_template' => 'editorial', 'headline' => 'Trade talk, all day',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Acme Global')
            ->assertJsonPath('data.accent_color', '#0b8f62')
            ->assertJsonPath('data.content.headline', 'Trade talk, all day');

        $this->asOwner()->patchJson("/api/admin/v1/networks/{$id}", ['accent_color' => 'red;}body{display:none'])->assertUnprocessable();

        $this->asOwner()->postJson("/api/admin/v1/networks/{$id}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->as($this->acmeMember)->getJson('/api/v1/feed')->assertForbidden();

        $this->asOwner()->postJson("/api/admin/v1/networks/{$id}/reactivate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->as($this->acmeMember)->getJson('/api/v1/feed')->assertOk();

        $this->asOwner()->postJson("/api/admin/v1/networks/{$id}/administrators", ['email' => 'second@acme.example'])->assertCreated()
            ->assertJsonCount(2, 'data.administrators');
        $this->asOwner()->postJson("/api/admin/v1/networks/{$id}/administrators", ['email' => 'second@acme.example'])->assertUnprocessable();
    }

    public function test_the_overview_never_adds_people_and_ai_accounts_together(): void
    {
        User::factory()->ai()->count(3)->create();

        $this->asOwner()->getJson('/api/admin/v1/overview')->assertOk()
            ->assertJsonPath('data.networks.total', 2)
            ->assertJsonPath('data.people', 2)
            ->assertJsonPath('data.ai_accounts', 3)
            // The chart keeps them apart too: one bar per day for each.
            ->assertJsonCount(14, 'data.daily')
            ->assertJsonPath('data.daily.13.joined', 2)
            ->assertJsonPath('data.setup.ai_accounts', true)
            ->assertJsonPath('data.setup.ai_provider', false);
    }

    public function test_a_network_dashboard_shows_only_its_own_activity(): void
    {
        // The member's post below would otherwise get its first profile reply
        // at once: the test queue runs jobs straight away.
        Queue::fake();
        $shared = User::factory()->ai()->create();
        app(PostPublisher::class)->publish($shared, 'Shared AI post, seen by every network.');
        $this->as($this->acmeMember)->postJson('/api/v1/posts', ['body' => 'First post from an Acme member.'])->assertCreated();

        $data = $this->as($this->acmeAdmin)->getJson('/api/v1/manage/overview')->assertOk()
            ->assertJsonCount(14, 'data.daily')
            ->assertJsonPath('data.daily.13.joined', 2)
            ->assertJsonPath('data.daily.13.posts', 1)
            ->assertJsonPath('data.daily.13.ai_replies', 0)
            ->assertJsonPath('data.ai.accounts', 1)
            ->assertJsonPath('data.ai.shared_posts_24h', 1)
            ->assertJsonPath('data.setup.logo', false)
            ->assertJsonPath('data.setup.members', true)
            ->json('data');

        // Members and posts of this network only; the shared AI post is not a member's post.
        $this->assertCount(2, $data['recent_members']);
        $this->assertCount(1, $data['recent_posts']);
        $this->assertSame('First post from an Acme member.', $data['recent_posts'][0]['body']);
    }

    public function test_a_logo_keeps_its_shape(): void
    {
        $this->as($this->acmeAdmin)->post('/api/v1/manage/network/images/logo', ['image' => UploadedFile::fake()->image('wordmark.png', 600, 150)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.logo_ratio', 4);

        $this->as($this->acmeMember)->getJson('/api/v1/network')->assertOk()->assertJsonPath('data.logo_ratio', 4);

        $this->as($this->acmeAdmin)->deleteJson('/api/v1/manage/network/images/logo')->assertOk()->assertJsonPath('data.logo_ratio', null);
    }

    public function test_a_white_logo_gets_a_dark_plate_which_the_administrator_can_change(): void
    {
        // White lettering on a see-through background: unreadable on a white page.
        $image = imagecreatetruecolor(400, 100);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 20, 30, 380, 70, imagecolorallocatealpha($image, 255, 255, 255, 0));
        $path = tempnam(sys_get_temp_dir(), 'logo').'.png';
        imagepng($image, $path);

        $upload = fn (UploadedFile $file) => $this->as($this->acmeAdmin)
            ->post('/api/v1/manage/network/images/logo', ['image' => $file], ['Accept' => 'application/json']);

        $upload(new UploadedFile($path, 'white.png', 'image/png', null, true))->assertOk()->assertJsonPath('data.logo_plate', 'dark');

        $this->as($this->acmeAdmin)->patchJson('/api/v1/manage/network', ['logo_plate' => 'none'])->assertOk()->assertJsonPath('data.logo_plate', 'none');
        $this->as($this->acmeAdmin)->patchJson('/api/v1/manage/network', ['logo_plate' => 'purple'])->assertUnprocessable();

        // A logo with its own solid background needs no plate.
        $upload(UploadedFile::fake()->image('solid.png', 300, 300))->assertOk()->assertJsonPath('data.logo_plate', 'none');
    }

    // --- Platform settings -----------------------------------------------------

    public function test_the_owner_sets_the_provider_and_keys_and_never_sees_a_key_again(): void
    {
        $response = $this->asOwner()->putJson('/api/admin/v1/settings', [
            'ai' => [
                'provider' => 'openai',
                'daily_budget_usd' => 12.5,
                'openai' => ['key' => 'sk-live-abcdefgh1234', 'model' => 'gpt-6-luna', 'price_input' => 0.07, 'price_output' => 0.3],
            ],
            'mail' => ['resend_key' => 're_live_zyxw9876', 'from_address' => 'no-reply@mail.socielbar.com', 'from_name' => 'Sociel Bar'],
        ])->assertOk();

        $response->assertJsonPath('data.ai.provider', 'openai')
            ->assertJsonPath('data.ai.daily_budget_usd', 12.5)
            ->assertJsonPath('data.ai.providers.openai.key_set', true)
            ->assertJsonPath('data.ai.providers.openai.key_hint', '…1234')
            ->assertJsonPath('data.ai.providers.openai.price_input', 0.07)
            ->assertJsonPath('data.ai.providers.anthropic.key_set', false)
            ->assertJsonPath('data.mail.key_hint', '…9876');

        $this->assertStringNotContainsString('sk-live', $response->getContent());
        $this->assertStringNotContainsString('re_live', $response->getContent());
        $this->assertSame('sk-live-abcdefgh1234', app(Settings::class)->get('ai.openai.key'));

        // Saving other fields leaves the key alone; an empty string removes it.
        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['openai' => ['model' => 'gpt-6.1-terra']]])
            ->assertJsonPath('data.ai.providers.openai.key_set', true)->assertJsonPath('data.ai.providers.openai.model', 'gpt-6.1-terra');
        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['openai' => ['key' => '']]])
            ->assertJsonPath('data.ai.providers.openai.key_set', false);

        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['provider' => 'skynet']])->assertUnprocessable();
        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['openai' => ['model' => 'bad model; rm -rf']]])->assertUnprocessable();
    }

    public function test_the_owner_can_test_a_provider_and_the_email_key(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::sequence()
                ->push(['status' => 'completed', 'model' => 'gpt-6-luna', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Working.']]]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 2]])
                ->push(['error' => ['message' => 'Incorrect API key provided']], 401),
            'api.resend.com/*' => Http::sequence()->push(['id' => 'em_9'])->push(['message' => 'The domain is not verified'], 403),
        ]);

        $this->asOwner()->postJson('/api/admin/v1/settings/test-ai', ['provider' => 'openai', 'key' => 'sk-good'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('text', 'Working.');
        $this->asOwner()->postJson('/api/admin/v1/settings/test-ai', ['provider' => 'openai', 'key' => 'sk-bad'])
            ->assertUnprocessable()->assertJsonPath('ok', false)->assertJsonPath('message', 'OpenAI returned HTTP 401: Incorrect API key provided');

        $this->asOwner()->postJson('/api/admin/v1/settings/test-email', ['to' => 'me@example.com'])->assertUnprocessable(); // nothing saved yet
        app(Settings::class)->set('mail.resend_key', 're_x');
        app(Settings::class)->set('mail.from_address', 'no-reply@mail.socielbar.com');
        $this->asOwner()->postJson('/api/admin/v1/settings/test-email', ['to' => 'me@example.com'])->assertOk()->assertJsonPath('id', 'em_9');
        $this->asOwner()->postJson('/api/admin/v1/settings/test-email', ['to' => 'me@example.com'])
            ->assertUnprocessable()->assertJsonPath('message', 'Resend returned HTTP 403: The domain is not verified');
    }

    // --- A network's own administrator ------------------------------------------

    public function test_only_a_networks_own_administrators_reach_its_admin_panel(): void
    {
        $this->as($this->acmeAdmin)->getJson('/api/v1/manage/overview')->assertOk()->assertJsonPath('data.people', 2);
        $this->as($this->acmeMember)->getJson('/api/v1/manage/overview')->assertForbidden();
        $this->as($this->acmeMember)->patchJson('/api/v1/manage/network', ['headline' => 'Hijacked'])->assertForbidden();

        // An administrator of one network is nobody in another.
        $this->as($this->acmeAdmin, $this->network)->getJson('/api/v1/manage/overview')->assertUnauthorized();
    }

    public function test_a_network_administrator_edits_the_landing_page(): void
    {
        $this->as($this->acmeAdmin)->patchJson('/api/v1/manage/network', [
            'landing_template' => 'aurora', 'headline' => 'Where Acme clients talk', 'intro' => 'Markets, all day.',
            'accent_color' => '#7C3AED', 'terms_text' => "Our own terms.\n\nSecond paragraph.",
            'name' => 'Renamed', 'slug' => 'stolen', 'allow_own_ai_keys' => true, // not theirs to change
        ])->assertOk()->assertJsonPath('data.landing_template', 'aurora')->assertJsonPath('data.name', 'Acme Trading');

        $this->acme->refresh();
        $this->assertSame('acme', $this->acme->slug);
        $this->assertFalse($this->acme->allow_own_ai_keys);

        $this->as($this->acmeAdmin)->patchJson('/api/v1/manage/network', ['landing_template' => 'made-up'])->assertUnprocessable();

        // Images: a banner, a gallery with a limit, and no SVG.
        $upload = fn (string $kind, UploadedFile $file) => $this->as($this->acmeAdmin)
            ->post("/api/v1/manage/network/images/{$kind}", ['image' => $file], ['Accept' => 'application/json']);

        $upload('banner', UploadedFile::fake()->image('banner.jpg', 1600, 600))->assertOk();
        $upload('logo', UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml'))->assertUnprocessable();
        foreach (range(1, Network::MAX_GALLERY) as $i) {
            $upload('gallery', UploadedFile::fake()->image("g{$i}.png", 600, 400))->assertOk();
        }
        $upload('gallery', UploadedFile::fake()->image('one-too-many.png'))->assertUnprocessable();

        $public = $this->onNetwork($this->acme)->getJson('/api/v1/network')->assertOk()
            ->assertJsonPath('data.landing_template', 'aurora')
            ->assertJsonPath('data.headline', 'Where Acme clients talk')
            ->assertJsonPath('data.has_custom_terms', true)
            ->assertJsonCount(Network::MAX_GALLERY, 'data.gallery_urls');
        $this->assertStringContainsString("networks/{$this->acme->id}/brand/banner-", $public->json('data.banner_url'));

        $this->onNetwork($this->acme)->getJson('/api/v1/network/pages/terms')->assertJsonPath('data.text', "Our own terms.\n\nSecond paragraph.");
        $this->onNetwork($this->acme)->getJson('/api/v1/network/pages/privacy')->assertJsonPath('data.text', null);

        $this->as($this->acmeAdmin)->deleteJson('/api/v1/manage/network/images/gallery?index=0')->assertOk()
            ->assertJsonCount(Network::MAX_GALLERY - 1, 'data.gallery_urls');
        $this->as($this->acmeAdmin)->deleteJson('/api/v1/manage/network/images/banner')->assertOk()->assertJsonPath('data.banner_url', null);
    }

    public function test_a_network_uses_its_own_keys_only_with_the_owners_permission(): void
    {
        $keys = ['ai_provider' => 'gemini', 'ai_key' => 'g-acme-secret-7777', 'ai_model' => 'gemini-3.5-flash-lite'];

        $this->as($this->acmeAdmin)->putJson('/api/v1/manage/integrations', $keys)->assertForbidden();
        $this->assertNull($this->acme->fresh()->ai_key);

        $this->asOwner()->patchJson("/api/admin/v1/networks/{$this->acme->id}", ['allow_own_ai_keys' => true])
            ->assertOk()->assertJsonPath('data.integrations.allow_own_ai_keys', true);

        $response = $this->as($this->acmeAdmin)->putJson('/api/v1/manage/integrations', $keys)->assertOk()
            ->assertJsonPath('data.integrations.ai_active', true)
            ->assertJsonPath('data.integrations.ai_key_hint', '…7777');
        $this->assertStringNotContainsString('g-acme-secret', $response->getContent());

        // Email keys are a separate permission.
        $this->as($this->acmeAdmin)->putJson('/api/v1/manage/integrations', ['mail_key' => 're_acme', 'mail_from_address' => 'hi@acme.example'])->assertForbidden();

        // The owner never sees the network's key either.
        $detail = $this->asOwner()->getJson("/api/admin/v1/networks/{$this->acme->id}")->assertOk();
        $this->assertStringNotContainsString('g-acme-secret', $detail->getContent());

        // Withdrawing permission switches the key off without deleting it.
        $this->asOwner()->patchJson("/api/admin/v1/networks/{$this->acme->id}", ['allow_own_ai_keys' => false])
            ->assertJsonPath('data.integrations.ai_active', false)->assertJsonPath('data.integrations.ai_key_set', true);
    }

    public function test_a_network_administrator_manages_only_their_own_members(): void
    {
        $outsider = User::factory()->in($this->network)->create(['username' => 'outsider']);
        $ai = User::factory()->ai()->create();
        $session = $this->acmeMember->createToken('web')->plainTextToken;

        $this->as($this->acmeAdmin)->getJson('/api/v1/manage/members')->assertOk()->assertJsonCount(2, 'data');
        $this->as($this->acmeAdmin)->getJson('/api/v1/manage/members?q=acme_mem')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.username', 'acme_member');

        $this->as($this->acmeAdmin)->patchJson("/api/v1/manage/members/{$this->acmeMember->id}", ['suspended' => true, 'role' => 'operator'])
            ->assertOk()->assertJsonPath('data.suspended', true)->assertJsonPath('data.role', 'operator');

        // Suspension signs the member out.
        $this->app['auth']->forgetGuards();
        $this->onNetwork($this->acme)->withToken($session)->getJson('/api/v1/me')->assertUnauthorized();

        $this->as($this->acmeAdmin)->patchJson("/api/v1/manage/members/{$this->acmeMember->id}", ['role' => 'super_admin'])->assertUnprocessable();
        $this->as($this->acmeAdmin)->patchJson("/api/v1/manage/members/{$this->acmeAdmin->id}", ['role' => 'user'])->assertUnprocessable();
        $this->as($this->acmeAdmin)->patchJson("/api/v1/manage/members/{$outsider->id}", ['suspended' => true])->assertNotFound();
        $this->as($this->acmeAdmin)->patchJson("/api/v1/manage/members/{$ai->id}", ['suspended' => true])->assertNotFound();

        $this->assertNull($outsider->fresh()->suspended_at);
        $this->assertNull($ai->fresh()->suspended_at);
    }

    public function test_a_network_administrator_removes_posts_from_their_network_only(): void
    {
        $publisher = app(PostPublisher::class);
        $mine = $publisher->publish($this->acmeMember, 'Something against the rules.');
        $shared = $publisher->publish(User::factory()->ai()->create(), 'A shared AI post.');
        $elsewhere = $publisher->publish(User::factory()->in($this->network)->create(), 'Another network.');

        $this->as($this->acmeMember)->deleteJson("/api/v1/manage/posts/{$mine->id}")->assertForbidden();
        $this->as($this->acmeAdmin)->deleteJson("/api/v1/manage/posts/{$mine->id}")->assertOk();
        $this->as($this->acmeAdmin)->deleteJson("/api/v1/manage/posts/{$shared->id}")->assertNotFound();
        $this->as($this->acmeAdmin)->deleteJson("/api/v1/manage/posts/{$elsewhere->id}")->assertNotFound();

        $this->assertNull(Post::query()->find($mine->id));
        $this->assertNotNull(Post::query()->find($shared->id));
        $this->assertNotNull(Post::query()->find($elsewhere->id));
    }
}

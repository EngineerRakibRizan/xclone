<?php

namespace Tests\Feature;

use App\Ai\PersonaActions;
use App\Ai\Planner;
use App\Models\AiAction;
use App\Models\Network;
use App\Models\PlatformAdmin;
use App\Models\Post;
use App\Models\User;
use App\Networks\NetworkPersonas;
use App\Platform\Settings;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The platform owner's monitoring pages, the engine switch and the feeds. */
class DashboardMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    private Network $acme;

    private Network $globex;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(InterestSeeder::class);
        config(['ai.enabled' => true, 'ai.text.driver' => 'template']);

        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);
        $this->acme = Network::factory()->create(['name' => 'Acme Trading', 'slug' => 'acme']);
        $this->globex = Network::factory()->create(['name' => 'Globex', 'slug' => 'globex']);
        $this->admin = User::factory()->in($this->acme)->create(['username' => 'adam', 'name' => 'Adam Admin', 'email' => 'adam@acme.test', 'birthdate' => '1985-01-01']);
        $this->admin->forceFill(['role' => 'network_admin'])->save();
        $this->member = User::factory()->in($this->acme)->create(['username' => 'maya', 'name' => 'Maya Member', 'email' => 'maya@acme.test', 'birthdate' => '1990-01-01']);
        User::factory()->in($this->globex)->create(['username' => 'gina', 'name' => 'Gina Globex', 'email' => 'gina@globex.test']);
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->onNetwork($this->acme)->withToken($user->createToken('web')->plainTextToken);
    }

    public function test_the_owner_sees_and_searches_every_registered_person(): void
    {
        User::factory()->ai()->create(['name' => 'Maya Bot']);
        app(NetworkPersonas::class)->create($this->acme, ['Maya Desk'], 0, []);

        $all = $this->asOwner()->getJson('/api/admin/v1/users')->assertOk()->assertJsonPath('meta.total', 3)->json();
        $this->assertSame(['people' => 3, 'suspended' => 0, 'operators' => 0, 'administrators' => 1], $all['totals']);
        $this->assertGreaterThanOrEqual(2, count($all['networks']));

        // People only: neither kind of AI account is a registered user.
        $this->asOwner()->getJson('/api/admin/v1/users?search=maya')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.email', 'maya@acme.test')->assertJsonPath('data.0.network.slug', 'acme');
        $this->asOwner()->getJson('/api/admin/v1/users?search=globex.test')->assertJsonPath('meta.total', 1);
        $this->asOwner()->getJson("/api/admin/v1/users?network={$this->globex->id}")->assertJsonPath('meta.total', 1);
        $this->asOwner()->getJson('/api/admin/v1/users?role=network_admin')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.username', 'adam');

        // Not for members or network administrators.
        $this->assertContains($this->as($this->admin)->getJson('/api/admin/v1/users')->status(), [401, 403]);
    }

    public function test_the_owner_assigns_operators_and_suspends_accounts(): void
    {
        $this->asOwner()->patchJson("/api/admin/v1/users/{$this->member->id}", ['role' => 'operator'])->assertOk()->assertJsonPath('data.role', 'operator');
        // The role works at once: the operator console opens.
        $this->as($this->member)->getJson('/api/v1/console/summary')->assertOk();

        $this->asOwner()->patchJson("/api/admin/v1/users/{$this->member->id}", ['suspended' => true])->assertOk()->assertJsonPath('data.suspended', true);
        $this->assertSame(0, $this->member->tokens()->count());
        $this->asOwner()->getJson('/api/admin/v1/users?status=suspended')->assertJsonPath('meta.total', 1);
        $this->asOwner()->patchJson("/api/admin/v1/users/{$this->member->id}", ['suspended' => false])->assertOk()->assertJsonPath('data.suspended', false);

        // A network is never left without an administrator.
        $this->asOwner()->patchJson("/api/admin/v1/users/{$this->admin->id}", ['role' => 'user'])->assertUnprocessable();
        $this->asOwner()->patchJson("/api/admin/v1/users/{$this->member->id}", ['role' => 'network_admin'])->assertOk();
        $this->asOwner()->patchJson("/api/admin/v1/users/{$this->admin->id}", ['role' => 'user'])->assertOk();

        $this->asOwner()->patchJson("/api/admin/v1/users/{$this->member->id}", ['role' => 'owner'])->assertUnprocessable();
        // An AI account is not a user to manage here.
        $ai = User::factory()->ai()->create();
        $this->asOwner()->patchJson("/api/admin/v1/users/{$ai->id}", ['role' => 'operator'])->assertNotFound();
    }

    public function test_the_ai_activity_log_shows_what_each_account_did(): void
    {
        $persona = app(NetworkPersonas::class)->create($this->acme, ['Karim Gold Desk'], 0, ['gold-commodities'])['created']->first();
        app(PostPublisher::class)->publish($this->member, 'Anyone watching gold today?');
        $actions = app(PersonaActions::class);
        $actions->post($persona);
        $actions->like($persona);
        AiAction::create(['user_id' => $persona->id, 'type' => 'post', 'status' => AiAction::BLOCKED, 'reason' => 'price_claim', 'cost_usd' => 0.002, 'network_id' => $this->acme->id]);

        $log = $this->asOwner()->getJson('/api/admin/v1/ai-activity')->assertOk()->assertJsonPath('meta.total', 3)->json();

        $this->assertSame('Karim Gold Desk', $log['data'][0]['account']);
        $this->assertSame(['blocked', 'price_claim', 'Acme Trading'], [$log['data'][0]['status'], $log['data'][0]['reason'], $log['data'][0]['network']]);
        $posts = collect($log['last_24h'])->firstWhere('type', 'post');
        $this->assertSame([1, 1], [$posts['published'], $posts['blocked']]);

        $this->asOwner()->getJson('/api/admin/v1/ai-activity?status=blocked')->assertJsonPath('meta.total', 1);
        $this->asOwner()->getJson('/api/admin/v1/ai-activity?type=like')->assertJsonPath('meta.total', 1);
        $this->asOwner()->getJson("/api/admin/v1/ai-activity?network={$this->globex->id}")->assertJsonPath('meta.total', 0);
        $this->asOwner()->getJson('/api/admin/v1/ai-activity?type=nonsense')->assertUnprocessable();
    }

    public function test_message_monitoring_gives_numbers_and_never_the_messages(): void
    {
        $persona = app(NetworkPersonas::class)->create($this->acme, ['Karim Gold Desk'], 0, [])['created']->first();

        $withAi = $this->as($this->member)->postJson('/api/v1/conversations', ['username' => $persona->username])->json('data.id');
        $this->as($this->member)->postJson("/api/v1/conversations/{$withAi}/messages", ['body' => 'SECRET-QUESTION about my account'])->assertCreated();
        $withAdmin = $this->as($this->member)->postJson('/api/v1/conversations', ['username' => 'adam'])->json('data.id');
        $this->as($this->member)->postJson("/api/v1/conversations/{$withAdmin}/messages", ['body' => 'SECRET-PRIVATE note to Adam'])->assertCreated();

        $response = $this->asOwner()->getJson('/api/admin/v1/messages')->assertOk();
        $acme = collect($response->json('data.networks'))->firstWhere('slug', 'acme');

        $this->assertSame(
            ['operators' => 1, 'ai_conversations' => 1, 'waiting' => 1, 'unassigned' => 1, 'messages_to_ai_7d' => 1, 'operator_replies_7d' => 0, 'member_conversations' => 1, 'member_messages_7d' => 1],
            collect($acme)->only(['operators', 'ai_conversations', 'waiting', 'unassigned', 'messages_to_ai_7d', 'operator_replies_7d', 'member_conversations', 'member_messages_7d'])->all(),
        );
        $this->assertNotNull($acme['oldest_waiting_since']);
        $response->assertJsonPath('data.totals.waiting', 1);
        // No message text, and nobody's name.
        $this->assertStringNotContainsString('SECRET', $response->getContent());
        $this->assertStringNotContainsString('Maya', $response->getContent());

        $this->as($this->admin)->postJson("/api/v1/console/conversations/{$withAi}/reply", ['body' => 'We will check.'])->assertCreated();
        $acme = collect($this->asOwner()->getJson('/api/admin/v1/messages')->json('data.networks'))->firstWhere('slug', 'acme');
        $this->assertSame([0, 1], [$acme['waiting'], $acme['operator_replies_7d']]);
    }

    public function test_the_engine_switch_and_the_feeds_are_set_from_the_dashboard(): void
    {
        $persona = User::factory()->ai()->create();
        DB::table('users')->where('id', $persona->id)->update(['ai_next_action_at' => now()->subMinute()]);

        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['enabled' => false]])->assertOk()->assertJsonPath('data.ai.engine_enabled', false);
        $this->app->forgetScopedInstances();
        $this->assertFalse(app(Settings::class)->engineEnabled());
        $this->assertSame(0, app(Planner::class)->tick(sync: true)['woken']);

        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['enabled' => true]])->assertOk()->assertJsonPath('data.ai.engine_enabled', true);
        $this->app->forgetScopedInstances();
        $this->assertSame(1, app(Planner::class)->tick(sync: true)['woken']);

        // Feeds: a key is saved encrypted and never comes back.
        $response = $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => [
            'market' => ['driver' => 'twelvedata', 'twelvedata_key' => 'td-secret-key-1234'],
            'news' => ['driver' => 'newsdata', 'newsdata_key' => 'nd-secret-key-9876'],
        ]])->assertOk()
            ->assertJsonPath('data.feeds.market.driver', 'twelvedata')->assertJsonPath('data.feeds.market.key_set', true)->assertJsonPath('data.feeds.market.key_hint', '…1234')
            ->assertJsonPath('data.feeds.news.driver', 'newsdata')->assertJsonPath('data.feeds.news.key_hint', '…9876');
        $this->assertStringNotContainsString('secret-key', $response->getContent());
        $this->assertStringNotContainsString('td-secret-key-1234', (string) DB::table('settings')->where('key', 'ai.market.twelvedata_key')->value('value'));

        // The price simulator is for development and cannot be chosen here.
        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['market' => ['driver' => 'simulated']]])->assertUnprocessable();
        $this->asOwner()->postJson('/api/admin/v1/settings/test-feed', ['feed' => 'weather'])->assertUnprocessable();
    }

    public function test_a_networks_own_ai_accounts_join_the_hashtags_its_members_use(): void
    {
        config(['ai.planner.trend_chance' => 100]);
        $publisher = app(PostPublisher::class);
        $own = app(NetworkPersonas::class)->create($this->acme, ['Karim Gold Desk', 'Nadia Charts'], 0, ['gold-commodities'])['created'];
        $shared = User::factory()->ai()->create(['ai_profile' => ['primary_interest' => 'gold-commodities', 'tone' => 'calm']]);

        $publisher->publish($this->member, 'Big week ahead for the metals desk #silversqueeze');
        $publisher->publish($this->member, 'Counting the days #election2026');

        $post = Post::query()->find(app(PersonaActions::class)->post($own[0])->post_id);
        $this->assertStringContainsString('#silversqueeze', (string) $post->body);
        $this->assertSame($this->acme->id, $post->network_id);

        // Never a political hashtag, and never from a shared account, whose
        // posts every network sees.
        foreach (range(1, 6) as $i) {
            $body = (string) Post::query()->find(app(PersonaActions::class)->post($own[1])->post_id)?->body;
            $this->assertStringNotContainsString('election', $body);
            $sharedBody = (string) Post::query()->find(app(PersonaActions::class)->post($shared)->post_id)?->body;
            $this->assertStringNotContainsString('silversqueeze', $sharedBody);
        }
    }
}

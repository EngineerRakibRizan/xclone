<?php

namespace Tests\Feature;

use App\Ai\Cost\CostGovernor;
use App\Ai\PersonaActions;
use App\Ai\Text\GeminiGenerator;
use App\Ai\Text\GenerationFailed;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\GenerationResult;
use App\Ai\Text\OpenAiGenerator;
use App\Auth\EmailTokens;
use App\Models\AiAction;
use App\Models\Interest;
use App\Models\Network;
use App\Models\Post;
use App\Models\User;
use App\Networks\NetworkProvisioner;
use App\Platform\Settings;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProvidersAndEmailTest extends TestCase
{
    use RefreshDatabase;

    private const OPENAI_REPLY = [
        'status' => 'completed',
        'model' => 'gpt-6-luna',
        'output' => [
            ['type' => 'reasoning', 'summary' => []],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Patience is a position too.']]],
        ],
        'usage' => ['input_tokens' => 900, 'input_tokens_details' => ['cached_tokens' => 800], 'output_tokens' => 60],
    ];

    private const GEMINI_REPLY = [
        'modelVersion' => 'gemini-3.5-flash-lite',
        'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'Slow markets teach the most.']]]]],
        'usageMetadata' => ['promptTokenCount' => 500, 'cachedContentTokenCount' => 100, 'candidatesTokenCount' => 30, 'thoughtsTokenCount' => 20],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        config(['ai.enabled' => true, 'ai.text.driver' => 'template', 'ai.budget.daily_usd' => 5]);
    }

    private function persona(): User
    {
        $persona = User::factory()->ai()->create(['ai_profile' => ['voice' => 'calm', 'primary_interest' => 'gold-commodities']]);
        $persona->interests()->attach(Interest::query()->where('slug', 'gold-commodities')->value('id'));

        return $persona;
    }

    private function memberIn(Network $network): User
    {
        $member = User::factory()->in($network)->create();
        $member->interests()->attach(Interest::query()->where('slug', 'gold-commodities')->value('id'));

        return $member;
    }

    // --- Provider drivers ---------------------------------------------------

    public function test_the_openai_driver_sends_a_valid_request_and_reads_usage(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(self::OPENAI_REPLY)]);

        $result = (new OpenAiGenerator('sk-test', 'gpt-6-luna'))->generate(new GenerationRequest($this->persona(), 'gold-commodities'));

        $this->assertSame('Patience is a position too.', $result->text);
        // Cached tokens are counted once, at the cached rate.
        $this->assertSame(100, $result->inputTokens);
        $this->assertSame(800, $result->cacheReadTokens);
        $this->assertSame(60, $result->outputTokens);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.openai.com/v1/responses'
            && $request->hasHeader('Authorization', 'Bearer sk-test')
            && $request['model'] === 'gpt-6-luna'
            && is_string($request['instructions']) && is_string($request['input'])
            && $request['store'] === false);
    }

    public function test_the_gemini_driver_sends_a_valid_request_and_reads_usage(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(self::GEMINI_REPLY)]);

        $result = (new GeminiGenerator('g-test', 'gemini-3.5-flash-lite'))->generate(new GenerationRequest($this->persona(), 'gold-commodities'));

        $this->assertSame('Slow markets teach the most.', $result->text);
        $this->assertSame(400, $result->inputTokens);
        $this->assertSame(100, $result->cacheReadTokens);
        // Thinking tokens are billed as output.
        $this->assertSame(50, $result->outputTokens);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent'
            && $request->hasHeader('x-goog-api-key', 'g-test')
            && ! str_contains($request->url(), 'g-test')
            && isset($request['systemInstruction']['parts'][0]['text'], $request['contents'][0]['parts'][0]['text']));
    }

    public function test_provider_errors_refusals_and_missing_keys_fail_cleanly(): void
    {
        $request = new GenerationRequest($this->persona(), 'gold-commodities');

        Http::fake([
            'api.openai.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'The model `nope` does not exist']], 404)
                ->push(['status' => 'incomplete', 'incomplete_details' => ['reason' => 'max_output_tokens'], 'output' => []])
                ->push(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'refusal', 'refusal' => 'no']]]]]),
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['finishReason' => 'SAFETY']]])
                ->push(['promptFeedback' => ['blockReason' => 'OTHER']]),
        ]);

        $attempts = [
            fn () => (new OpenAiGenerator('k', 'nope'))->generate($request),
            fn () => (new OpenAiGenerator('k', 'm'))->generate($request),
            fn () => (new OpenAiGenerator('k', 'm'))->generate($request),
            fn () => (new GeminiGenerator('k', 'm'))->generate($request),
            fn () => (new GeminiGenerator('k', 'm'))->generate($request),
            fn () => (new OpenAiGenerator(null, 'm'))->generate($request),
            fn () => (new GeminiGenerator('', 'm'))->generate($request),
        ];

        $messages = [];

        foreach ($attempts as $index => $attempt) {
            try {
                $attempt();
                $this->fail("Attempt {$index} should have failed.");
            } catch (GenerationFailed $e) {
                $messages[] = $e->getMessage();
            }
        }

        $this->assertCount(7, $messages);
        // The provider's own explanation reaches whoever is testing a key.
        $this->assertStringContainsString('does not exist', $messages[0]);
    }

    // --- Switching provider -------------------------------------------------

    public function test_the_owner_can_switch_the_provider_without_a_restart(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response(self::OPENAI_REPLY),
            'generativelanguage.googleapis.com/*' => Http::response(self::GEMINI_REPLY),
        ]);
        $settings = app(Settings::class);
        $actions = app(PersonaActions::class);

        $settings->set('ai.provider', 'openai');
        $settings->set('ai.openai.key', 'sk-platform');
        $this->assertSame(AiAction::PUBLISHED, $actions->post($this->persona())->status);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.openai.com') && $r->hasHeader('Authorization', 'Bearer sk-platform'));

        $settings->set('ai.provider', 'gemini');
        $settings->set('ai.gemini.key', 'g-platform');
        $action = $actions->post($this->persona());
        $this->assertSame(AiAction::PUBLISHED, $action->status);
        $this->assertSame('gemini-3.5-flash-lite', $action->model);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage.googleapis.com'));

        $settings->set('ai.provider', 'template');
        $this->assertNull($actions->post($this->persona())->model);
    }

    public function test_keys_are_encrypted_at_rest_and_fall_back_to_the_environment(): void
    {
        config(['ai.text.openai.key' => 'sk-from-env']);
        $settings = app(Settings::class);

        $this->assertSame('sk-from-env', $settings->get('ai.openai.key'));

        $settings->set('ai.openai.key', 'sk-secret-value-1234');
        $this->assertSame('sk-secret-value-1234', $settings->get('ai.openai.key'));

        $stored = DB::table('settings')->where('key', 'ai.openai.key')->value('value');
        $this->assertStringNotContainsString('sk-secret', $stored);

        $settings->set('ai.openai.key', '');
        $this->assertSame('sk-from-env', $settings->get('ai.openai.key'));
    }

    public function test_costs_use_the_owners_price_for_a_model(): void
    {
        $settings = app(Settings::class);
        $settings->setPrice('brand-new-model', 1.0, 4.0);

        $result = new GenerationResult('x', 'brand-new-model', 1_000_000, 500_000, 0);

        $this->assertEqualsWithDelta(3.0, app(CostGovernor::class)->costOf($result), 0.0001);
    }

    // --- A network's own AI key ---------------------------------------------

    public function test_a_permitted_network_pays_for_replies_to_its_members_with_its_own_key(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response(self::OPENAI_REPLY),
            'generativelanguage.googleapis.com/*' => Http::response(self::GEMINI_REPLY),
        ]);
        $settings = app(Settings::class);
        $settings->set('ai.provider', 'openai');
        $settings->set('ai.openai.key', 'sk-platform');

        $acme = Network::factory()->create(['slug' => 'acme']);
        $acme->forceFill(['allow_own_ai_keys' => true, 'ai_provider' => 'gemini', 'ai_key' => 'g-acme-key', 'ai_model' => 'gemini-3.5-flash-lite'])->save();
        app(PostPublisher::class)->publish($this->memberIn($acme), 'First week watching gold properly.');

        $action = app(PersonaActions::class)->reply($this->persona());

        $this->assertSame(AiAction::PUBLISHED, $action->status);
        $this->assertTrue($action->own_key);
        $this->assertSame($acme->id, $action->network_id);
        Http::assertSent(fn (Request $r) => $r->hasHeader('x-goog-api-key', 'g-acme-key'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'api.openai.com'));

        // Stored encrypted, and never part of the model's output.
        $this->assertStringNotContainsString('g-acme-key', (string) DB::table('networks')->where('id', $acme->id)->value('ai_key'));
        $this->assertArrayNotHasKey('ai_key', $acme->fresh()->toArray());

        // Its spend is not the platform's.
        $this->assertGreaterThan(0, $action->cost_usd);
        $this->assertSame(0.0, app(CostGovernor::class)->spentToday());

        // Shared posts are always written with the platform's key.
        app(PersonaActions::class)->post($this->persona());
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk-platform'));
    }

    public function test_a_saved_key_is_ignored_once_permission_is_withdrawn(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(self::OPENAI_REPLY), '*' => Http::response([], 500)]);
        app(Settings::class)->set('ai.provider', 'openai');
        app(Settings::class)->set('ai.openai.key', 'sk-platform');

        $acme = Network::factory()->create(['slug' => 'acme']);
        $acme->forceFill(['allow_own_ai_keys' => false, 'ai_provider' => 'gemini', 'ai_key' => 'g-acme-key'])->save();
        app(PostPublisher::class)->publish($this->memberIn($acme), 'First week watching gold properly.');

        $action = app(PersonaActions::class)->reply($this->persona());

        $this->assertSame(AiAction::PUBLISHED, $action->status);
        $this->assertFalse($action->own_key);
        Http::assertNotSent(fn (Request $r) => $r->hasHeader('x-goog-api-key'));
    }

    public function test_the_platform_budget_does_not_stop_a_network_using_its_own_key(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(self::GEMINI_REPLY)]);
        app(Settings::class)->set('ai.daily_budget_usd', '0');

        $acme = Network::factory()->create(['slug' => 'acme']);
        $acme->forceFill(['allow_own_ai_keys' => true, 'ai_provider' => 'gemini', 'ai_key' => 'g-acme-key'])->save();
        // Shared posts and replies on the platform's key stop...
        $this->assertSame('budget', app(PersonaActions::class)->post($this->persona())->reason);
        $mine = app(PostPublisher::class)->publish($this->memberIn($this->network), 'Another quiet session for metals.');
        $this->assertSame('budget', app(PersonaActions::class)->reply($this->persona())->reason);
        app(PostPublisher::class)->delete($mine);

        // ...but the network paying its own way still gets its reply.
        app(PostPublisher::class)->publish($this->memberIn($acme), 'First week watching gold properly.');
        $action = app(PersonaActions::class)->reply($this->persona());

        $this->assertSame(AiAction::PUBLISHED, $action->status);
        $this->assertTrue($action->own_key);
        $this->assertSame(1, Post::query()->where('network_id', $acme->id)->where('is_ai', true)->count());
    }

    public function test_an_ai_accounts_post_total_is_counted_per_network(): void
    {
        $ai = $this->persona();
        $acme = Network::factory()->create(['slug' => 'acme']);
        $publisher = app(PostPublisher::class);

        $publisher->publish($ai, 'Shared thought one.');
        $publisher->publish($ai, 'Shared thought two.');
        $inAcme = $publisher->publish($ai, 'A reply for Acme.', $publisher->publish($this->memberIn($acme), 'Hello from Acme.'));

        Sanctum::actingAs($this->memberIn($acme));
        $this->onNetwork($acme)->getJson("/api/v1/users/{$ai->username}")->assertJsonPath('data.posts_count', 3);

        Sanctum::actingAs($this->memberIn($this->network));
        $this->onNetwork($this->network)->getJson("/api/v1/users/{$ai->username}")->assertJsonPath('data.posts_count', 2);

        $publisher->delete($inAcme);
        Sanctum::actingAs($this->memberIn($acme));
        $this->onNetwork($acme)->getJson("/api/v1/users/{$ai->username}")->assertJsonPath('data.posts_count', 2);
        $this->assertSame(2, $ai->fresh()->posts_count);
    }

    // --- Email ----------------------------------------------------------------

    private function register(Network $network, string $email = 'nadia@example.com'): string
    {
        return $this->onNetwork($network)->postJson('/api/v1/auth/register', [
            'name' => 'Nadia Karim', 'username' => 'nadia_'.substr(md5($email.$network->id), 0, 6), 'email' => $email,
            'password' => 'correct-horse-9', 'birthdate' => '1998-03-02',
        ])->assertCreated()->json('token');
    }

    /** The one-time link inside the most recent email sent to Resend. */
    private function linkFromLastEmail(): string
    {
        $html = collect(Http::recorded())->last()[0]['html'];
        preg_match('/href="([^"]+)"/', $html, $match);

        return html_entity_decode($match[1]);
    }

    public function test_email_goes_out_through_resend_under_the_networks_name(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_1'])]);
        app(Settings::class)->set('mail.resend_key', 're_platform');
        app(Settings::class)->set('mail.from_address', 'no-reply@mail.socielbar.com');
        config(['xclone.network_url' => 'https://{network}.socielbar.com']);
        $acme = Network::factory()->create(['name' => 'Acme Trading', 'slug' => 'acme']);

        $this->register($acme);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.resend.com/emails'
            && $r->hasHeader('Authorization', 'Bearer re_platform')
            && $r['from'] === 'Acme Trading <no-reply@mail.socielbar.com>'
            && $r['to'] === ['nadia@example.com']
            && str_contains($r['html'], 'https://acme.socielbar.com/verify-email?token=')
            && str_contains($r['text'], 'Confirm email address'));
    }

    public function test_a_permitted_network_sends_from_its_own_resend_account(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_1'])]);
        app(Settings::class)->set('mail.resend_key', 're_platform');
        app(Settings::class)->set('mail.from_address', 'no-reply@mail.socielbar.com');

        $acme = Network::factory()->create(['name' => 'Acme Trading', 'slug' => 'acme']);
        $acme->forceFill(['allow_own_email_keys' => true, 'mail_key' => 're_acme', 'mail_from_address' => 'hello@acme.example', 'mail_from_name' => 'Acme'])->save();
        $this->register($acme);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer re_acme') && $r['from'] === 'Acme <hello@acme.example>');

        // Permission withdrawn: back to the platform's account at once.
        $acme->forceFill(['allow_own_email_keys' => false])->save();
        $this->register($acme, 'second@example.com');
        $this->assertSame('Bearer re_platform', collect(Http::recorded())->last()[0]->header('Authorization')[0]);
    }

    public function test_with_no_key_set_email_is_logged_and_nothing_is_sent(): void
    {
        Http::fake();
        Log::spy();

        $this->register($this->network);

        Http::assertNothingSent();
        Log::shouldHaveReceived('info')->withArgs(fn (string $message) => str_contains($message, 'Email not sent') && str_contains($message, 'verify-email?token='));
    }

    public function test_confirming_an_email_address(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_1'])]);
        app(Settings::class)->set('mail.resend_key', 're_platform');
        app(Settings::class)->set('mail.from_address', 'no-reply@mail.socielbar.com');

        $token = $this->register($this->network);
        $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('data.email_verified', false);

        parse_str((string) parse_url($this->linkFromLastEmail(), PHP_URL_QUERY), $query);
        $this->postJson('/api/v1/auth/verify-email', ['token' => $query['token']])->assertOk();
        $this->postJson('/api/v1/auth/verify-email', ['token' => $query['token']])->assertUnprocessable(); // one use

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('data.email_verified', true);
    }

    public function test_resetting_a_forgotten_password(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_1'])]);
        app(Settings::class)->set('mail.resend_key', 're_platform');
        app(Settings::class)->set('mail.from_address', 'no-reply@mail.socielbar.com');
        $other = Network::factory()->create(['slug' => 'globex']);
        $user = User::factory()->in($this->network)->create(['email' => 'alice@example.com']);
        $oldSession = $user->createToken('web')->plainTextToken;

        // The same answer whether or not the address has an account.
        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'Alice@example.com'])->assertOk()->json('message');
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->json('message');
        $this->assertSame($known, $unknown);
        Http::assertSentCount(1);

        parse_str((string) parse_url($this->linkFromLastEmail(), PHP_URL_QUERY), $query);
        $token = $query['token'];
        $this->assertSame(0, DB::table('email_tokens')->where('token_hash', $token)->count()); // only a hash is stored

        // The link is useless on another network, and for a weak password.
        $this->onNetwork($other)->postJson('/api/v1/auth/reset-password', ['token' => $token, 'password' => 'brand-new-pass-1'])->assertUnprocessable();
        $this->onNetwork($this->network)->postJson('/api/v1/auth/reset-password', ['token' => $token, 'password' => 'short'])->assertUnprocessable();

        $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'password' => 'brand-new-pass-1'])->assertOk();
        $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'password' => 'another-pass-22'])->assertUnprocessable(); // one use

        $this->postJson('/api/v1/auth/login', ['login' => 'alice@example.com', 'password' => 'brand-new-pass-1'])->assertOk();
        $this->postJson('/api/v1/auth/login', ['login' => 'alice@example.com', 'password' => 'password'])->assertUnprocessable();

        // Every earlier session was signed out.
        $this->app['auth']->forgetGuards();
        $this->withToken($oldSession)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_an_expired_link_no_longer_works(): void
    {
        $user = User::factory()->in($this->network)->create();
        $token = app(EmailTokens::class)->create($user, EmailTokens::RESET);

        $this->travel(61)->minutes();

        $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'password' => 'brand-new-pass-1'])->assertUnprocessable();
    }

    public function test_a_new_administrator_is_invited_by_email_to_choose_a_password(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_1'])]);
        app(Settings::class)->set('mail.resend_key', 're_platform');
        app(Settings::class)->set('mail.from_address', 'no-reply@mail.socielbar.com');

        $result = app(NetworkProvisioner::class)->create('Orbit Markets', ['admin_email' => 'owner@orbit.example']);

        Http::assertSent(fn (Request $r) => $r['to'] === ['owner@orbit.example'] && str_contains($r['subject'], 'administrator of Orbit Markets'));

        parse_str((string) parse_url($this->linkFromLastEmail(), PHP_URL_QUERY), $query);
        $this->onNetwork($result['network'])->postJson('/api/v1/auth/reset-password', ['token' => $query['token'], 'password' => 'my-own-password-1'])->assertOk();
        $this->onNetwork($result['network'])->postJson('/api/v1/auth/login', ['login' => 'owner@orbit.example', 'password' => 'my-own-password-1'])
            ->assertOk()->assertJsonPath('user.role', 'network_admin')->assertJsonPath('user.email_verified', true);
    }
}

<?php

namespace Tests\Feature;

use App\Ai\PersonaActions;
use App\Ai\Planner;
use App\Jobs\RunPersonaAction;
use App\Models\AiAction;
use App\Models\Network;
use App\Models\PlatformAdmin;
use App\Models\Post;
use App\Models\User;
use App\Networks\NetworkPersonas;
use App\Networks\NetworkProvisioner;
use App\Platform\Settings;
use App\Social\Engagement;
use App\Social\PostPublisher;
use App\Tenancy\CurrentNetwork;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * AI accounts created for one network: made from the dashboard, seen only
 * in that network, labelled like every AI account and never counted as
 * members.
 */
class NetworkAiAccountsTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    private Network $acme;

    private Network $globex;

    private User $acmeMember;

    private User $globexMember;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(InterestSeeder::class);
        config(['ai.enabled' => true, 'ai.text.driver' => 'template']);

        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);
        $this->acme = Network::factory()->create(['name' => 'Acme Trading', 'slug' => 'acme']);
        $this->globex = Network::factory()->create(['name' => 'Globex', 'slug' => 'globex']);
        $this->acmeMember = $this->member($this->acme, 'acme_member');
        $this->globexMember = $this->member($this->globex, 'globex_member');
    }

    private function member(Network $network, string $username): User
    {
        $user = User::factory()->in($network)->create(['username' => $username, 'birthdate' => '1990-01-01']);
        $user->interests()->sync(DB::table('interests')->where('slug', 'gold-commodities')->pluck('id'));

        return $user;
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    private function as(User $user, Network $network): static
    {
        $this->app['auth']->forgetGuards();

        return $this->onNetwork($network)->withToken($user->createToken('web')->plainTextToken);
    }

    /** @return Collection<int, User> */
    private function acmeAccounts(array $names = ['Karim Gold Desk', 'Nadia Charts'], int $count = 0, array $topics = ['gold-commodities'])
    {
        return app(NetworkPersonas::class)->create($this->acme, $names, $count, $topics)['created'];
    }

    // --- Creating them from the dashboard --------------------------------------

    public function test_the_owner_creates_ai_accounts_for_one_network_from_names_and_a_number(): void
    {
        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/ai-accounts", [
            'names' => ['Karim Gold Desk', '  Nadia   Charts ', 'karim gold desk', ''],
            'count' => 3,
            'topics' => ['gold-commodities', 'forex'],
        ])->assertCreated()->assertJsonPath('data.created', 5)->assertJsonPath('data.total', 5);

        $accounts = User::query()->where('network_id', $this->acme->id)->where('is_ai', true)->get();

        $this->assertCount(5, $accounts);
        $this->assertTrue($accounts->pluck('name')->contains('Karim Gold Desk'));
        $this->assertTrue($accounts->pluck('name')->contains('Nadia Charts'));
        // AI accounts in every respect: labelled, no way to sign in, topics as chosen.
        foreach ($accounts as $account) {
            $this->assertTrue($account->is_ai);
            $this->assertNull($account->password);
            $this->assertNull($account->email);
            $this->assertNotEmpty($account->ai_profile['tone']);
            $this->assertContains($account->ai_profile['primary_interest'], ['gold-commodities', 'forex']);
        }

        $list = $this->asOwner()->getJson("/api/admin/v1/networks/{$this->acme->id}/ai-accounts")->assertOk()
            ->assertJsonPath('meta.total', 5)->json();
        $this->assertNotEmpty($list['topics']);
        $this->assertSame([], $this->asOwner()->getJson("/api/admin/v1/networks/{$this->globex->id}/ai-accounts")->json('data'));

        // A name already in use here is set aside and reported, not duplicated.
        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/ai-accounts", ['names' => ['Nadia Charts', 'Tariq Metals']])
            ->assertCreated()->assertJsonPath('data.created', 1)->assertJsonPath('data.skipped', ['Nadia Charts']);
    }

    public function test_random_accounts_can_be_named_like_people_and_are_still_labelled_ai(): void
    {
        $url = "/api/admin/v1/networks/{$this->acme->id}/ai-accounts";

        $this->asOwner()->postJson($url, ['count' => 120, 'name_style' => 'person', 'topics' => ['gold-commodities', 'forex']])
            ->assertCreated()->assertJsonPath('data.created', 120);
        $this->asOwner()->postJson($url, ['count' => 2, 'name_style' => 'celebrity'])->assertUnprocessable();

        $accounts = User::query()->where('network_id', $this->acme->id)->where('is_ai', true)->get();

        $this->assertCount(120, $accounts);
        // Every name and every username is different, even with this many.
        $this->assertCount(120, $accounts->pluck('name')->unique());
        $this->assertCount(120, $accounts->pluck('username')->map(fn ($u) => mb_strtolower($u))->unique());
        // Person-style names, not the brand-style handles.
        $this->assertGreaterThan(20, $accounts->filter(fn (User $a) => ! str_contains($a->name, ' '))->count());
        $this->assertSame(0, $accounts->filter(fn (User $a) => preg_match('/ (Desk|Ledger|Courier|Meridian)$/', $a->name))->count());

        // The name changes nothing else: the account is still marked automated and cannot sign in.
        foreach ($accounts as $account) {
            $this->assertTrue($account->is_ai);
            $this->assertNull($account->password);
            $this->assertStringNotContainsString('AI account', (string) $account->bio);
            $this->assertMatchesRegularExpression('/^[a-z0-9_]{3,20}$/', $account->username);
        }

        $one = $accounts->first();
        $this->as($this->acmeMember, $this->acme)->getJson("/api/v1/users/{$one->username}")->assertOk()->assertJsonPath('data.is_ai', true);
    }

    public function test_bad_input_and_other_callers_are_refused(): void
    {
        $url = "/api/admin/v1/networks/{$this->acme->id}/ai-accounts";

        $this->asOwner()->postJson($url, [])->assertUnprocessable();
        $this->asOwner()->postJson($url, ['names' => ['A']])->assertUnprocessable();
        $this->asOwner()->postJson($url, ['names' => ['Visit https://spam.example']])->assertUnprocessable();
        $this->asOwner()->postJson($url, ['names' => ['<script>']])->assertUnprocessable();
        $this->asOwner()->postJson($url, ['count' => 501])->assertUnprocessable();
        $this->asOwner()->postJson($url, ['count' => 2, 'topics' => ['not-a-topic']])->assertUnprocessable();

        // A member's or a network administrator's token is not a dashboard token.
        $this->acmeMember->forceFill(['role' => 'network_admin'])->save();
        $this->assertContains($this->as($this->acmeMember, $this->acme)->postJson($url, ['count' => 2])->status(), [401, 403]);

        $this->assertSame(0, User::query()->where('is_ai', true)->count());
    }

    // --- Seen only in their own network ----------------------------------------

    public function test_another_network_never_sees_the_accounts_or_their_posts(): void
    {
        [$karim] = $this->acmeAccounts()->all();
        $post = app(PostPublisher::class)->publish($karim, 'Watching the metals desk this morning. #gold');

        $this->assertSame($this->acme->id, $post->network_id);
        $this->assertTrue($post->is_ai);

        // In Acme: the profile, the post and search all show it, labelled AI.
        $this->as($this->acmeMember, $this->acme)->getJson("/api/v1/users/{$karim->username}")->assertOk()
            ->assertJsonPath('data.is_ai', true)->assertJsonPath('data.name', 'Karim Gold Desk');
        $this->as($this->acmeMember, $this->acme)->getJson("/api/v1/posts/{$post->id}")->assertOk()->assertJsonPath('data.is_ai', true);
        $feed = $this->as($this->acmeMember, $this->acme)->getJson('/api/v1/feed')->assertOk()->json('data');
        $this->assertContains($post->id, array_column($feed, 'id'));

        // In Globex: none of it exists.
        $this->as($this->globexMember, $this->globex)->getJson("/api/v1/users/{$karim->username}")->assertNotFound();
        $this->as($this->globexMember, $this->globex)->getJson("/api/v1/posts/{$post->id}")->assertNotFound();
        $feed = $this->as($this->globexMember, $this->globex)->getJson('/api/v1/feed')->assertOk()->json('data');
        $this->assertNotContains($post->id, array_column($feed, 'id'));
        $found = $this->as($this->globexMember, $this->globex)->getJson('/api/v1/search/users?q=Karim')->json('data') ?? [];
        $this->assertSame([], $found);

        // The database itself refuses, not only the application code.
        $seen = app(CurrentNetwork::class)->run($this->globex, fn () => [
            DB::table('users')->where('id', $karim->id)->count(),
            DB::table('posts')->where('id', $post->id)->count(),
        ]);
        $this->assertSame([0, 0], $seen);
    }

    public function test_they_are_never_counted_or_listed_as_members(): void
    {
        $this->acmeAccounts(count: 3);
        $this->acmeMember->forceFill(['role' => 'network_admin'])->save();

        $this->onNetwork($this->acme)->getJson('/api/v1/network')->assertOk()
            ->assertJsonPath('data.people_count', 1)->assertJsonPath('data.ai_accounts_count', 5);
        // Globex sees neither more members nor Acme's AI accounts.
        $this->onNetwork($this->globex)->getJson('/api/v1/network')->assertOk()
            ->assertJsonPath('data.people_count', 1)->assertJsonPath('data.ai_accounts_count', 0);

        $this->as($this->acmeMember, $this->acme)->getJson('/api/v1/manage/overview')->assertOk()
            ->assertJsonPath('data.people', 1)->assertJsonPath('data.daily.13.joined', 1)
            ->assertJsonPath('data.ai.accounts', 5)->assertJsonPath('data.ai.own_accounts', 5)
            ->assertJsonCount(1, 'data.recent_members');
        $this->as($this->acmeMember, $this->acme)->getJson('/api/v1/manage/members')->assertOk()->assertJsonPath('meta.total', 1);

        // An AI account cannot be turned into an administrator through the members screen.
        $ai = User::query()->where('network_id', $this->acme->id)->where('is_ai', true)->first();
        $this->as($this->acmeMember, $this->acme)->patchJson("/api/v1/manage/members/{$ai->id}", ['role' => 'network_admin'])->assertNotFound();

        $this->asOwner()->getJson("/api/admin/v1/networks/{$this->acme->id}")->assertOk()
            ->assertJsonPath('data.people_count', 1)->assertJsonPath('data.own_ai_accounts_count', 5);
        $this->asOwner()->getJson('/api/admin/v1/overview')->assertOk()->assertJsonPath('data.people', 2)->assertJsonPath('data.ai_accounts', 5);
    }

    // --- The engine ------------------------------------------------------------

    public function test_the_engine_keeps_everything_they_do_inside_their_network(): void
    {
        [$karim, $nadia] = $this->acmeAccounts()->all();
        $shared = User::factory()->ai()->create();
        $shared->interests()->sync($karim->interests()->pluck('interests.id'));

        $acmePost = app(PostPublisher::class)->publish($this->acmeMember, 'Is anyone else watching the metals desk today?');
        $globexPost = app(PostPublisher::class)->publish($this->globexMember, 'Globex members only: our view on the metals desk.');
        $sharedPost = app(PostPublisher::class)->publish($shared, 'A shared note on supply, seen by every network.');

        // Posts, replies, likes and reposts, many times over.
        foreach (range(1, 12) as $round) {
            foreach ([$karim, $nadia] as $account) {
                foreach (['post', 'reply', 'like', 'repost', 'follow'] as $type) {
                    RunPersonaAction::dispatchSync($account->id, $type);
                }
            }
        }

        $written = Post::query()->whereIn('user_id', [$karim->id, $nadia->id])->get();
        $this->assertGreaterThan(4, $written->count());
        // Every single thing they wrote belongs to Acme, including replies to the shared post.
        $this->assertSame([$this->acme->id], $written->pluck('network_id')->unique()->values()->all());
        $this->assertTrue($written->every(fn (Post $post) => $post->is_ai));

        // Nothing of Globex's was touched: no reply, like, repost or follow.
        $this->assertSame(0, Post::query()->where('reply_to_id', $globexPost->id)->orWhere('repost_of_id', $globexPost->id)->count());
        $this->assertSame(0, DB::table('likes')->where('post_id', $globexPost->id)->count());
        $this->assertSame(0, DB::table('follows')->whereIn('follower_id', [$karim->id, $nadia->id])->where('followed_id', $this->globexMember->id)->count());
        $this->assertSame(0, (int) $globexPost->fresh()->likes_count + (int) $globexPost->fresh()->replies_count);

        // Their likes on the shared post count for Acme only.
        $this->assertSame(0, (int) $sharedPost->fresh()->likes_count);
        $this->assertSame(0, (int) DB::table('post_network_stats')->where('post_id', $sharedPost->id)->where('network_id', $this->globex->id)->sum('likes_count'));

        // They did engage with their own network's member.
        $this->assertGreaterThan(0, Post::query()->where('reply_to_id', $acmePost->id)->count() + DB::table('likes')->where('post_id', $acmePost->id)->count());

        // The action log names the network.
        $this->assertSame([$this->acme->id], AiAction::query()->whereIn('user_id', [$karim->id, $nadia->id])
            ->where('status', AiAction::PUBLISHED)->pluck('network_id')->unique()->values()->all());
    }

    public function test_an_ai_follower_is_never_shown_as_a_person(): void
    {
        [$karim] = $this->acmeAccounts()->all();
        $shared = User::factory()->ai()->create();

        app(Engagement::class)->follow($karim, $this->acmeMember);
        app(Engagement::class)->follow($karim, $shared);

        $member = $this->acmeMember->fresh();
        $this->assertSame(1, (int) $member->followers_count);
        $this->assertSame(0, (int) $member->human_followers_count);
        // Nothing lands in the per-network rows, which hold people only.
        $this->assertSame(0, DB::table('user_network_stats')->where('user_id', $shared->id)->count());
    }

    public function test_a_suspended_network_silences_its_ai_accounts(): void
    {
        [$karim] = $this->acmeAccounts()->all();
        // Only Karim is due. A new account's first action is staggered at
        // random and can land on "now", so the others are pinned to later.
        DB::table('users')->where('is_ai', true)->update(['ai_next_action_at' => now()->addHour()]);
        DB::table('users')->where('id', $karim->id)->update(['ai_next_action_at' => now()->subMinute()]);

        app(NetworkProvisioner::class)->suspend($this->acme);

        $this->assertSame(0, app(Planner::class)->tick(sync: true)['woken']);
        RunPersonaAction::dispatchSync($karim->id, 'post');
        $this->assertSame(0, Post::query()->where('user_id', $karim->id)->count());

        app(NetworkProvisioner::class)->reactivate($this->acme);
        $this->assertSame(1, app(Planner::class)->tick(sync: true)['woken']);
    }

    public function test_their_text_is_paid_for_with_the_networks_own_key_when_it_has_one(): void
    {
        [$karim] = $this->acmeAccounts()->all();

        app(PersonaActions::class)->post($karim);
        $this->assertFalse((bool) AiAction::query()->where('user_id', $karim->id)->latest('id')->value('own_key'));

        // With the daily budget used up, the platform pays for nothing more.
        config(['ai.daily_budget_usd' => 0]);
        app(Settings::class)->set('ai.daily_budget_usd', 0);
        $this->assertSame('budget', app(PersonaActions::class)->post($karim)->reason);
    }

    // --- Pausing and removing --------------------------------------------------

    public function test_the_owner_can_pause_and_delete_an_account_and_the_counts_stay_right(): void
    {
        [$karim, $nadia] = $this->acmeAccounts()->all();
        $publisher = app(PostPublisher::class);
        $engagement = app(Engagement::class);
        $shared = User::factory()->ai()->create();

        $memberPost = $publisher->publish($this->acmeMember, 'A post by a member.');
        $sharedPost = $publisher->publish($shared, 'A shared post.');
        $own = $publisher->publish($karim, 'A post of its own.');
        $publisher->publish($karim, 'A reply to the member.', $memberPost);
        $publisher->publish($karim, 'A reply to the shared post.', $sharedPost);
        $memberReply = $publisher->publish($this->acmeMember, 'A member replying to the AI account.', $own);
        $engagement->like($karim, $memberPost);
        $engagement->like($karim, $sharedPost);
        $engagement->repost($karim, $memberPost);
        $engagement->follow($karim, $this->acmeMember);
        $engagement->follow($this->acmeMember, $karim);
        $engagement->like($nadia, $memberPost);
        AiAction::create(['user_id' => $karim->id, 'type' => 'post', 'status' => AiAction::PUBLISHED, 'cost_usd' => 0.25, 'network_id' => $this->acme->id]);

        $url = "/api/admin/v1/networks/{$this->acme->id}/ai-accounts/{$karim->id}";

        $this->asOwner()->patchJson($url, ['paused' => true])->assertOk()->assertJsonPath('data.paused', true);
        DB::table('users')->where('id', $karim->id)->update(['ai_next_action_at' => now()->subMinute()]);
        DB::table('users')->whereIn('id', [$nadia->id, $shared->id])->update(['ai_next_action_at' => now()->addDay()]);
        $this->assertSame(0, app(Planner::class)->tick(sync: true)['woken']);

        // The other network's address cannot be used to reach it.
        $this->asOwner()->deleteJson("/api/admin/v1/networks/{$this->globex->id}/ai-accounts/{$karim->id}")->assertNotFound();

        $this->asOwner()->deleteJson($url)->assertOk()->assertJsonPath('data.total', 1);

        $this->assertNull(User::query()->find($karim->id));
        $this->assertSame(0, Post::withTrashed()->where('user_id', $karim->id)->count());

        // What it added to others is taken back; what others did is untouched.
        $memberPost->refresh();
        $this->assertSame(1, (int) $memberPost->likes_count); // Nadia's like remains
        $this->assertSame(0, (int) $memberPost->replies_count);
        $this->assertSame(0, (int) $memberPost->reposts_count);
        $stats = DB::table('post_network_stats')->where('post_id', $sharedPost->id)->where('network_id', $this->acme->id)->first();
        $this->assertSame([0, 0], [(int) $stats->likes_count, (int) $stats->replies_count]);

        $member = $this->acmeMember->fresh();
        $this->assertSame([0, 0], [(int) $member->followers_count, (int) $member->following_count]);
        // The member's own reply is still theirs.
        $this->assertNotNull(Post::query()->find($memberReply->id));
        // And the spend it caused is still on the books.
        $this->assertSame(0.25, (float) AiAction::query()->whereNull('user_id')->sum('cost_usd'));
    }
}

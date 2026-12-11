<?php

namespace Tests\Feature;

use App\Ai\Persona\PersonaFactory;
use App\Models\Network;
use App\Models\PlatformAdmin;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Networks\NetworkProvisioner;
use App\Networks\NetworkWiper;
use App\Networks\OfficialAccount;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The two management levels: the platform owner over every network, and
 * each business's own team inside its own network and nowhere else.
 */
class BusinessManagementTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    private Network $cera;

    private Network $xyz;

    private User $admin;

    private User $operator;

    private User $member;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        Storage::fake('public');
        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);

        $provisioner = app(NetworkProvisioner::class);
        $this->cera = $provisioner->create('CeraWealth')['network'];
        $this->xyz = $provisioner->create('XYZ Trading')['network'];

        $person = fn (Network $network, string $role = 'user') => User::factory()->in($network)->create(['birthdate' => '1990-01-01', 'role' => $role]);
        $this->admin = $person($this->cera, 'network_admin');
        $this->operator = $person($this->cera, 'operator');
        $this->member = $person($this->cera);
        $this->other = $person($this->cera);
    }

    /** A request as one account, at its own network's address unless told otherwise. */
    private function as(User $user, ?Network $at = null): static
    {
        $this->app['auth']->forgetGuards();
        $slug = ($at ?? Network::find($user->network_id))->slug;

        return $this->actingAs($user)->withHeader('X-Network', $slug);
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    private function write(User $author, string $body, ?Post $parent = null): Post
    {
        return app(PostPublisher::class)->publish($author, $body, $parent);
    }

    // --- The business's own account ------------------------------------------------

    public function test_every_network_has_an_official_account_that_is_not_a_member(): void
    {
        $official = OfficialAccount::for($this->cera);

        $this->assertSame('CeraWealth', $official->name);
        $this->assertSame('cerawealth', $official->username);
        $this->assertTrue($official->is_official);
        $this->assertFalse($official->is_ai);
        $this->assertNull($official->getAttributes()['email']);
        $this->assertSame($official->id, OfficialAccount::for($this->cera)->id);
        $this->assertNotSame($official->id, OfficialAccount::for($this->xyz)->id);

        // Not counted or listed among members, and not a role anyone can change.
        $this->as($this->admin)->getJson('/api/v1/manage/members')->assertOk()->assertJsonPath('meta.total', 4);
        $this->as($this->admin)->patchJson("/api/v1/manage/members/{$official->id}", ['suspended' => true])->assertNotFound();
        // Members see it as the business's account.
        $this->as($this->member)->getJson('/api/v1/users/cerawealth')->assertOk()->assertJsonPath('data.is_official', true)->assertJsonPath('data.is_ai', false);

        // It follows the business when the business is renamed.
        $this->cera->update(['name' => 'Cera Wealth Partners']);
        $this->assertSame('Cera Wealth Partners', OfficialAccount::for($this->cera->fresh())->name);
    }

    public function test_the_team_publishes_and_replies_as_the_business_and_pins_an_announcement(): void
    {
        $question = $this->write($this->member, 'Is the office open on Friday?');

        // An operator answers under the member's post, as the business.
        $this->as($this->operator)->postJson('/api/v1/manage/posts', ['body' => 'Yes, until five.', 'reply_to_id' => $question->id])
            ->assertCreated()->assertJsonPath('data.author.is_official', true)->assertJsonPath('data.is_reply', true);
        $this->assertSame(1, (int) $question->fresh()->replies_count);

        // An administrator publishes an announcement and pins it.
        $announcement = $this->as($this->admin)->postJson('/api/v1/manage/posts', ['body' => 'New: weekly market notes every Monday.', 'pin' => true])
            ->assertCreated()->assertJsonPath('data.pinned', true)->json('data.id');
        $this->write($this->other, 'A later post by a member.');

        // Every member gets it at the top of the first page, once.
        $feed = $this->as($this->member)->getJson('/api/v1/feed')->assertOk();
        $feed->assertJsonPath('pinned.id', $announcement)->assertJsonPath('pinned.author.is_official', true)->assertJsonPath('pinned.author.name', 'CeraWealth');
        $this->assertNotContains($announcement, collect($feed->json('data'))->pluck('id')->all());

        // Unpinned, it is an ordinary post again.
        $this->as($this->operator)->putJson('/api/v1/manage/pinned', ['post_id' => null])->assertOk();
        $feed = $this->as($this->member)->getJson('/api/v1/feed');
        $feed->assertJsonPath('pinned', null);
        $this->assertContains($announcement, collect($feed->json('data'))->pluck('id')->all());

        // A member cannot do any of it.
        $this->as($this->member)->postJson('/api/v1/manage/posts', ['body' => 'Not staff.'])->assertForbidden();
        $this->as($this->member)->putJson('/api/v1/manage/pinned', ['post_id' => $question->id])->assertForbidden();
    }

    public function test_the_team_sees_everything_members_wrote_and_can_filter_it(): void
    {
        $first = $this->write($this->member, 'Thoughts on gold this week?');
        $this->write($this->other, 'Watching the dollar instead.', $first);
        app(PersonaFactory::class)->create(1);
        $this->as($this->admin)->postJson('/api/v1/manage/posts', ['body' => 'Welcome to the community.']);
        $this->write(User::factory()->in($this->xyz)->create(), 'A post at XYZ.');

        $all = $this->as($this->operator)->getJson('/api/v1/manage/posts')->assertOk();
        $all->assertJsonPath('meta.total', 3)->assertJsonPath('business.username', 'cerawealth');
        $this->assertNotContains('A post at XYZ.', collect($all->json('data'))->pluck('body')->all());

        $this->as($this->operator)->getJson('/api/v1/manage/posts?kind=replies')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.body', 'Watching the dollar instead.');
        $this->as($this->operator)->getJson('/api/v1/manage/posts?kind=business')->assertJsonPath('meta.total', 1);
        $this->as($this->operator)->getJson('/api/v1/manage/posts?q=gold')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $first->id);

        // Removing a member's post.
        $this->as($this->operator)->deleteJson("/api/v1/manage/posts/{$first->id}")->assertOk();
        $this->assertSoftDeleted('posts', ['id' => $first->id]);
    }

    public function test_members_message_the_business_and_whoever_is_on_shift_answers(): void
    {
        $conversation = $this->as($this->member)->postJson('/api/v1/conversations', ['username' => 'cerawealth'])->assertOk()->assertJsonPath('data.assisted', true)->json('data.id');
        $this->as($this->member)->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => 'How do I change my email address?'])->assertSuccessful();

        // It waits in the team's console, and shows on their badges.
        $this->as($this->operator)->getJson('/api/v1/manage/badges')->assertOk()->assertJsonPath('data.messages', 1);
        $this->as($this->operator)->getJson('/api/v1/console/conversations')->assertOk()->assertJsonPath('data.0.id', $conversation)->assertJsonPath('data.0.persona.is_official', true);

        $this->as($this->operator)->postJson("/api/v1/console/conversations/{$conversation}/reply", ['body' => 'In Settings, under Account.'])->assertSuccessful();
        $this->as($this->operator)->getJson('/api/v1/manage/badges')->assertJsonPath('data.messages', 0);

        // The member sees the answer from the business, marked as written by a person.
        $thread = $this->as($this->member)->getJson("/api/v1/conversations/{$conversation}")->assertOk();
        $answer = collect($thread->json('messages'))->last();
        $this->assertSame('In Settings, under Account.', $answer['body']);
        $this->assertTrue($answer['human_assisted']);

        // The conversation can be handed to a colleague.
        $this->as($this->admin)->putJson("/api/v1/console/conversations/{$conversation}/assignee", ['operator_id' => $this->operator->id])->assertOk();
    }

    // --- Reports and moderation ----------------------------------------------------

    public function test_members_report_posts_and_the_team_settles_them(): void
    {
        $spam = $this->write($this->other, 'Guaranteed returns, message me now.');
        $fine = $this->write($this->other, 'Quiet day on the markets.');

        $this->as($this->member)->postJson("/api/v1/posts/{$spam->id}/report", ['reason' => 'scam', 'note' => 'Looks like a scam.'])->assertCreated();
        $this->as($this->member)->postJson("/api/v1/posts/{$spam->id}/report", ['reason' => 'spam'])->assertCreated();
        $this->as($this->admin)->postJson("/api/v1/posts/{$spam->id}/report", ['reason' => 'scam'])->assertCreated();
        $this->as($this->member)->postJson("/api/v1/posts/{$fine->id}/report", ['reason' => 'other'])->assertCreated();
        // One report per member per post, a reason is required, and nobody reports themselves.
        $this->assertSame(3, Report::count());
        $this->as($this->member)->postJson("/api/v1/posts/{$fine->id}/report", ['reason' => 'nonsense'])->assertStatus(422);
        $this->as($this->other)->postJson("/api/v1/posts/{$spam->id}/report", ['reason' => 'spam'])->assertStatus(422);

        $queue = $this->as($this->operator)->getJson('/api/v1/manage/reports')->assertOk()->assertJsonCount(2, 'data');
        $entry = collect($queue->json('data'))->firstWhere('post.id', $spam->id);
        $this->assertSame(2, $entry['count']);
        $this->assertSame('Looks like a scam.', collect($entry['reports'])->firstWhere('reason', 'scam')['note'] ?? collect($entry['reports'])->pluck('note')->filter()->first());
        $this->assertTrue($entry['post']['author']['is_member']);
        $this->as($this->operator)->getJson('/api/v1/manage/badges')->assertJsonPath('data.reports', 2);

        // Nothing wrong with one of them.
        $this->as($this->operator)->postJson("/api/v1/manage/reports/{$fine->id}", ['action' => 'dismiss'])->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->assertNotNull(Post::find($fine->id));

        // The other is removed and its author suspended and signed out.
        $this->other->createToken('web');
        $this->as($this->operator)->postJson("/api/v1/manage/reports/{$spam->id}", ['action' => 'remove_suspend'])->assertOk()
            ->assertJsonPath('data.status', 'removed')->assertJsonPath('data.suspended', true);
        $this->assertSoftDeleted('posts', ['id' => $spam->id]);
        $this->assertNotNull($this->other->fresh()->suspended_at);
        $this->assertSame(0, $this->other->tokens()->count());

        $this->as($this->operator)->getJson('/api/v1/manage/reports')->assertJsonCount(0, 'data');
        $this->as($this->operator)->getJson('/api/v1/manage/reports?status=settled')->assertJsonCount(2, 'data');
        $this->as($this->operator)->postJson("/api/v1/manage/reports/{$spam->id}", ['action' => 'dismiss'])->assertNotFound();
        $this->as($this->member)->getJson('/api/v1/manage/reports')->assertForbidden();
    }

    public function test_a_report_about_a_shared_profiles_post_goes_up_to_the_platform_owner(): void
    {
        $shared = app(PersonaFactory::class)->create(1)->first();
        $post = $this->write($shared, 'A shared post every network sees.');
        $xyzMember = User::factory()->in($this->xyz)->create(['birthdate' => '1990-01-01']);

        $this->as($this->member)->postJson("/api/v1/posts/{$post->id}/report", ['reason' => 'wrong', 'note' => 'Misleading.'])->assertCreated();
        $this->as($xyzMember)->postJson("/api/v1/posts/{$post->id}/report", ['reason' => 'abuse'])->assertCreated();

        // Each business sees only its own members' report.
        $this->as($this->operator)->getJson('/api/v1/manage/reports')->assertJsonCount(1, 'data')->assertJsonPath('data.0.count', 1)->assertJsonPath('data.0.post.shared', true);

        // The business cannot delete a post that belongs to every network: it is passed up.
        $this->as($this->operator)->postJson("/api/v1/manage/reports/{$post->id}", ['action' => 'remove'])->assertOk()->assertJsonPath('data.status', 'escalated');
        $this->assertNotNull(Post::find($post->id));

        $this->asOwner()->getJson('/api/admin/v1/reports')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.post.id', $post->id)->assertJsonPath('data.0.networks', ['CeraWealth']);
        $this->asOwner()->postJson("/api/admin/v1/reports/{$post->id}", ['action' => 'remove'])->assertOk();
        $this->assertSoftDeleted('posts', ['id' => $post->id]);
        $this->asOwner()->getJson('/api/admin/v1/reports')->assertJsonCount(0, 'data');
    }

    // --- Notifications ---------------------------------------------------------------

    public function test_the_team_is_told_what_is_new_since_they_last_looked(): void
    {
        $this->travel(5)->seconds();
        $this->operator->forceFill(['staff_seen_at' => now()])->save();
        $this->travel(5)->seconds();

        $post = $this->write($this->member, 'First question of the day.');
        $this->write($this->other, 'Same question here.', $post);
        $this->write($this->operator, 'My own post is not news to me.');
        $newcomer = User::factory()->in($this->cera)->create(['birthdate' => '1990-01-01']);
        $this->as($this->member)->postJson("/api/v1/posts/{$this->write($this->other, 'Dubious.')->id}/report", ['reason' => 'spam']);
        $chat = $this->as($this->member)->postJson('/api/v1/conversations', ['username' => 'cerawealth'])->json('data.id');
        $this->as($this->member)->postJson("/api/v1/conversations/{$chat}/messages", ['body' => 'Hello?']);

        $activity = $this->as($this->operator)->getJson('/api/v1/manage/activity')->assertOk();
        $activity->assertJsonPath('data.counts', ['posts' => 2, 'replies' => 1, 'members' => 1, 'messages' => 1, 'reports' => 1, 'questions' => 0]);
        $this->as($this->operator)->getJson('/api/v1/manage/badges')->assertJsonPath('data', ['activity' => 4, 'messages' => 1, 'reports' => 1]);

        $items = collect($activity->json('data.items'));
        $this->assertEqualsCanonicalizing(['post', 'reply', 'member', 'message', 'report'], $items->pluck('type')->unique()->values()->all());
        $this->assertSame($newcomer->username, $items->firstWhere('type', 'member')['who']['username']);
        $this->assertTrue($items->firstWhere('post_id', $post->id)['is_new']);

        // Looked at: posts and members are no longer new, but an unanswered message and an open report still are.
        $this->travel(5)->seconds();
        $this->as($this->operator)->postJson('/api/v1/manage/activity/seen')->assertOk();
        $this->as($this->operator)->getJson('/api/v1/manage/badges')->assertJsonPath('data', ['activity' => 0, 'messages' => 1, 'reports' => 1]);
        // Each member of staff has their own marker.
        $this->as($this->admin)->getJson('/api/v1/manage/badges')->assertJsonPath('data.messages', 1)->assertJsonPath('data.reports', 1);
    }

    // --- Who may do what inside a business -----------------------------------------

    public function test_operators_handle_members_and_content_but_roles_and_settings_stay_with_administrators(): void
    {
        // An operator can suspend and reinstate a member.
        $this->as($this->operator)->patchJson("/api/v1/manage/members/{$this->member->id}", ['suspended' => true])->assertOk()->assertJsonPath('data.suspended', true);
        $this->as($this->operator)->patchJson("/api/v1/manage/members/{$this->member->id}", ['suspended' => false])->assertOk();
        // But not change roles, touch a colleague, or reach the business's settings.
        $this->as($this->operator)->patchJson("/api/v1/manage/members/{$this->member->id}", ['role' => 'operator'])->assertForbidden();
        $this->as($this->operator)->patchJson("/api/v1/manage/members/{$this->admin->id}", ['suspended' => true])->assertForbidden();
        $this->as($this->operator)->getJson('/api/v1/manage/network')->assertForbidden();
        $this->as($this->operator)->patchJson('/api/v1/manage/network', ['headline' => 'Mine now'])->assertForbidden();

        // An administrator assigns the roles.
        $this->as($this->admin)->patchJson("/api/v1/manage/members/{$this->member->id}", ['role' => 'operator'])->assertOk()->assertJsonPath('data.role', 'operator');
        $this->as($this->member->fresh())->getJson('/api/v1/manage/posts')->assertOk();
    }

    // --- One business never reaches into another ------------------------------------

    public function test_a_business_team_cannot_see_or_touch_another_business(): void
    {
        $xyzAdmin = User::factory()->in($this->xyz)->create(['birthdate' => '1990-01-01', 'role' => 'network_admin']);
        $xyzMember = User::factory()->in($this->xyz)->create(['birthdate' => '1990-01-01']);
        $xyzPost = $this->write($xyzMember, 'Private to XYZ.');
        $this->as($xyzMember)->postJson("/api/v1/posts/{$xyzPost->id}/report", ['reason' => 'other']);
        $xyzReported = $this->write($xyzAdmin, 'Reported at XYZ.');
        $this->as($xyzMember)->postJson("/api/v1/posts/{$xyzReported->id}/report", ['reason' => 'spam'])->assertCreated();
        $chat = $this->as($xyzMember)->postJson('/api/v1/conversations', ['username' => OfficialAccount::for($this->xyz)->username])->json('data.id');
        $this->as($xyzMember)->postJson("/api/v1/conversations/{$chat}/messages", ['body' => 'A private question for XYZ.']);

        // CeraWealth's administrator, at CeraWealth's address, sees none of it.
        $cera = fn () => $this->as($this->admin);
        $this->assertSame(0, $cera()->getJson('/api/v1/manage/posts')->json('meta.total'));
        $cera()->getJson('/api/v1/manage/reports')->assertJsonCount(0, 'data');
        $cera()->getJson('/api/v1/manage/badges')->assertJsonPath('data', ['activity' => 0, 'messages' => 0, 'reports' => 0]);
        $cera()->getJson('/api/v1/console/conversations')->assertJsonCount(0, 'data');
        $this->assertNotContains($xyzMember->id, collect($cera()->getJson('/api/v1/manage/members')->json('data'))->pluck('id')->all());
        $this->assertEmpty(collect($cera()->getJson('/api/v1/manage/activity')->json('data.items'))->where('who.username', $xyzMember->username)->all());

        // And cannot act on any of it, even knowing the ids.
        $cera()->deleteJson("/api/v1/manage/posts/{$xyzPost->id}")->assertNotFound();
        $cera()->putJson('/api/v1/manage/pinned', ['post_id' => $xyzPost->id])->assertNotFound();
        $cera()->postJson('/api/v1/manage/posts', ['body' => 'Reaching in.', 'reply_to_id' => $xyzPost->id])->assertNotFound();
        $cera()->postJson("/api/v1/manage/reports/{$xyzReported->id}", ['action' => 'remove'])->assertNotFound();
        $cera()->patchJson("/api/v1/manage/members/{$xyzMember->id}", ['suspended' => true])->assertNotFound();
        $cera()->getJson("/api/v1/console/conversations/{$chat}")->assertNotFound();
        $cera()->postJson("/api/v1/console/conversations/{$chat}/reply", ['body' => 'Hello from the wrong business.'])->assertNotFound();
        $cera()->getJson("/api/v1/posts/{$xyzPost->id}")->assertNotFound();

        // Their sign-in is worthless at the other business's address, and on the platform dashboard.
        $this->as($this->admin, $this->xyz)->getJson('/api/v1/manage/posts')->assertUnauthorized();
        $this->as($this->admin, $this->xyz)->getJson('/api/v1/feed')->assertUnauthorized();
        $this->as($this->admin)->getJson('/api/admin/v1/networks')->assertUnauthorized();

        // Nothing at XYZ changed.
        $this->assertNotNull(Post::find($xyzPost->id));
        $this->assertNull($xyzMember->fresh()->suspended_at);
        $this->assertSame(1, Report::query()->where('network_id', $this->xyz->id)->where('status', 'open')->where('post_id', $xyzReported->id)->count());
    }

    // --- The platform owner ----------------------------------------------------------

    public function test_the_owner_assigns_administrators_and_operators_to_any_business(): void
    {
        $this->asOwner()->getJson("/api/admin/v1/networks/{$this->cera->id}/staff")->assertOk()->assertJsonCount(2, 'data.staff');

        $team = $this->asOwner()->postJson("/api/admin/v1/networks/{$this->cera->id}/staff", ['email' => 'sara@cerawealth.com', 'name' => 'Sara', 'role' => 'operator'])
            ->assertCreated()->assertJsonCount(3, 'data.staff');
        $sara = collect($team->json('data.staff'))->firstWhere('email', 'sara@cerawealth.com');
        $this->assertSame('operator', $sara['role']);
        $this->assertTrue($sara['pending']);
        $this->assertSame($this->cera->id, User::find($sara['id'])->network_id);
        // The same person can be on another business's team with the same email: they are separate accounts.
        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->xyz->id}/staff", ['email' => 'sara@cerawealth.com', 'role' => 'network_admin'])->assertCreated();
        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->cera->id}/staff", ['email' => 'sara@cerawealth.com', 'role' => 'operator'])->assertStatus(422);

        // Promote, and take off the team.
        $this->asOwner()->patchJson("/api/admin/v1/networks/{$this->cera->id}/staff/{$sara['id']}", ['role' => 'network_admin'])->assertOk();
        $this->assertSame('network_admin', User::find($sara['id'])->role);
        $this->asOwner()->patchJson("/api/admin/v1/networks/{$this->cera->id}/staff/{$this->operator->id}", ['role' => 'user'])->assertOk()->assertJsonCount(2, 'data.staff');
        $this->as($this->operator->fresh())->getJson('/api/v1/manage/posts')->assertForbidden();
        // An account of another business cannot be reached through this one.
        $this->asOwner()->patchJson("/api/admin/v1/networks/{$this->xyz->id}/staff/{$this->admin->id}", ['role' => 'user'])->assertNotFound();
    }

    public function test_the_owner_can_step_into_any_business_dashboard_with_a_one_time_link(): void
    {
        $url = $this->asOwner()->postJson("/api/admin/v1/networks/{$this->cera->id}/enter")->assertOk()->json('data.url');
        $this->assertStringContainsString('cerawealth', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        // The code is for CeraWealth only.
        $this->app['auth']->forgetGuards();
        $this->withHeader('X-Network', $this->xyz->slug)->postJson('/api/v1/auth/handoff', ['code' => $query['code']])->assertUnauthorized();

        // A fresh one, used at the right address, signs the owner in as an administrator there.
        $url = $this->asOwner()->postJson("/api/admin/v1/networks/{$this->cera->id}/enter")->json('data.url');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->app['auth']->forgetGuards();
        $signedIn = $this->withHeader('X-Network', 'cerawealth')->postJson('/api/v1/auth/handoff', ['code' => $query['code']])->assertOk()->assertJsonPath('user.role', 'network_admin');
        $token = $signedIn->json('token');

        // Once only.
        $this->withHeader('X-Network', 'cerawealth')->postJson('/api/v1/auth/handoff', ['code' => $query['code']])->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withHeader('X-Network', 'cerawealth')->withToken($token)->getJson('/api/v1/manage/posts')->assertOk();
        $this->withHeader('X-Network', 'cerawealth')->withToken($token)->getJson('/api/v1/manage/network')->assertOk();

        // The account behind it is invisible to the business and its members.
        $hidden = User::query()->where('network_id', $this->cera->id)->where('is_hidden', true)->sole();
        $this->assertNotContains($hidden->id, collect($this->as($this->admin)->getJson('/api/v1/manage/members')->json('data'))->pluck('id')->all());
        $this->assertNotContains($hidden->username, collect($this->as($this->member)->getJson('/api/v1/search?q=owner')->json('users') ?? [])->pluck('username')->all());
        $this->asOwner()->getJson("/api/admin/v1/networks/{$this->cera->id}/staff")->assertJsonCount(2, 'data.staff');
        $this->asOwner()->getJson("/api/admin/v1/networks/{$this->cera->id}")->assertJsonPath('data.people_count', 4);
        // The same hidden account is reused next time.
        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->cera->id}/enter")->assertOk();
        $this->assertSame(1, User::query()->where('network_id', $this->cera->id)->where('is_hidden', true)->count());
    }

    public function test_the_owner_can_delete_a_business_network_entirely(): void
    {
        $shared = app(PersonaFactory::class)->create(1)->first();
        $sharedPost = $this->write($shared, 'Seen by every network.');
        $this->write($this->member, 'A reply at CeraWealth.', $sharedPost);
        $this->write($this->member, 'A CeraWealth post.');
        $xyzMember = User::factory()->in($this->xyz)->create(['birthdate' => '1990-01-01']);
        $xyzPost = $this->write($xyzMember, 'An XYZ post.');

        $before = Network::count();
        $this->asOwner()->deleteJson("/api/admin/v1/networks/{$this->cera->id}", ['confirm' => $this->xyz->slug])->assertStatus(422);
        $this->asOwner()->deleteJson("/api/admin/v1/networks/{$this->cera->id}")->assertStatus(422);
        $this->as($this->admin)->deleteJson("/api/admin/v1/networks/{$this->cera->id}", ['confirm' => 'cerawealth'])->assertUnauthorized();
        $this->assertNotNull(Network::find($this->cera->id));

        $this->asOwner()->deleteJson("/api/admin/v1/networks/{$this->cera->id}", ['confirm' => 'cerawealth'])->assertOk();

        $this->assertNull(Network::find($this->cera->id));
        $this->assertSame(0, DB::table('users')->where('network_id', $this->cera->id)->count());
        $this->assertSame(0, DB::table('posts')->where('network_id', $this->cera->id)->count());
        // The other business and the shared profiles are untouched, and the totals are right.
        $this->assertNotNull(Post::find($xyzPost->id));
        $this->assertNotNull(Post::find($sharedPost->id));
        $this->assertSame(0, (int) DB::table('post_network_stats')->where('post_id', $sharedPost->id)->sum('replies_count'));
        $this->asOwner()->getJson('/api/admin/v1/networks')->assertJsonCount($before - 1, 'data');
        // Its address is free to use again.
        $this->assertSame('cerawealth', app(NetworkProvisioner::class)->create('CeraWealth')['network']->slug);
    }
}

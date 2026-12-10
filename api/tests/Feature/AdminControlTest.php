<?php

namespace Tests\Feature;

use App\Ai\Avatars\AvatarLibrary;
use App\Ai\Avatars\AvatarPlan;
use App\Ai\Persona\PersonaFactory;
use App\Jobs\GenerateAvatars;
use App\Models\AvatarBatch;
use App\Models\AvatarPhoto;
use App\Models\Network;
use App\Models\PlatformAdmin;
use App\Models\Post;
use App\Models\User;
use App\Networks\NetworkPersonas;
use App\Networks\NetworkWiper;
use App\Platform\Settings;
use App\Social\Engagement;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The owner's bulk controls: deleting a network's data, and the photo library. */
class AdminControlTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    private Network $acme;

    private Network $globex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        Storage::fake('public');
        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);
        $this->acme = Network::factory()->create(['slug' => 'acme']);
        $this->globex = Network::factory()->create(['slug' => 'globex']);
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    /** Every total in the database, to compare before and after. */
    private function totals(): array
    {
        return [
            'posts' => DB::table('posts')->orderBy('id')->get(['id', 'likes_count', 'replies_count', 'reposts_count'])->map(fn ($r) => (array) $r)->all(),
            'users' => DB::table('users')->orderBy('id')->get(['id', 'posts_count', 'followers_count', 'human_followers_count', 'following_count'])->map(fn ($r) => (array) $r)->all(),
            'post_stats' => DB::table('post_network_stats')->orderBy('post_id')->orderBy('network_id')->get()->map(fn ($r) => (array) $r)
                ->filter(fn ($r) => $r['likes_count'] + $r['replies_count'] + $r['reposts_count'] > 0)->values()->all(),
            'user_stats' => DB::table('user_network_stats')->orderBy('user_id')->orderBy('network_id')->get()->map(fn ($r) => (array) $r)
                ->filter(fn ($r) => $r['posts_count'] + $r['followers_count'] > 0)->values()->all(),
        ];
    }

    /**
     * Two networks with members and their own automated profiles, a shared
     * pool, and posts, replies, likes, reposts and follows across all of it,
     * made through the same code the product uses.
     *
     * @return array<string, mixed>
     */
    private function busyPlatform(): array
    {
        $publish = app(PostPublisher::class);
        $engage = app(Engagement::class);

        $shared = app(PersonaFactory::class)->create(4);
        $acmeAi = app(NetworkPersonas::class)->create($this->acme, ['Karim Gold Desk', 'Nadia FX'], 0, ['gold-commodities'])['created'];
        $acmePeople = User::factory()->count(3)->in($this->acme)->create(['birthdate' => '1990-01-01']);
        $admin = User::factory()->in($this->acme)->create(['birthdate' => '1990-01-01', 'role' => 'network_admin']);
        $globexPeople = User::factory()->count(2)->in($this->globex)->create(['birthdate' => '1990-01-01']);

        $sharedPost = $publish->publish($shared[0], 'A shared thought about metals.');
        $sharedPost2 = $publish->publish($shared[1], 'Another shared thought.');
        $publish->publish($shared[2], 'Shared reply to shared.', $sharedPost);
        $acmePost = $publish->publish($acmePeople[0], 'Acme member post.');
        $acmeAiPost = $publish->publish($acmeAi[0], 'Acme desk note.');
        $globexPost = $publish->publish($globexPeople[0], 'Globex member post.');

        // Replies in every direction.
        $publish->publish($acmePeople[1], 'Member replies to a shared post.', $sharedPost);
        $publish->publish($shared[3], 'Shared profile replies to a member.', $acmePost);
        $thread = $publish->publish($acmeAi[1], 'Desk replies to a member.', $acmePost);
        $publish->publish($acmePeople[0], 'Member answers back.', $thread);
        $publish->publish($globexPeople[1], 'Globex replies to a shared post.', $sharedPost);
        $removed = $publish->publish($acmePeople[2], 'A reply that gets deleted.', $acmePost);
        $publish->delete($removed);

        foreach ([[$acmePeople[0], $sharedPost], [$acmePeople[1], $sharedPost], [$globexPeople[0], $sharedPost], [$shared[1], $sharedPost],
            [$acmeAi[0], $acmePost], [$acmePeople[1], $acmePost], [$shared[2], $acmePost], [$globexPeople[1], $globexPost], [$acmePeople[2], $acmeAiPost]] as [$who, $post]) {
            $engage->like($who, $post);
        }
        foreach ([[$acmePeople[2], $sharedPost2], [$shared[0], $sharedPost2], [$acmeAi[0], $acmePost], [$globexPeople[0], $sharedPost], [$acmePeople[1], $acmePost]] as [$who, $post]) {
            $engage->repost($who, $post);
        }
        foreach ([[$acmePeople[0], $shared[0]], [$acmePeople[1], $shared[0]], [$globexPeople[0], $shared[0]], [$shared[1], $shared[0]], [$acmeAi[0], $shared[0]],
            [$acmePeople[0], $acmePeople[1]], [$acmeAi[0], $acmePeople[0]], [$acmePeople[2], $acmeAi[1]], [$shared[2], $acmePeople[0]], [$globexPeople[1], $globexPeople[0]]] as [$who, $target]) {
            $engage->follow($who, $target);
        }

        return compact('shared', 'acmeAi', 'acmePeople', 'admin', 'globexPeople', 'sharedPost', 'acmePost', 'globexPost');
    }

    // --- Counting again ----------------------------------------------------------

    public function test_counting_again_agrees_with_the_totals_kept_as_things_happen(): void
    {
        $this->busyPlatform();
        $before = $this->totals();

        app(NetworkWiper::class)->recount();

        $this->assertSame($before, $this->totals());
    }

    // --- Deleting a network's data -----------------------------------------------

    public function test_all_posts_of_one_network_can_be_deleted_and_nothing_else_is_touched(): void
    {
        $world = $this->busyPlatform();

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/wipe", ['what' => 'posts', 'confirm' => 'acme'])
            ->assertOk()->assertJsonPath('data.deleted.posts', fn ($n) => $n >= 6);

        $this->assertSame(0, DB::table('posts')->where('network_id', $this->acme->id)->count());
        // Accounts stay, with nothing to their name.
        $this->assertSame(6, DB::table('users')->where('network_id', $this->acme->id)->count());
        $this->assertSame(0, (int) DB::table('users')->where('network_id', $this->acme->id)->sum('posts_count'));
        // The other network and the shared posts are as they were.
        $this->assertNotNull(Post::find($world['globexPost']->id));
        $this->assertNotNull(Post::find($world['sharedPost']->id));
        // Acme's members' replies under the shared post are gone from its count there; Globex's remains.
        $this->assertSame(0, (int) DB::table('post_network_stats')->where('post_id', $world['sharedPost']->id)->where('network_id', $this->acme->id)->value('replies_count'));
        $this->assertSame(1, (int) DB::table('post_network_stats')->where('post_id', $world['sharedPost']->id)->where('network_id', $this->globex->id)->value('replies_count'));
        // Their likes on the shared post were not posts, and stay.
        $this->assertSame(2, (int) DB::table('post_network_stats')->where('post_id', $world['sharedPost']->id)->where('network_id', $this->acme->id)->value('likes_count'));

        $after = $this->totals();
        app(NetworkWiper::class)->recount();
        $this->assertSame($after, $this->totals());
    }

    public function test_all_automated_profiles_of_one_network_can_be_deleted(): void
    {
        $world = $this->busyPlatform();
        $member = $world['acmePeople'][0];

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/wipe", ['what' => 'ai_accounts', 'confirm' => 'acme'])
            ->assertOk()->assertJsonPath('data.deleted.ai_accounts', 2)->assertJsonPath('data.deleted.members', 0);

        $this->assertSame(0, DB::table('users')->where('network_id', $this->acme->id)->where('is_ai', true)->count());
        $this->assertSame(4, DB::table('users')->where('network_id', $this->acme->id)->where('is_ai', false)->count());
        // The shared pool is not this network's to delete.
        $this->assertSame(4, DB::table('users')->whereNull('network_id')->where('is_ai', true)->count());
        // The member lost a follower and a like, and the numbers say so.
        $member->refresh();
        $this->assertSame(DB::table('follows')->where('followed_id', $member->id)->count(), $member->followers_count);
        $this->assertSame(DB::table('likes')->where('post_id', $world['acmePost']->id)->count(), (int) $world['acmePost']->fresh()->likes_count);
        $this->assertSame(DB::table('posts')->where('reply_to_id', $world['acmePost']->id)->whereNull('deleted_at')->count(), (int) $world['acmePost']->fresh()->replies_count);
    }

    public function test_all_members_can_be_deleted_but_the_networks_administrators_keep_their_sign_in(): void
    {
        $world = $this->busyPlatform();
        $shared = $world['shared'][0];

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/wipe", ['what' => 'members', 'confirm' => 'acme'])
            ->assertOk()->assertJsonPath('data.deleted.members', 3);

        $left = DB::table('users')->where('network_id', $this->acme->id)->where('is_ai', false)->pluck('id')->all();
        $this->assertSame([$world['admin']->id], $left);
        // The shared profile they followed now has only Globex's follower from people.
        $this->assertNull(DB::table('user_network_stats')->where('user_id', $shared->id)->where('network_id', $this->acme->id)->value('followers_count'));
        $this->assertSame(1, (int) DB::table('user_network_stats')->where('user_id', $shared->id)->where('network_id', $this->globex->id)->value('followers_count'));
        $this->assertSame(2, DB::table('users')->where('network_id', $this->globex->id)->count());
    }

    public function test_everything_in_a_network_can_be_deleted_and_the_network_itself_stays(): void
    {
        $this->busyPlatform();

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/wipe", ['what' => 'everything', 'confirm' => 'acme'])->assertOk();

        $this->assertSame(0, DB::table('posts')->where('network_id', $this->acme->id)->count());
        $this->assertSame(1, DB::table('users')->where('network_id', $this->acme->id)->count());
        $this->assertNotNull(Network::find($this->acme->id));
        $this->assertGreaterThan(0, DB::table('posts')->where('network_id', $this->globex->id)->count());
    }

    public function test_the_shared_pools_posts_or_profiles_can_be_deleted(): void
    {
        $world = $this->busyPlatform();

        $this->asOwner()->postJson('/api/admin/v1/profiles/wipe', ['what' => 'posts', 'confirm' => 'delete'])->assertOk()->assertJsonPath('data.deleted.posts', 5); // four posts and one repost
        $this->assertSame(0, DB::table('posts')->whereIn('user_id', collect($world['shared'])->pluck('id'))->count());
        $this->assertSame(4, DB::table('users')->whereNull('network_id')->where('is_ai', true)->count());
        // A member's reply to a deleted shared post stays as that member's own post.
        $this->assertSame(1, DB::table('posts')->where('user_id', $world['acmePeople'][1]->id)->whereNull('repost_of_id')->count());

        $this->asOwner()->postJson('/api/admin/v1/profiles/wipe', ['what' => 'profiles', 'confirm' => 'delete'])->assertOk()->assertJsonPath('data.deleted.profiles', 4);
        $this->assertSame(0, DB::table('users')->whereNull('network_id')->where('is_ai', true)->count());
        // Members who followed them are no longer following anyone who is gone.
        $member = $world['acmePeople'][0]->fresh();
        $this->assertSame(DB::table('follows')->where('follower_id', $member->id)->count(), $member->following_count);
    }

    public function test_deleting_needs_the_right_confirmation_and_the_owner(): void
    {
        $world = $this->busyPlatform();
        $posts = DB::table('posts')->count();

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/wipe", ['what' => 'posts', 'confirm' => 'globex'])->assertStatus(422);
        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/wipe", ['what' => 'posts'])->assertStatus(422);
        $this->asOwner()->postJson('/api/admin/v1/profiles/wipe', ['what' => 'profiles', 'confirm' => 'yes'])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->actingAs($world['admin'])->withHeader('X-Network', 'acme')
            ->postJson("/api/admin/v1/networks/{$this->acme->id}/wipe", ['what' => 'posts', 'confirm' => 'acme'])->assertUnauthorized();

        $this->assertSame($posts, DB::table('posts')->count());
    }

    // --- Moving and copying between networks ----------------------------------------

    /** Nothing may point from one network into another. */
    private function assertNoLinksAcrossNetworks(): void
    {
        $crossing = fn (string $sql) => (int) DB::selectOne("select count(*) as n from {$sql}")->n;

        foreach (['reply_to_id', 'root_id', 'repost_of_id'] as $link) {
            $this->assertSame(0, $crossing("posts p join posts t on t.id = p.{$link} where t.network_id is not null and p.network_id is distinct from t.network_id"), $link);
        }
        $this->assertSame(0, $crossing('likes l join users u on u.id = l.user_id join posts p on p.id = l.post_id where u.network_id is not null and p.network_id is not null and u.network_id <> p.network_id'));
        $this->assertSame(0, $crossing('follows f join users a on a.id = f.follower_id join users b on b.id = f.followed_id where a.network_id is not null and b.network_id is not null and a.network_id <> b.network_id'));
        $this->assertSame(0, $crossing('posts p join users u on u.id = p.user_id where u.network_id is not null and p.network_id <> u.network_id'));
    }

    private function assertTotalsAreRight(): void
    {
        $now = $this->totals();
        app(NetworkWiper::class)->recount();
        $this->assertSame($now, $this->totals());
    }

    public function test_automated_profiles_and_their_posts_can_be_moved_to_another_network(): void
    {
        $world = $this->busyPlatform();
        $desk = $world['acmeAi'][0];

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/transfer", ['to' => $this->globex->id, 'mode' => 'move', 'what' => 'ai_accounts', 'confirm' => 'acme'])
            ->assertOk()->assertJsonPath('data.transferred.profiles', 2)->assertJsonPath('data.transferred.members', 0)
            ->assertJsonPath('data.transferred.posts', 2)->assertJsonPath('data.transferred.skipped', 0)->assertJsonPath('data.to.slug', 'globex');

        $this->assertSame(0, DB::table('users')->where('network_id', $this->acme->id)->where('is_ai', true)->count());
        $this->assertSame(2, DB::table('users')->where('network_id', $this->globex->id)->where('is_ai', true)->count());
        $this->assertSame($this->globex->id, (int) DB::table('posts')->where('user_id', $desk->id)->whereNull('repost_of_id')->value('network_id'));
        // Acme's members are where they were, with their posts.
        $this->assertSame(4, DB::table('users')->where('network_id', $this->acme->id)->count());
        $this->assertNotNull(Post::find($world['acmePost']->id));
        // The desk's reply under a member's post came along as a post of its own.
        $this->assertSame(1, DB::table('posts')->where('user_id', $world['acmeAi'][1]->id)->whereNull('reply_to_id')->where('depth', 0)->count());
        // It still follows the shared profile, which every network sees.
        $this->assertTrue(DB::table('follows')->where('follower_id', $desk->id)->where('followed_id', $world['shared'][0]->id)->exists());

        $this->assertNoLinksAcrossNetworks();
        $this->assertTotalsAreRight();
    }

    public function test_members_can_be_moved_and_sign_in_again_at_the_new_network(): void
    {
        $world = $this->busyPlatform();
        $member = $world['acmePeople'][0];
        $member->createToken('web');
        // Someone at Globex already has this member's username: that member stays at Acme.
        $taken = $world['acmePeople'][2];
        User::factory()->in($this->globex)->create(['username' => strtoupper($taken->username)]);

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/transfer", ['to' => $this->globex->id, 'mode' => 'move', 'what' => 'members', 'confirm' => 'acme'])
            ->assertOk()->assertJsonPath('data.transferred.members', 2)->assertJsonPath('data.transferred.skipped', 1);

        $this->assertSame($this->globex->id, $member->fresh()->network_id);
        $this->assertSame($this->acme->id, $taken->fresh()->network_id);
        $this->assertSame($this->acme->id, $world['admin']->fresh()->network_id);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $member->id)->count());
        // Their thread came with them: the member's answer under the desk's reply is now a post of its own.
        $this->assertSame($this->globex->id, (int) Post::find($world['acmePost']->id)->network_id);

        $this->assertNoLinksAcrossNetworks();
        $this->assertTotalsAreRight();
    }

    public function test_automated_profiles_and_posts_can_be_copied_and_the_original_network_is_untouched(): void
    {
        $world = $this->busyPlatform();
        [$karim, $nadia] = $world['acmeAi']->all();
        $deskPost = Post::query()->where('user_id', $karim->id)->whereNull('reply_to_id')->whereNull('repost_of_id')->sole();
        app(PostPublisher::class)->publish($nadia, 'Desk to desk reply.', $deskPost);
        app(Engagement::class)->like($nadia, $deskPost);
        app(Engagement::class)->follow($nadia, $karim);
        $acmeBefore = [DB::table('users')->where('network_id', $this->acme->id)->count(), DB::table('posts')->where('network_id', $this->acme->id)->count()];

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/transfer", ['to' => $this->globex->id, 'mode' => 'copy', 'what' => 'ai_accounts'])
            ->assertOk()->assertJsonPath('data.transferred.profiles', 2)->assertJsonPath('data.transferred.posts', 3);

        $this->assertSame($acmeBefore, [DB::table('users')->where('network_id', $this->acme->id)->count(), DB::table('posts')->where('network_id', $this->acme->id)->count()]);

        $copyOf = fn (User $u) => User::query()->where('network_id', $this->globex->id)->where('username', $u->username)->sole();
        $karim2 = $copyOf($karim);
        $nadia2 = $copyOf($nadia);
        $this->assertTrue($karim2->is_ai);
        $this->assertSame($karim->name, $karim2->name);
        $this->assertSame($karim->ai_profile['primary_interest'], $karim2->ai_profile['primary_interest']);
        $this->assertSame($karim->interests()->pluck('interests.id')->all(), $karim2->interests()->pluck('interests.id')->all());
        $this->assertNotNull($karim2->ai_next_action_at);

        // The thread between the two desks exists again, between the copies.
        $post2 = Post::query()->where('user_id', $karim2->id)->where('body', $deskPost->body)->sole();
        $reply2 = Post::query()->where('user_id', $nadia2->id)->where('body', 'Desk to desk reply.')->sole();
        $this->assertSame($post2->id, $reply2->reply_to_id);
        $this->assertSame($this->globex->id, $reply2->network_id);
        $this->assertSame(1, (int) $post2->replies_count);
        $this->assertSame(1, (int) $post2->likes_count);
        $this->assertSame(1, (int) $karim2->followers_count);
        // A reply to an Acme member was not that member's to copy: it stands alone.
        $this->assertSame(1, Post::query()->where('user_id', $nadia2->id)->whereNull('reply_to_id')->where('body', 'Desk replies to a member.')->count());
        $this->assertSame($deskPost->created_at->toDateTimeString(), $post2->created_at->toDateTimeString());

        $this->assertNoLinksAcrossNetworks();
        $this->assertTotalsAreRight();

        // Copying again adds nothing: the usernames are already there.
        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->acme->id}/transfer", ['to' => $this->globex->id, 'mode' => 'copy', 'what' => 'ai_accounts'])
            ->assertOk()->assertJsonPath('data.transferred.profiles', 0)->assertJsonPath('data.transferred.skipped', 2);
    }

    public function test_a_new_network_can_start_with_another_networks_profiles_and_posts(): void
    {
        $this->busyPlatform();

        $created = $this->asOwner()->postJson('/api/admin/v1/networks', ['name' => 'Initech Circle', 'copy_from' => $this->acme->id])
            ->assertCreated()->assertJsonPath('copied.profiles', 2)->assertJsonPath('copied.posts', 2);

        $id = $created->json('data.id');
        $this->assertSame(2, DB::table('users')->where('network_id', $id)->where('is_ai', true)->count());
        $this->assertSame(0, DB::table('users')->where('network_id', $id)->where('is_ai', false)->where('role', 'user')->where('is_official', false)->count());
        $this->assertSame(2, DB::table('posts')->where('network_id', $id)->whereNull('repost_of_id')->count());
        $this->assertNoLinksAcrossNetworks();
    }

    public function test_a_transfer_is_refused_without_confirmation_or_when_it_makes_no_sense(): void
    {
        $world = $this->busyPlatform();
        $url = "/api/admin/v1/networks/{$this->acme->id}/transfer";

        $this->asOwner()->postJson($url, ['to' => $this->globex->id, 'mode' => 'move', 'what' => 'both'])->assertStatus(422);
        $this->asOwner()->postJson($url, ['to' => $this->globex->id, 'mode' => 'move', 'what' => 'both', 'confirm' => 'globex'])->assertStatus(422);
        $this->asOwner()->postJson($url, ['to' => $this->acme->id, 'mode' => 'copy', 'what' => 'ai_accounts'])->assertStatus(422);
        $this->asOwner()->postJson($url, ['to' => $this->globex->id, 'mode' => 'copy', 'what' => 'members'])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->actingAs($world['admin'])->withHeader('X-Network', 'acme')->postJson($url, ['to' => $this->globex->id, 'mode' => 'copy', 'what' => 'ai_accounts'])->assertUnauthorized();

        $this->assertSame(6, DB::table('users')->where('network_id', $this->acme->id)->count());
    }

    // --- The photo library ---------------------------------------------------------

    private function upload(string $kind, int $count): void
    {
        // The dashboard sends at most twenty at a time.
        foreach (array_chunk(range(1, $count), 20) as $chunk) {
            $files = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 900, 700), $chunk);
            $this->asOwner()->post('/api/admin/v1/avatars/library', ['kind' => $kind, 'files' => $files], ['Accept' => 'application/json'])->assertCreated();
        }
    }

    private function named(string $name): User
    {
        return User::factory()->ai()->create(['name' => $name, 'ai_profile' => ['primary_interest' => 'forex']]);
    }

    public function test_uploaded_pictures_are_kept_small_and_counted_by_set(): void
    {
        $this->upload('f', 3);
        $this->upload('m', 2);

        $this->asOwner()->getJson('/api/admin/v1/avatars')->assertOk()
            ->assertJsonPath('data.source', 'generate')
            ->assertJsonPath('data.library.f', ['total' => 3, 'unused' => 3])
            ->assertJsonPath('data.library.m', ['total' => 2, 'unused' => 2])
            ->assertJsonPath('data.library.other', ['total' => 0, 'unused' => 0]);

        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get(AvatarPhoto::first()->path));
        $this->assertSame([400, 400], [$width, $height]);

        // Not a picture: refused.
        $this->asOwner()->post('/api/admin/v1/avatars/library', ['kind' => 'f', 'files' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_with_the_library_switched_on_each_profile_gets_its_own_fitting_picture(): void
    {
        $this->upload('f', 12);
        $this->upload('m', 12);
        $this->upload('other', 6);
        $this->asOwner()->putJson('/api/admin/v1/avatars/settings', ['source' => 'library'])->assertOk()->assertJsonPath('data.source', 'library');

        $women = collect(range(1, 10))->map(fn () => $this->named('Fatima'));
        $men = collect(range(1, 10))->map(fn () => $this->named('Kenji'));
        $captions = collect(range(1, 10))->map(fn () => $this->named('Pip Hunter'));

        $this->asOwner()->postJson('/api/admin/v1/avatars')->assertCreated();

        $kindOf = fn (User $u) => AvatarPhoto::query()->where('user_id', $u->id)->value('kind');
        foreach ([['f', $women], ['m', $men], ['other', $captions]] as [$kind, $profiles]) {
            foreach ($profiles as $profile) {
                $profile->refresh();
                $planned = AvatarPlan::for($profile)['kind'];

                if ($planned === AvatarPlan::NONE) {
                    $this->assertNull($profile->avatar_path);
                } elseif ($profile->avatar_path) {
                    // A woman's name never gets a man's picture, and a caption never gets a face.
                    $this->assertSame($planned === AvatarPlan::FACE ? $kind : 'other', $kindOf($profile));
                }
            }
        }

        // Nobody shares a picture.
        $used = User::query()->where('is_ai', true)->whereNotNull('avatar_path')->pluck('avatar_path');
        $this->assertGreaterThan(15, $used->count());
        $this->assertSame($used->count(), $used->unique()->count());
        $this->assertSame('done', AvatarBatch::latest('id')->first()->status);
    }

    public function test_when_a_set_runs_out_the_rest_wait_and_get_theirs_after_the_next_upload(): void
    {
        app(Settings::class)->set('ai.avatars.source', 'library');
        $this->upload('m', 2);
        // Only profiles whose plan is a face, so the numbers are exact.
        $men = collect();
        while ($men->count() < 5) {
            $profile = $this->named('Omar');
            AvatarPlan::for($profile)['kind'] === AvatarPlan::FACE ? $men->push($profile) : $profile->delete();
        }

        $this->asOwner()->postJson('/api/admin/v1/avatars')->assertCreated();
        $this->assertSame(2, User::query()->whereNotNull('avatar_path')->count());
        $this->assertSame(3, GenerateAvatars::waiting()->count());

        // Nothing left to hand out: say so instead of starting a run.
        $this->asOwner()->postJson('/api/admin/v1/avatars')->assertStatus(422);

        $this->upload('m', 5);
        $this->asOwner()->postJson('/api/admin/v1/avatars')->assertCreated();
        $this->assertSame(5, User::query()->whereNotNull('avatar_path')->count());
        $this->asOwner()->getJson('/api/admin/v1/avatars')->assertJsonPath('data.library.m', ['total' => 7, 'unused' => 2]);
    }

    public function test_new_profiles_get_a_library_picture_the_moment_they_are_created(): void
    {
        app(Settings::class)->set('ai.avatars.source', 'library');
        $this->upload('f', 40);
        $this->upload('m', 40);
        $this->upload('other', 20);

        $created = app(PersonaFactory::class)->create(30, [], null, [], 'person');

        $this->assertGreaterThan(15, $created->filter(fn (User $u) => $u->fresh()->avatar_path !== null)->count());
        $this->assertSame(0, GenerateAvatars::waiting()->count());

        // With the switch on "generate", creation leaves pictures to the paid run.
        app(Settings::class)->set('ai.avatars.source', 'generate');
        $more = app(PersonaFactory::class)->create(10, [], null, [], 'person');
        $this->assertSame(0, $more->filter(fn (User $u) => $u->fresh()->avatar_path !== null)->count());
    }

    public function test_a_deleted_profiles_picture_goes_back_and_all_pictures_can_be_taken_off(): void
    {
        app(Settings::class)->set('ai.avatars.source', 'library');
        $this->upload('m', 3);
        $library = app(AvatarLibrary::class);
        $profiles = collect();
        while ($profiles->count() < 3) {
            $profile = $this->named('Lars');
            AvatarPlan::for($profile)['kind'] === AvatarPlan::FACE ? $profiles->push($profile) : $profile->delete();
        }
        $profiles->each(fn (User $u) => $library->assign($u));
        $this->assertSame(0, $library->counts()['m']['unused']);

        // Deleting the shared profiles frees their pictures; the files stay in the library.
        $paths = AvatarPhoto::pluck('path');
        app(NetworkWiper::class)->shared('profiles');
        $this->assertSame(3, $library->counts()['m']['unused']);
        $paths->each(fn ($path) => Storage::disk('public')->assertExists($path));

        // Taking pictures off everyone needs the word typed, and makes them wait again.
        $again = $this->named('Lars');
        while (AvatarPlan::for($again)['kind'] !== AvatarPlan::FACE) {
            $again->delete();
            $again = $this->named('Lars');
        }
        $library->assign($again);
        $this->asOwner()->postJson('/api/admin/v1/avatars/clear', ['confirm' => 'no'])->assertStatus(422);
        $this->asOwner()->postJson('/api/admin/v1/avatars/clear', ['confirm' => 'remove'])->assertOk()->assertJsonPath('data.cleared', 1);
        $this->assertNull($again->fresh()->avatar_path);
        $this->assertSame(1, GenerateAvatars::waiting()->count());
        $this->assertSame(3, $library->counts()['m']['unused']);

        // Unused pictures can be removed from the library.
        $this->asOwner()->deleteJson('/api/admin/v1/avatars/library', ['kind' => 'm'])->assertOk()->assertJsonPath('data.removed', 3);
        $paths->each(fn ($path) => Storage::disk('public')->assertMissing($path));
    }
}

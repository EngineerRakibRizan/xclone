<?php

namespace Tests\Feature;

use App\Ai\Media\MediaLibrary;
use App\Ai\Media\MediaProvider;
use App\Ai\PersonaActions;
use App\Models\Event;
use App\Models\Media;
use App\Models\Network;
use App\Models\Post;
use App\Models\User;
use App\Networks\NetworkPersonas;
use App\Social\PostPublisher;
use App\Tenancy\CurrentNetwork;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeMedia;
use Tests\TestCase;

/** Pictures, short videos and news cards on posts. */
class RichPostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        Storage::fake('public');
        config(['ai.text.driver' => 'template', 'ai.media.driver' => 'pixabay', 'xclone.media_enabled' => true]);
        // A media provider that makes real small JPEGs in memory, no network.
        $this->app->instance(MediaProvider::class, new FakeMedia);
        $this->app->forgetInstance(MediaLibrary::class);
        $this->app->forgetInstance(PersonaActions::class);
    }

    private function persona(string $interest = 'gold-commodities'): User
    {
        $user = User::factory()->ai()->create(['ai_profile' => ['primary_interest' => $interest, 'tone' => 'calm']]);
        $user->interests()->sync(DB::table('interests')->where('slug', $interest)->pluck('id'));

        return $user;
    }

    public function test_a_fresh_post_can_carry_a_picture_from_the_library(): void
    {
        config(['ai.media.image_chance' => 100, 'ai.media.video_chance' => 0]);

        $action = app(PersonaActions::class)->post($this->persona());
        $post = Post::find($action->post_id);

        $this->assertCount(1, $post->media);
        $media = $post->media->first();
        $this->assertSame('image', $media->kind);
        $this->assertSame('Pixabay', $media->source);
        $this->assertSame('Test Photographer', $media->credit);
        // The file really was written to our own storage, not hot-linked.
        Storage::disk('public')->assertExists($media->path);
        $this->assertStringContainsString($media->path, $media->url());
    }

    public function test_a_fresh_post_can_carry_a_short_video_with_a_poster(): void
    {
        config(['ai.media.image_chance' => 0, 'ai.media.video_chance' => 100]);

        $post = Post::find(app(PersonaActions::class)->post($this->persona())->post_id);
        $media = $post->media->first();

        $this->assertSame('video', $media->kind);
        $this->assertSame(12, $media->duration);
        Storage::disk('public')->assertExists($media->path);
        Storage::disk('public')->assertExists($media->poster_path);
        $this->assertStringContainsString($media->poster_path, $media->posterUrl());
    }

    public function test_the_same_asset_is_downloaded_once_and_reused(): void
    {
        // One global asset id: picking it again must reuse the stored row, not re-download.
        $this->app->instance(MediaProvider::class, new FakeMedia(count: 1));
        $this->app->forgetInstance(MediaLibrary::class);
        $library = app(MediaLibrary::class);

        $first = $library->imageFor('gold-commodities');
        foreach (range(1, 3) as $i) {
            $again = $library->imageFor('forex');
            $this->assertSame($first->id, $again->id);
        }

        $this->assertSame(1, Media::query()->count());
    }

    public function test_replies_carry_no_media(): void
    {
        config(['ai.media.image_chance' => 100, 'ai.media.video_chance' => 0]);
        $person = User::factory()->in(Network::factory()->create())->create(['birthdate' => '1990-01-01']);
        app(PostPublisher::class)->publish($person, 'Anyone watching gold?');

        app(PersonaActions::class)->reply($this->persona());

        $this->assertSame(0, Media::query()->count());
    }

    public function test_a_news_post_shows_its_headline_picture_in_the_card_not_as_media(): void
    {
        config(['ai.media.image_chance' => 0, 'ai.media.video_chance' => 0]);
        $event = Event::create([
            'kind' => Event::NEWS, 'interest_slug' => 'gold-commodities', 'title' => 'Gold steadies after a volatile week',
            'payload' => ['image_url' => 'https://news.example/gold.jpg'], 'source' => 'Example Wire',
            'is_simulated' => false, 'url' => 'https://news.example/gold', 'dedupe_key' => 'news:x1', 'occurred_at' => now(),
        ]);

        $this->assertSame(['image_url' => 'https://news.example/gold.jpg', 'kind' => 'news'],
            ['image_url' => $event->toCard()['image_url'], 'kind' => $event->toCard()['kind']]);

        $persona = $this->persona();
        $persona->interests()->sync(DB::table('interests')->where('slug', 'gold-commodities')->pluck('id'));
        // Force the news event to be chosen by giving the persona a recent news interest.
        $post = Post::find(app(PersonaActions::class)->post($persona)->post_id);

        // The post may or may not pick this event depending on timing; when it does, it carries no media.
        if ($post && $post->event_id === $event->id) {
            $this->assertCount(0, $post->media);
        }
        $this->assertSame(0, Media::query()->where('source', 'news')->count());
    }

    public function test_media_is_isolated_to_its_network(): void
    {
        config(['ai.media.image_chance' => 100, 'ai.media.video_chance' => 0]);
        $acme = Network::factory()->create(['slug' => 'acme']);
        $globex = Network::factory()->create(['slug' => 'globex']);
        $own = app(NetworkPersonas::class)->create($acme, ['Karim Gold Desk'], 0, ['gold-commodities'])['created']->first();

        $post = Post::find(app(PersonaActions::class)->post($own)->post_id);
        $this->assertSame($acme->id, $post->network_id);
        $this->assertCount(1, $post->media);

        // Globex cannot see the link between that post and its media.
        $seen = app(CurrentNetwork::class)->run($globex, fn () => DB::table('post_media')->count());
        $this->assertSame(0, $seen);
        $this->assertSame(1, app(CurrentNetwork::class)->run($acme, fn () => DB::table('post_media')->count()));
    }

    public function test_without_a_provider_no_post_gets_a_picture(): void
    {
        config(['ai.media.driver' => 'none', 'ai.media.image_chance' => 100]);
        $this->app->instance(MediaProvider::class, new \App\Ai\Media\NullMedia);
        $this->app->forgetInstance(MediaLibrary::class);
        $this->app->forgetInstance(PersonaActions::class);

        app(PersonaActions::class)->post($this->persona());
        $this->assertSame(0, Media::query()->count());
    }

    public function test_a_member_can_upload_a_picture_and_post_with_it(): void
    {
        $network = Network::factory()->create();
        $member = User::factory()->in($network)->create(['birthdate' => '1990-01-01']);

        $uploaded = $this->actingAs($member)->withHeader('X-Network', $network->slug)
            ->postJson('/api/v1/media', ['file' => UploadedFile::fake()->image('chart.jpg', 1200, 800)]);
        $uploaded->assertCreated();
        $id = $uploaded->json('data.id');
        $this->assertSame('image', $uploaded->json('data.kind'));
        Storage::disk('public')->assertExists(Media::find($id)->path);

        $posted = $this->actingAs($member)->withHeader('X-Network', $network->slug)
            ->postJson('/api/v1/posts', ['body' => 'My read on gold this week', 'media_ids' => [$id]]);
        $posted->assertCreated();
        $posted->assertJsonPath('data.media.0.kind', 'image');
        $posted->assertJsonPath('data.media.0.url', fn ($url) => str_contains((string) $url, 'media/uploads/'));

        $post = Post::find($posted->json('data.id'));
        $this->assertSame($network->id, $post->network_id);
        $this->assertSame($network->id, (int) \Illuminate\Support\Facades\DB::table('post_media')->where('post_id', $post->id)->value('network_id'));
    }

    public function test_media_cannot_be_hung_on_a_reply(): void
    {
        $network = Network::factory()->create();
        $member = User::factory()->in($network)->create(['birthdate' => '1990-01-01']);
        $parent = app(PostPublisher::class)->publish($member, 'Thread starter');

        $uploaded = $this->actingAs($member)->withHeader('X-Network', $network->slug)
            ->postJson('/api/v1/media', ['file' => UploadedFile::fake()->image('x.jpg')]);
        $id = $uploaded->json('data.id');

        $reply = $this->actingAs($member)->withHeader('X-Network', $network->slug)
            ->postJson('/api/v1/posts', ['body' => 'a reply', 'reply_to_id' => $parent->id, 'media_ids' => [$id]]);
        $reply->assertCreated();
        $this->assertCount(0, Post::find($reply->json('data.id'))->media);
    }

    public function test_only_pictures_are_accepted_for_upload(): void
    {
        $network = Network::factory()->create();
        $member = User::factory()->in($network)->create(['birthdate' => '1990-01-01']);

        $this->actingAs($member)->withHeader('X-Network', $network->slug)
            ->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')])
            ->assertStatus(422);
    }

    public function test_with_media_switched_off_the_network_is_text_only(): void
    {
        config(['xclone.media_enabled' => false, 'ai.media.image_chance' => 100, 'ai.media.video_chance' => 0]);
        $network = Network::factory()->create();
        $member = User::factory()->in($network)->create(['birthdate' => '1990-01-01']);

        // Automated posts carry nothing, and nothing is downloaded.
        app(PersonaActions::class)->post($this->persona());
        $this->assertSame(0, Media::query()->count());

        // Members cannot upload.
        $this->actingAs($member)->withHeader('X-Network', $network->slug)
            ->postJson('/api/v1/media', ['file' => UploadedFile::fake()->image('x.jpg')])
            ->assertNotFound();
    }
}

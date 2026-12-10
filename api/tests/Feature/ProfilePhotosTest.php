<?php

namespace Tests\Feature;

use App\Ai\Avatars\AvatarGenerator;
use App\Ai\Avatars\AvatarPlan;
use App\Ai\Avatars\AvatarStore;
use App\Ai\Avatars\AvatarUnavailable;
use App\Ai\Avatars\GeminiAvatars;
use App\Ai\Persona\PersonaFactory;
use App\Jobs\GenerateAvatars;
use App\Models\AvatarBatch;
use App\Models\Network;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\Settings;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Generated profile pictures for automated profiles. */
class ProfilePhotosTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        Storage::fake('public');
        Sleep::fake();
        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    /** A real PNG, larger than it will be stored, and not square. */
    private static function picture(): string
    {
        $image = imagecreatetruecolor(900, 600);
        for ($i = 0; $i < 400; $i++) {
            imagefilledellipse($image, random_int(0, 900), random_int(0, 600), random_int(20, 200), random_int(20, 200), imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** A picture service for tests: records what it was asked for. */
    private function fakeGenerator(?callable $behaviour = null): object
    {
        $fake = new class($behaviour, self::picture()) implements AvatarGenerator
        {
            public array $prompts = [];

            public function __construct(private $behaviour, private string $picture) {}

            public function ready(): bool
            {
                return true;
            }

            public function generate(string $prompt): string
            {
                $this->prompts[] = $prompt;
                if ($this->behaviour) {
                    ($this->behaviour)(count($this->prompts));
                }

                return $this->picture;
            }
        };
        $this->app->instance(AvatarGenerator::class, $fake);

        return $fake;
    }

    private function named(string $name, string $interest = 'general-discussion'): User
    {
        return User::factory()->ai()->create(['name' => $name, 'ai_profile' => ['primary_interest' => $interest]]);
    }

    // --- The plan --------------------------------------------------------------

    public function test_a_named_person_gets_a_face_that_fits_the_name(): void
    {
        $prompts = ['Fatima' => [], 'Kenji J' => [], 'lars' => []];
        foreach (array_keys($prompts) as $name) {
            foreach (range(1, 30) as $i) {
                $plan = AvatarPlan::for($this->named($name));
                if ($plan['kind'] === AvatarPlan::FACE) {
                    $prompts[$name][] = $plan['prompt'];
                }
            }
        }

        // Most, not all, named people show a face.
        foreach ($prompts as $faces) {
            $this->assertGreaterThan(15, count($faces));
            $this->assertLessThan(30, count($faces));
        }
        $this->assertStringContainsString('Middle Eastern woman', $prompts['Fatima'][0]);
        $this->assertStringContainsString('East Asian man', $prompts['Kenji J'][0]);
        $this->assertStringContainsString('Northern European man', $prompts['lars'][0]);
        // Different people, places and ages, not one portrait repeated.
        $this->assertGreaterThan(10, count(array_unique($prompts['Fatima'])));
        $this->assertStringContainsString('not a studio portrait', $prompts['Fatima'][0]);
    }

    public function test_a_nickname_or_caption_never_gets_a_face(): void
    {
        $kinds = [];
        foreach (['Night Owl', 'Pip Hunter', 'Hurricane', 'Keyboard Nerd', 'Gold Desk Daily'] as $name) {
            foreach (range(1, 20) as $i) {
                $plan = AvatarPlan::for($this->named($name, 'football-sports'));
                $kinds[] = $plan['kind'];
                $this->assertNotSame(AvatarPlan::FACE, $plan['kind']);
                if ($plan['prompt']) {
                    $this->assertStringNotContainsString('woman', $plan['prompt']);
                    $this->assertStringNotContainsString(' man,', $plan['prompt']);
                }
            }
        }

        // Mostly a picture of something, sometimes nothing at all.
        $this->assertContains(AvatarPlan::SCENE, $kinds);
        $this->assertContains(AvatarPlan::NONE, $kinds);
    }

    public function test_the_plan_for_a_profile_never_changes(): void
    {
        $profile = $this->named('Rosa R');

        $this->assertSame(AvatarPlan::for($profile), AvatarPlan::for($profile->fresh()));
    }

    // --- The run ---------------------------------------------------------------

    public function test_a_run_gives_profiles_small_stored_pictures_and_leaves_some_without(): void
    {
        $fake = $this->fakeGenerator();
        app(Settings::class)->set('ai.avatars.price', '0.05');
        app(PersonaFactory::class)->create(60, [], null, [], 'person');
        $batch = AvatarBatch::create(['requested' => 60]);

        (new GenerateAvatars($batch->id))->handle($fake, app(AvatarStore::class), app(Settings::class));

        $batch->refresh();
        $profiles = User::query()->where('is_ai', true)->get();
        $withPicture = $profiles->whereNotNull('avatar_path');
        $without = $profiles->filter(fn (User $u) => ($u->ai_profile['avatar'] ?? null) === AvatarPlan::NONE);

        $this->assertSame('done', $batch->status);
        // Everyone was looked at: a picture, or deliberately none.
        $this->assertSame(60, $withPicture->count() + $without->count());
        $this->assertGreaterThan(0, $without->count());
        $this->assertSame($withPicture->count(), $batch->made);
        $this->assertSame(count($fake->prompts), $batch->made);
        $this->assertEqualsWithDelta($batch->made * 0.05, $batch->cost_usd, 0.0001);

        // Stored small, square and as JPEG, whatever came back.
        $one = $withPicture->first();
        $stored = Storage::disk('public')->get($one->avatar_path);
        [$width, $height, $type] = getimagesizefromstring($stored);
        $this->assertSame([AvatarStore::SIZE, AvatarStore::SIZE, IMAGETYPE_JPEG], [$width, $height, $type]);
        $this->assertLessThan(120_000, strlen($stored));
        $this->assertNotNull($one->avatarUrl());
        // The other details of the profile are untouched.
        $this->assertNotEmpty($one->ai_profile['role']);
    }

    public function test_a_run_makes_only_what_was_asked_for_and_never_redoes_a_profile(): void
    {
        $fake = $this->fakeGenerator();
        foreach (range(1, 12) as $i) {
            $this->named('Night Owl '.$i);
        }
        $member = User::factory()->in(Network::factory()->create())->create();

        $first = AvatarBatch::create(['requested' => 3]);
        (new GenerateAvatars($first->id))->handle($fake, app(AvatarStore::class), app(Settings::class));
        $this->assertSame(3, $first->fresh()->made);
        $this->assertSame(3, User::query()->where('is_ai', true)->whereNotNull('avatar_path')->count());

        $second = AvatarBatch::create(['requested' => 50]);
        (new GenerateAvatars($second->id))->handle($fake, app(AvatarStore::class), app(Settings::class));

        // Nobody was given a second picture, and real members are never touched.
        $this->assertSame(User::query()->where('is_ai', true)->whereNotNull('avatar_path')->count(), count($fake->prompts));
        $this->assertSame(0, GenerateAvatars::waiting()->count());
        $this->assertNull($member->fresh()->avatar_path);
    }

    public function test_a_run_gives_up_when_the_service_keeps_refusing(): void
    {
        $fake = $this->fakeGenerator(fn () => throw new AvatarUnavailable('Gemini did not return a picture: API key not valid.'));
        foreach (range(1, 30) as $i) {
            $this->named('Coffee Person '.$i);
        }
        $batch = AvatarBatch::create(['requested' => 30]);

        (new GenerateAvatars($batch->id))->handle($fake, app(AvatarStore::class), app(Settings::class));

        $batch->refresh();
        $this->assertSame('failed', $batch->status);
        $this->assertStringContainsString('API key not valid', $batch->error);
        // It stopped after a handful of tries instead of thirty.
        $this->assertLessThanOrEqual(5, count($fake->prompts));
        $this->assertSame(0, $batch->made);
        $this->assertEqualsWithDelta(0.0, $batch->cost_usd, 0.0001);
    }

    public function test_a_busy_service_is_waited_for_and_the_same_profile_tried_again(): void
    {
        $fake = $this->fakeGenerator(function (int $call) {
            if ($call === 1) {
                throw new AvatarUnavailable('Gemini did not return a picture: rate limit', busy: true);
            }
        });
        $profile = $this->named('Night Owl');
        // Make sure this profile is one that gets a picture.
        while (AvatarPlan::for($profile)['kind'] === AvatarPlan::NONE) {
            $profile->delete();
            $profile = $this->named('Night Owl');
        }
        $batch = AvatarBatch::create(['requested' => 1]);

        (new GenerateAvatars($batch->id))->handle($fake, app(AvatarStore::class), app(Settings::class));

        $this->assertSame('done', $batch->fresh()->status);
        $this->assertNotNull($profile->fresh()->avatar_path);
        Sleep::assertSleptTimes(1);
    }

    public function test_the_owner_can_stop_a_run(): void
    {
        foreach (range(1, 10) as $i) {
            $this->named('Coffee Person '.$i);
        }
        $batch = AvatarBatch::create(['requested' => 10, 'status' => 'running']);
        // Stop is pressed while the third picture is being made.
        $fake = $this->fakeGenerator(function (int $call) {
            if ($call === 3) {
                $this->asOwner()->postJson('/api/admin/v1/avatars/stop')->assertOk();
            }
        });

        (new GenerateAvatars($batch->id))->handle($fake, app(AvatarStore::class), app(Settings::class));

        $this->assertSame('stopped', $batch->fresh()->status);
        $this->assertSame(3, count($fake->prompts));
    }

    // --- Talking to Gemini -------------------------------------------------------

    public function test_the_picture_is_found_in_either_shape_of_answer(): void
    {
        $base64 = base64_encode(self::picture());

        // The newer API.
        Http::fake(['*/interactions' => Http::response(['id' => 'x', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'image', 'mime_type' => 'image/jpeg', 'data' => $base64]]]]])]);
        $bytes = (new GeminiAvatars('key-123', 'gemini-3.1-flash-image'))->generate('a cat');
        $this->assertNotFalse(getimagesizefromstring($bytes));
        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'key-123')
            && $request['model'] === 'gemini-3.1-flash-image'
            && $request['response_format']['aspect_ratio'] === '1:1'
            && ! isset($request['response_format']['image_size']));

        // The older API, after the newer one says it does not know the model.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            '*/interactions' => Http::response(['error' => ['message' => 'Not found']], 404),
            '*:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Here you go'], ['inlineData' => ['mimeType' => 'image/png', 'data' => $base64]]]]]]]),
        ]);
        $this->assertNotFalse(getimagesizefromstring((new GeminiAvatars('key-123', 'gemini-2.5-flash-image'))->generate('a cat')));
    }

    public function test_a_refusal_is_reported_in_googles_own_words(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'API key not valid. Please pass a valid API key.']], 403)]);

        try {
            (new GeminiAvatars('bad', 'gemini-3.1-flash-image'))->generate('a cat');
            $this->fail('Expected a failure.');
        } catch (AvatarUnavailable $e) {
            $this->assertStringContainsString('API key not valid', $e->getMessage());
            $this->assertFalse($e->busy);
        }
        // A bad key is not tried a second way.
        Http::assertSentCount(1);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(['error' => ['message' => 'Resource exhausted']], 429)]);
        try {
            (new GeminiAvatars('ok', 'gemini-3.1-flash-image'))->generate('a cat');
        } catch (AvatarUnavailable $e) {
            $this->assertTrue($e->busy);
        }
    }

    // --- The dashboard -----------------------------------------------------------

    public function test_the_dashboard_shows_counts_starts_a_run_and_tests_the_service(): void
    {
        Queue::fake();
        $this->fakeGenerator();
        foreach (range(1, 8) as $i) {
            $this->named('Coffee Person '.$i);
        }

        $this->asOwner()->getJson('/api/admin/v1/avatars')->assertOk()
            ->assertJsonPath('data.counts.profiles', 8)->assertJsonPath('data.counts.with_picture', 0)->assertJsonPath('data.counts.waiting', 8)
            ->assertJsonPath('data.model', 'gemini-3.1-flash-image')->assertJsonPath('data.ready', true);

        // Asking for more than there are is trimmed to what there is.
        $this->asOwner()->postJson('/api/admin/v1/avatars', ['count' => 500])->assertCreated()->assertJsonPath('data.requested', 8)->assertJsonPath('data.status', 'queued');
        Queue::assertPushed(GenerateAvatars::class, 1);
        // Not two runs at once.
        $this->asOwner()->postJson('/api/admin/v1/avatars', ['count' => 5])->assertStatus(422);

        $this->asOwner()->postJson('/api/admin/v1/avatars/test')->assertOk()->assertJsonPath('data.image', fn ($image) => str_starts_with($image, 'data:image/png;base64,'));

        $this->asOwner()->putJson('/api/admin/v1/avatars/settings', ['model' => 'gemini-2.5-flash-image', 'price' => 0.039])->assertOk();
        $this->asOwner()->getJson('/api/admin/v1/avatars')->assertJsonPath('data.model', 'gemini-2.5-flash-image')->assertJsonPath('data.price', 0.039);
    }

    public function test_only_the_owner_can_use_it(): void
    {
        $member = User::factory()->in($network = Network::factory()->create())->create();

        $this->getJson('/api/admin/v1/avatars')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->actingAs($member)->withHeader('X-Network', $network->slug)->postJson('/api/admin/v1/avatars', ['count' => 5])->assertUnauthorized();
    }
}

<?php

namespace Tests\Feature;

use App\Ai\Persona\PersonaFactory;
use App\Jobs\CreatePersonas;
use App\Models\Network;
use App\Models\PersonaBatch;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\Settings;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Bulk creation of the shared pool of automated profiles from the dashboard. */
class BulkProfilesTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    public function test_a_small_run_creates_profiles_at_once(): void
    {
        $this->asOwner()->postJson('/api/admin/v1/profiles', [
            'count' => 20, 'name_style' => 'person', 'topics' => ['gold-commodities', 'forex'], 'languages' => ['en', 'es'],
        ])->assertCreated()->assertJsonPath('data.status', 'done')->assertJsonPath('data.requested', 20)->assertJsonPath('data.created', 20);

        $pool = User::query()->where('is_ai', true)->whereNull('network_id')->get();
        $this->assertCount(20, $pool);
        // Spread across the chosen languages, and shared (no network).
        $this->assertEqualsCanonicalizing(['en', 'es'], $pool->pluck('language')->unique()->values()->all());
        $this->assertTrue($pool->every(fn (User $u) => $u->network_id === null && $u->is_ai));

        $this->asOwner()->getJson('/api/admin/v1/profiles')->assertOk()
            ->assertJsonPath('data.pool.total', 20)->assertJsonPath('data.pool.active', 20)->assertJsonCount(8, 'data.sample');
    }

    public function test_typed_names_are_used_then_the_rest_are_generated(): void
    {
        $this->asOwner()->postJson('/api/admin/v1/profiles', [
            'names' => ['Karim Gold Desk', '  ', 'Nadia Charts'], 'count' => 3,
        ])->assertCreated()->assertJsonPath('data.created', 5);

        $names = User::query()->where('is_ai', true)->pluck('name');
        $this->assertTrue($names->contains('Karim Gold Desk'));
        $this->assertTrue($names->contains('Nadia Charts'));
        $this->assertSame(5, $names->count());
    }

    public function test_a_large_run_is_queued_and_the_job_fills_it_in_the_background(): void
    {
        Queue::fake();

        $id = $this->asOwner()->postJson('/api/admin/v1/profiles', ['count' => 1200])
            ->assertCreated()->assertJsonPath('data.status', 'queued')->assertJsonPath('data.created', 0)->json('data.id');

        Queue::assertPushed(CreatePersonas::class, fn (CreatePersonas $job) => $job->batchId === $id);

        // Run the job for real: it creates the whole batch, in chunks.
        (new CreatePersonas($id))->handle(app(PersonaFactory::class));

        $batch = PersonaBatch::find($id);
        $this->assertSame('done', $batch->status);
        $this->assertSame(1200, $batch->created);
        $this->assertSame(1200, User::query()->where('is_ai', true)->whereNull('network_id')->count());
        // Every username is unique even at this size.
        $this->assertSame(1200, User::query()->where('is_ai', true)->distinct()->count('username'));
    }

    public function test_the_job_only_creates_the_shortfall_so_a_retry_never_doubles_up(): void
    {
        $batch = PersonaBatch::create(['requested' => 50, 'created' => 50, 'status' => 'running', 'name_style' => 'person', 'topics' => ['names' => [], 'interests' => []], 'languages' => ['en']]);
        User::factory()->ai()->count(50)->create(['network_id' => null]);

        (new CreatePersonas($batch->id))->handle(app(PersonaFactory::class));

        $this->assertSame(50, User::query()->where('is_ai', true)->count());
        $this->assertSame('done', $batch->fresh()->status);
    }

    public function test_bad_input_and_other_callers_are_refused(): void
    {
        $this->asOwner()->postJson('/api/admin/v1/profiles', [])->assertUnprocessable();
        $this->asOwner()->postJson('/api/admin/v1/profiles', ['count' => 20001])->assertUnprocessable();
        $this->asOwner()->postJson('/api/admin/v1/profiles', ['count' => 5, 'languages' => ['xx']])->assertUnprocessable();
        $this->asOwner()->postJson('/api/admin/v1/profiles', ['names' => ['see https://spam.example']])->assertUnprocessable();

        $member = User::factory()->in(Network::factory()->create())->create(['birthdate' => '1990-01-01']);
        $this->app['auth']->forgetGuards();
        $this->assertContains(
            $this->onNetwork($member->network)->withToken($member->createToken('web')->plainTextToken)->postJson('/api/admin/v1/profiles', ['count' => 5])->status(),
            [401, 403],
        );
        $this->assertSame(0, User::query()->where('is_ai', true)->count());
    }

    public function test_the_posting_pace_is_set_from_the_dashboard(): void
    {
        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['max_actions_per_tick' => 150]])
            ->assertOk()->assertJsonPath('data.ai.actions_per_tick', 150);
        $this->app->forgetScopedInstances();
        $this->assertSame(150, app(Settings::class)->actionsPerTick());

        // Out of range is rejected.
        $this->asOwner()->putJson('/api/admin/v1/settings', ['ai' => ['max_actions_per_tick' => 9000]])->assertUnprocessable();
    }
}

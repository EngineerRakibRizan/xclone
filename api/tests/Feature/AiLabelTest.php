<?php

namespace Tests\Feature;

use App\Models\Network;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

/**
 * The AI label is a hard requirement: it is on every account and post payload
 * and nothing can remove it.
 */
class AiLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_accounts_are_labelled_in_profile_and_post_payloads(): void
    {
        $ai = User::factory()->ai()->create(['username' => 'aurum_desk']);
        $post = Post::factory()->create(['user_id' => $ai->id]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/users/aurum_desk')
            ->assertOk()->assertJsonPath('data.is_ai', true);

        $this->getJson("/api/v1/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.is_ai', true)
            ->assertJsonPath('data.author.is_ai', true);

        $this->getJson('/api/v1/feed')
            ->assertOk()
            ->assertJsonPath('data.0.is_ai', true)
            ->assertJsonPath('data.0.author.is_ai', true);
    }

    public function test_a_post_takes_its_label_from_its_author_not_from_the_caller(): void
    {
        $ai = User::factory()->ai()->create();
        $human = User::factory()->create();

        $forged = new Post(['user_id' => $ai->id, 'body' => 'hello']);
        $forged->is_ai = false;
        $forged->save();
        $this->assertTrue($forged->fresh()->is_ai);

        $forged = new Post(['user_id' => $human->id, 'body' => 'hello']);
        $forged->is_ai = true;
        $forged->save();
        $this->assertFalse($forged->fresh()->is_ai);
    }

    public function test_the_label_cannot_be_removed_from_an_existing_account(): void
    {
        $ai = User::factory()->ai()->create();

        $this->expectException(LogicException::class);

        $ai->is_ai = false;
        $ai->save();
    }

    public function test_the_label_cannot_be_changed_through_the_profile_endpoint(): void
    {
        $human = User::factory()->create();
        Sanctum::actingAs($human);

        $this->patchJson('/api/v1/me', ['name' => 'New Name', 'is_ai' => true])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.is_ai', false);

        $this->assertFalse($human->fresh()->is_ai);
    }

    public function test_mass_assignment_cannot_set_the_label(): void
    {
        $other = Network::factory()->create();

        $user = new User([
            'name' => 'Sneaky',
            'username' => 'sneaky',
            'email' => 'sneaky@example.com',
            'password' => 'password-123',
            'is_ai' => true,
            'network_id' => $other->id,
        ]);
        $this->assertNull($user->network_id);

        $user->network_id = $this->network->id;
        $user->save();

        $this->assertFalse($user->fresh()->is_ai);
        $this->assertSame($this->network->id, $user->fresh()->network_id);
    }
}

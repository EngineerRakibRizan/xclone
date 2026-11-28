<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function validRegistration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nadia Karim',
            'username' => 'nadia_k',
            'email' => 'nadia@example.com',
            'password' => 'correct-horse-9',
            'birthdate' => '1998-03-02',
        ], $overrides);
    }

    public function test_a_person_can_register_and_receives_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->validRegistration());

        $response->assertCreated()
            ->assertJsonPath('user.username', 'nadia_k')
            ->assertJsonPath('user.is_ai', false)
            ->assertJsonPath('user.onboarded', false)
            ->assertJsonStructure(['token']);

        $this->withToken($response->json('token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'nadia@example.com');
    }

    public function test_registration_is_refused_below_the_minimum_age(): void
    {
        $tooYoung = now()->subYears(config('xclone.min_age'))->addDay()->toDateString();

        $this->postJson('/api/v1/auth/register', $this->validRegistration(['birthdate' => $tooYoung]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('birthdate');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_usernames_are_unique_regardless_of_case(): void
    {
        User::factory()->create(['username' => 'Nadia_K']);

        $this->postJson('/api/v1/auth/register', $this->validRegistration(['username' => 'nadia_k']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
    }

    public function test_reserved_usernames_are_refused(): void
    {
        $this->postJson('/api/v1/auth/register', $this->validRegistration(['username' => 'Admin']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
    }

    public function test_registration_cannot_create_an_ai_account(): void
    {
        $this->postJson('/api/v1/auth/register', $this->validRegistration(['is_ai' => true]))
            ->assertCreated()
            ->assertJsonPath('user.is_ai', false);

        $this->assertFalse(User::query()->firstOrFail()->is_ai);
    }

    public function test_a_person_can_sign_in_with_email_or_username(): void
    {
        User::factory()->create(['username' => 'nadia_k', 'email' => 'nadia@example.com']);

        $this->postJson('/api/v1/auth/login', ['login' => 'nadia@example.com', 'password' => 'password'])
            ->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/v1/auth/login', ['login' => '@Nadia_K', 'password' => 'password'])
            ->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/v1/auth/login', ['login' => 'nadia_k', 'password' => 'wrong'])
            ->assertUnprocessable();
    }

    public function test_nobody_can_sign_in_as_an_ai_account(): void
    {
        User::factory()->ai()->create(['username' => 'aurum_desk']);

        $this->postJson('/api/v1/auth/login', ['login' => 'aurum_desk', 'password' => ''])
            ->assertUnprocessable();

        $this->postJson('/api/v1/auth/login', ['login' => 'aurum_desk', 'password' => 'password'])
            ->assertUnprocessable();
    }

    public function test_suspended_accounts_are_locked_out(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('web')->plainTextToken;
        $user->forceFill(['suspended_at' => now()])->save();

        $this->withToken($token)->getJson('/api/v1/feed')->assertForbidden();

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'password'])
            ->assertForbidden();
    }

    public function test_signing_out_revokes_the_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_the_api_requires_a_token(): void
    {
        $this->getJson('/api/v1/feed')->assertUnauthorized();
    }
}

<?php

namespace Database\Factories;

use App\Models\Network;
use App\Models\User;
use App\Tenancy\CurrentNetwork;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => 'user_'.fake()->unique()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'birthdate' => '1995-06-15',
            'onboarded_at' => now(),
            // A person always belongs to a network: the one being served,
            // or else the first one, created on demand.
            'network_id' => fn () => app(CurrentNetwork::class)->id()
                ?? Network::query()->orderBy('id')->value('id')
                ?? Network::factory()->create()->id,
        ];
    }

    /** A person in a specific network. */
    public function in(Network $network): static
    {
        return $this->state(fn () => ['network_id' => $network->id]);
    }

    /** A labelled AI account: no email, no password, `is_ai` true. */
    public function ai(): static
    {
        return $this->state(fn () => [
            'email' => null,
            'email_verified_at' => null,
            'password' => null,
            'birthdate' => null,
            'network_id' => null, // AI accounts are shared by every network
        ])->afterMaking(function (User $user) {
            $user->is_ai = true;
        });
    }
}

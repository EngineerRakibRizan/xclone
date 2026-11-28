<?php

namespace Database\Factories;

use App\Models\Network;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Network>
 */
class NetworkFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $word = fake()->unique()->lexify('??????');

        return [
            'name' => ucfirst($word).' Community',
            'slug' => $word,
        ];
    }
}

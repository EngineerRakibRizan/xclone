<?php

namespace Database\Seeders;

use App\Models\Interest;
use Illuminate\Database\Seeder;

class InterestSeeder extends Seeder
{
    public const INTERESTS = [
        'gold-commodities' => 'Gold & commodities',
        'forex' => 'Forex',
        'crypto' => 'Crypto',
        'stocks' => 'Stocks',
        'football-sports' => 'Football & sports',
        'technology-ai' => 'Technology & AI',
        'business-economics' => 'Business & economics',
        'breaking-news' => 'Breaking news',
        'politics-world-news' => 'Politics & world news',
        'entertainment' => 'Entertainment',
        'general-discussion' => 'General discussion',
    ];

    public function run(): void
    {
        $position = 0;
        foreach (self::INTERESTS as $slug => $name) {
            Interest::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'position' => $position++]);
        }
    }
}

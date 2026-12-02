<?php

namespace App\Platform;

use Illuminate\Database\Query\Builder;

/**
 * Counts per day for the dashboards' charts, with empty days filled in so a
 * chart always has one bar per day.
 */
class Daily
{
    public const DAYS = 14;

    /** @return list<string> the last DAYS dates, oldest first */
    public static function days(): array
    {
        $days = [];

        for ($i = self::DAYS - 1; $i >= 0; $i--) {
            $days[] = now()->subDays($i)->toDateString();
        }

        return $days;
    }

    /** @return array<string, int> date => rows created that day */
    public static function counts(Builder $query): array
    {
        $found = $query
            ->where('created_at', '>=', now()->subDays(self::DAYS - 1)->startOfDay())
            ->selectRaw('created_at::date as day, count(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $counts = [];

        foreach (self::days() as $day) {
            $counts[$day] = (int) ($found[$day] ?? 0);
        }

        return $counts;
    }
}

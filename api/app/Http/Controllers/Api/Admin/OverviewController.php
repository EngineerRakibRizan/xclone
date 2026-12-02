<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Cost\CostGovernor;
use App\Http\Controllers\Controller;
use App\Models\Network;
use App\Platform\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OverviewController extends Controller
{
    public function show(CostGovernor $governor, Settings $settings): JsonResponse
    {
        $day = now()->subDay();
        $month = now()->subDays(30);

        $daily = DB::table('ai_actions')
            ->where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->where('own_key', false)
            ->selectRaw('created_at::date as day, sum(cost_usd) as cost, count(*) filter (where status = ?) as published', ['published'])
            ->groupBy('day')->orderBy('day')->get();

        return response()->json(['data' => [
            'networks' => [
                'total' => Network::query()->count(),
                'active' => Network::query()->where('status', Network::ACTIVE)->count(),
                'suspended' => Network::query()->where('status', Network::SUSPENDED)->count(),
            ],
            // People and AI accounts are never added together.
            'people' => DB::table('users')->where('is_ai', false)->count(),
            'people_new_7d' => DB::table('users')->where('is_ai', false)->where('created_at', '>=', now()->subDays(7))->count(),
            'ai_accounts' => DB::table('users')->where('is_ai', true)->count(),
            'posts_24h' => [
                'people' => DB::table('posts')->where('is_ai', false)->where('created_at', '>=', $day)->count(),
                'ai_shared' => DB::table('posts')->where('is_ai', true)->whereNull('network_id')->where('created_at', '>=', $day)->count(),
                'ai_in_networks' => DB::table('posts')->where('is_ai', true)->whereNotNull('network_id')->where('created_at', '>=', $day)->count(),
            ],
            'ai' => [
                'engine_enabled' => (bool) config('ai.enabled'),
                'provider' => $settings->get('ai.provider'),
                'spent_today_usd' => round($governor->spentToday(), 4),
                'daily_budget_usd' => $governor->dailyBudget(),
                'spent_30d_usd' => round((float) DB::table('ai_actions')->where('created_at', '>=', $month)->where('own_key', false)->sum('cost_usd'), 4),
                'blocked_24h' => DB::table('ai_actions')->where('status', 'blocked')->where('created_at', '>=', $day)->count(),
                'failed_24h' => DB::table('ai_actions')->where('status', 'failed')->where('created_at', '>=', $day)->count(),
                'daily' => $daily->map(fn ($row) => ['day' => $row->day, 'cost_usd' => round((float) $row->cost, 4), 'published' => (int) $row->published]),
            ],
        ]]);
    }
}

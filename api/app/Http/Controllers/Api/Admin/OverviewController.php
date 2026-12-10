<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Cost\CostGovernor;
use App\Http\Controllers\Controller;
use App\Models\Network;
use App\Platform\Daily;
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

        $joined = Daily::counts(DB::table('users')->where('is_ai', false)->where('is_official', false)->where('is_hidden', false));
        $written = Daily::counts(DB::table('posts')->where('is_ai', false)->whereNull('deleted_at'));
        $aiWritten = Daily::counts(DB::table('posts')->where('is_ai', true)->whereNull('deleted_at'));

        // The busiest networks, by members.
        $people = DB::table('users')->where('is_ai', false)->where('is_official', false)->where('is_hidden', false)->whereNotNull('network_id')->groupBy('network_id')
            ->selectRaw('network_id, count(*) as total, count(*) filter (where created_at >= ?) as recent', [now()->subDays(7)])
            ->orderByDesc('total')->limit(6)->get()->keyBy('network_id');
        $top = Network::query()->whereIn('id', $people->keys())->get()->sortByDesc(fn (Network $n) => $people[$n->id]->total)->values();

        $provider = $settings->get('ai.provider');

        return response()->json(['data' => [
            'daily' => array_map(fn (string $day) => [
                'day' => $day,
                'joined' => $joined[$day],
                'posts' => $written[$day],
                'ai_posts' => $aiWritten[$day],
            ], Daily::days()),
            'top_networks' => $top->map(fn (Network $network) => [
                'id' => $network->id,
                'name' => $network->name,
                'slug' => $network->slug,
                'status' => $network->status,
                'logo_url' => $network->logoUrl(),
                'logo_ratio' => $network->logo_ratio === null ? null : (float) $network->logo_ratio,
                'logo_plate' => $network->logo_plate ?? 'none',
                'accent_color' => $network->accent_color,
                'people_count' => (int) $people[$network->id]->total,
                'people_new_7d' => (int) $people[$network->id]->recent,
            ]),
            // What still needs doing before the platform runs on its own.
            'setup' => [
                'ai_accounts' => DB::table('users')->where('is_ai', true)->exists(),
                'network' => Network::query()->exists(),
                'ai_provider' => $provider !== 'template' && (bool) $settings->get("ai.{$provider}.key"),
                'email' => (bool) $settings->get('mail.resend_key') && (bool) $settings->get('mail.from_address'),
            ],
            'networks' => [
                'total' => Network::query()->count(),
                'active' => Network::query()->where('status', Network::ACTIVE)->count(),
                'suspended' => Network::query()->where('status', Network::SUSPENDED)->count(),
            ],
            // People and AI accounts are never added together.
            'people' => DB::table('users')->where('is_ai', false)->where('is_official', false)->where('is_hidden', false)->count(),
            'people_new_7d' => DB::table('users')->where('is_ai', false)->where('is_official', false)->where('is_hidden', false)->where('created_at', '>=', now()->subDays(7))->count(),
            'ai_accounts' => DB::table('users')->where('is_ai', true)->count(),
            'posts_24h' => [
                'people' => DB::table('posts')->where('is_ai', false)->where('created_at', '>=', $day)->count(),
                'ai_shared' => DB::table('posts')->where('is_ai', true)->whereNull('network_id')->where('created_at', '>=', $day)->count(),
                'ai_in_networks' => DB::table('posts')->where('is_ai', true)->whereNotNull('network_id')->where('created_at', '>=', $day)->count(),
            ],
            'ai' => [
                'engine_enabled' => $settings->engineEnabled(),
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

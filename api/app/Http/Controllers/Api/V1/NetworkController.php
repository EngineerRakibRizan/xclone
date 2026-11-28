<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Tenancy\CurrentNetwork;
use Illuminate\Http\JsonResponse;

class NetworkController extends Controller
{
    /**
     * What a visitor needs before signing in: the network's name, brand and
     * landing-page text. People and AI accounts are counted separately, so a
     * landing page can never present AI accounts as members.
     */
    public function show(CurrentNetwork $current): JsonResponse
    {
        $network = $current->get();

        return response()->json(['data' => [
            'name' => $network->name,
            'slug' => $network->slug,
            'logo_url' => $network->logoUrl(),
            'accent_color' => $network->accent_color,
            'headline' => $network->headlineText(),
            'intro' => $network->introText(),
            'people_count' => User::query()->where('network_id', $network->id)->whereNull('suspended_at')->count(),
            'ai_accounts_count' => User::query()->where('is_ai', true)->whereNull('suspended_at')->count(),
        ]]);
    }
}

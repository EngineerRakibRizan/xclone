<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Networks\NetworkEditor;
use App\Tenancy\CurrentNetwork;
use Illuminate\Http\JsonResponse;

class NetworkController extends Controller
{
    /**
     * What a visitor needs before signing in: the network's name, brand and
     * landing page. People and AI accounts are counted separately, so a
     * landing page can never present AI accounts as members.
     */
    public function show(CurrentNetwork $current): JsonResponse
    {
        $network = $current->get();

        return response()->json(['data' => [
            ...NetworkEditor::content($network),
            'people_count' => User::query()->people()->where('network_id', $network->id)->whereNull('suspended_at')->count(),
            'ai_accounts_count' => User::query()->where('is_ai', true)->whereNull('suspended_at')->count(),
            'has_custom_terms' => (bool) $network->terms_text,
            'has_custom_privacy' => (bool) $network->privacy_text,
        ]]);
    }

    /** The network's own Terms or Privacy text, or null to use the standard page. */
    public function page(CurrentNetwork $current, string $page): JsonResponse
    {
        $network = $current->get();

        return response()->json(['data' => [
            'text' => $page === 'terms' ? $network->terms_text : $network->privacy_text,
        ]]);
    }
}

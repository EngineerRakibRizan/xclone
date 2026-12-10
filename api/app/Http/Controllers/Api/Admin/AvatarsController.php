<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Avatars\AvatarGenerator;
use App\Ai\Avatars\AvatarUnavailable;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateAvatars;
use App\Models\AvatarBatch;
use App\Models\User;
use App\Platform\Settings;
use App\Tenancy\NetworkScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Profile pictures for automated profiles: how many have one, making more
 * in the background, and trying the picture service out first.
 */
class AvatarsController extends Controller
{
    private const MAX_AT_ONCE = 5000;

    public function __construct(private Settings $settings, private AvatarGenerator $generator) {}

    public function index(): JsonResponse
    {
        $profiles = fn () => User::query()->withoutGlobalScope(NetworkScope::class)->where('is_ai', true);
        $running = AvatarBatch::query()->whereIn('status', ['queued', 'running'])->latest('id')->first();

        return response()->json(['data' => [
            'ready' => $this->generator->ready(),
            'model' => (string) $this->settings->get('ai.avatars.model'),
            'price' => (float) $this->settings->get('ai.avatars.price'),
            'max_at_once' => self::MAX_AT_ONCE,
            'counts' => [
                'profiles' => $profiles()->count(),
                'with_picture' => $profiles()->whereNotNull('avatar_path')->count(),
                // Not yet looked at. About one in seven of these will be left without a picture on purpose.
                'waiting' => GenerateAvatars::waiting()->count(),
            ],
            'spent' => (float) AvatarBatch::query()->sum('cost_usd'),
            'running' => $running ? $this->batchData($running) : null,
            'last' => ($last = AvatarBatch::query()->latest('id')->first()) ? $this->batchData($last) : null,
            'sample' => $profiles()->whereNotNull('avatar_path')->whereNotNull('ai_profile->avatar')->inRandomOrder()->limit(12)->get()
                ->map(fn (User $u) => ['name' => $u->name, 'username' => $u->username, 'avatar_url' => $u->avatarUrl()]),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['count' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AT_ONCE]]);

        if (! $this->generator->ready()) {
            return response()->json(['message' => 'Save a Gemini key in Settings first.'], 422);
        }

        if (AvatarBatch::query()->whereIn('status', ['queued', 'running'])->exists()) {
            return response()->json(['message' => 'A run is already in progress. Stop it or wait for it to finish.'], 422);
        }

        // Profiles a past run could not make a picture for get another chance.
        DB::table('users')->where('is_ai', true)->whereNull('avatar_path')->where('ai_profile->avatar', 'failed')
            ->update(['ai_profile' => DB::raw("(ai_profile::jsonb - 'avatar')::json")]);

        $batch = AvatarBatch::create(['requested' => min($data['count'], max(1, GenerateAvatars::waiting()->count()))]);
        GenerateAvatars::dispatch($batch->id);

        return response()->json(['data' => $this->batchData($batch->fresh())], 201);
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'model' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9.\-]+$/i'],
            'price' => ['required', 'numeric', 'min:0', 'max:5'],
        ]);

        $this->settings->set('ai.avatars.model', $data['model']);
        $this->settings->set('ai.avatars.price', (string) $data['price']);

        return response()->json(['data' => ['model' => $data['model'], 'price' => (float) $data['price']]]);
    }

    /** Makes one picture and shows it, without saving it anywhere. One picture is charged by Google. */
    public function test(): JsonResponse
    {
        try {
            $bytes = app(AvatarGenerator::class)->generate(
                'A casual profile photo of a woman in her thirties, at a café table, smiling slightly. An ordinary person, not a model. '
                .'Taken on a phone in natural light, like a real snapshot. Head and shoulders, square picture. No text, no watermark, no logos.'
            );
        } catch (AvatarUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $type = @getimagesizefromstring($bytes)['mime'] ?? 'image/jpeg';

        return response()->json(['data' => ['image' => 'data:'.$type.';base64,'.base64_encode($bytes)]]);
    }

    public function stop(): JsonResponse
    {
        AvatarBatch::query()->whereIn('status', ['queued', 'running'])->update(['status' => 'stopped']);

        return response()->json(['data' => ['stopped' => true]]);
    }

    /** @return array<string, mixed> */
    private function batchData(AvatarBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'requested' => $batch->requested,
            'made' => $batch->made,
            'failed' => $batch->failed,
            'status' => $batch->status,
            'cost_usd' => $batch->cost_usd,
            'error' => $batch->error,
            'started_at' => $batch->created_at?->toIso8601String(),
        ];
    }
}

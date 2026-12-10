<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Persona\PersonaFactory;
use App\Http\Controllers\Controller;
use App\Jobs\CreatePersonas;
use App\Models\Interest;
use App\Models\PersonaBatch;
use App\Models\User;
use App\Platform\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Bulk creation of the shared pool of automated profiles — the ones every
 * network sees. The owner enters a number, or pastes a list of names, picks
 * the topics and languages, and the profiles are made (in the background for
 * large runs) and then post on their own once the engine is on.
 */
class ProfilesController extends Controller
{
    /** The languages offered for generated content. The model writes in these. */
    private const LANGUAGES = [
        'en' => 'English', 'es' => 'Spanish', 'pt' => 'Portuguese', 'fr' => 'French', 'de' => 'German',
        'ar' => 'Arabic', 'hi' => 'Hindi', 'bn' => 'Bengali', 'id' => 'Indonesian', 'tr' => 'Turkish',
        'ru' => 'Russian', 'ja' => 'Japanese', 'zh' => 'Chinese', 'it' => 'Italian', 'ur' => 'Urdu',
    ];

    private const MAX_AT_ONCE = 20000;

    public function __construct(private Settings $settings) {}

    public function index(): JsonResponse
    {
        $shared = fn () => User::query()->where('is_ai', true)->whereNull('network_id');

        return response()->json(['data' => [
            'pool' => [
                'total' => $shared()->count(),
                'active' => $shared()->whereNull('suspended_at')->where('ai_paused', false)->count(),
                'paused' => $shared()->where('ai_paused', true)->count(),
                'posts_24h' => DB::table('posts')->where('is_ai', true)->whereNull('network_id')->whereNull('deleted_at')->where('created_at', '>=', now()->subDay())->count(),
            ],
            'running' => $this->batchData(PersonaBatch::query()->whereNull('network_id')->whereIn('status', ['queued', 'running'])->latest('id')->first()),
            'recent' => PersonaBatch::query()->whereNull('network_id')->latest('id')->limit(8)->get()->map(fn (PersonaBatch $b) => $this->batchData($b)),
            'topics' => Interest::query()->orderBy('position')->get(['slug', 'name']),
            'languages' => collect(self::LANGUAGES)->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values(),
            'engine_enabled' => $this->settings->engineEnabled(),
            'pace' => $this->settings->actionsPerTick(),
            'max_at_once' => self::MAX_AT_ONCE,
            'sample' => $shared()->inRandomOrder()->limit(8)->get()->map(fn (User $u) => [
                'name' => $u->name, 'username' => $u->username, 'avatar_url' => $u->avatarUrl(), 'language' => $u->language,
            ]),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        // Drop blank lines from a pasted list before the per-name rules run.
        if (is_array($request->input('names'))) {
            $request->merge(['names' => array_values(array_filter(array_map(fn ($n) => is_string($n) ? trim($n) : $n, $request->input('names')), fn ($n) => $n !== '' && $n !== null))]);
        }

        $data = $request->validate([
            'names' => ['nullable', 'array', 'max:'.self::MAX_AT_ONCE],
            'names.*' => ['string', 'min:2', 'max:50', 'not_regex:~[<>@#/\\\\]|https?:~i'],
            'count' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AT_ONCE],
            'name_style' => ['nullable', Rule::in(PersonaFactory::NAME_STYLES)],
            'topics' => ['nullable', 'array'],
            'topics.*' => ['string', Rule::exists('interests', 'slug')],
            'languages' => ['nullable', 'array'],
            'languages.*' => ['string', Rule::in(array_keys(self::LANGUAGES))],
        ], [
            'names.*.not_regex' => 'Names cannot contain links or the characters < > @ # / and backslash.',
        ]);

        // Blank lines in a pasted list are not names.
        $names = array_values(array_filter(array_map('trim', $data['names'] ?? []), fn ($n) => $n !== ''));
        $count = (int) ($data['count'] ?? 0);
        $total = count($names) + $count;

        if ($total < 1) {
            return response()->json(['message' => 'Enter a number of profiles, or paste at least one name.', 'errors' => ['count' => ['Enter a number of profiles, or paste at least one name.']]], 422);
        }

        if ($total > self::MAX_AT_ONCE) {
            return response()->json(['message' => 'Create at most '.number_format(self::MAX_AT_ONCE).' at a time.', 'errors' => ['count' => ['Create at most '.number_format(self::MAX_AT_ONCE).' at a time.']]], 422);
        }

        $batch = PersonaBatch::create([
            'network_id' => null,
            'requested' => $total,
            'name_style' => $data['name_style'] ?? 'person',
            'topics' => ['names' => $names, 'interests' => $data['topics'] ?? []],
            'languages' => $data['languages'] ?? ['en'],
        ]);

        // A small run finishes inline so the owner sees the profiles at once;
        // a large one goes to the background worker and is polled.
        $total <= 100 ? CreatePersonas::dispatchSync($batch->id) : CreatePersonas::dispatch($batch->id);

        return response()->json(['data' => $this->batchData($batch->fresh())], 201);
    }

    /** Deletes everything the shared profiles posted, or the shared profiles themselves. */
    public function wipe(Request $request, \App\Networks\NetworkWiper $wiper): JsonResponse
    {
        $data = $request->validate([
            'what' => ['required', Rule::in(\App\Networks\NetworkWiper::SHARED)],
            'confirm' => ['required', 'in:delete'],
        ], ['confirm.in' => 'Type "delete" to confirm.']);

        if (PersonaBatch::query()->whereIn('status', ['queued', 'running'])->exists()) {
            return response()->json(['message' => 'Profiles are being created right now. Wait for that to finish first.'], 422);
        }

        return response()->json(['data' => ['deleted' => $wiper->shared($data['what'])]]);
    }

    public function batch(int $id): JsonResponse
    {
        return response()->json(['data' => $this->batchData(PersonaBatch::query()->whereNull('network_id')->findOrFail($id))]);
    }

    /** @return array<string, mixed>|null */
    private function batchData(?PersonaBatch $batch): ?array
    {
        if (! $batch) {
            return null;
        }

        return [
            'id' => $batch->id,
            'requested' => $batch->requested,
            'created' => $batch->created,
            'status' => $batch->status,
            'error' => $batch->error,
            'started_at' => $batch->created_at?->toIso8601String(),
        ];
    }
}

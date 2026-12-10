<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Avatars\AvatarGenerator;
use App\Ai\Avatars\AvatarLibrary;
use App\Ai\Avatars\AvatarUnavailable;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateAvatars;
use App\Models\AvatarBatch;
use App\Models\AvatarPhoto;
use App\Models\User;
use App\Platform\Settings;
use App\Tenancy\NetworkScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Profile pictures for automated profiles: how many have one, making more
 * in the background, and trying the picture service out first.
 */
class AvatarsController extends Controller
{
    private const MAX_AT_ONCE = 5000;

    public const SOURCES = ['generate', 'library'];

    public function __construct(private Settings $settings, private AvatarGenerator $generator, private AvatarLibrary $library) {}

    private function source(): string
    {
        return in_array($source = $this->settings->get('ai.avatars.source'), self::SOURCES, true) ? $source : 'generate';
    }

    public function index(): JsonResponse
    {
        $profiles = fn () => User::query()->withoutGlobalScope(NetworkScope::class)->where('is_ai', true);
        $running = AvatarBatch::query()->whereIn('status', ['queued', 'running'])->latest('id')->first();

        return response()->json(['data' => [
            // generate: made by Gemini. library: taken from the owner's uploaded pictures.
            'source' => $this->source(),
            'library' => $this->library->counts(),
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
        $fromLibrary = $this->source() === 'library';
        $data = $request->validate(['count' => [$fromLibrary ? 'nullable' : 'required', 'integer', 'min:1', 'max:'.self::MAX_AT_ONCE]]);

        if (! $fromLibrary && ! $this->generator->ready()) {
            return response()->json(['message' => 'Save a Gemini key in Settings first.'], 422);
        }

        if ($fromLibrary && AvatarPhoto::query()->whereNull('user_id')->doesntExist()) {
            return response()->json(['message' => 'Upload some pictures first. Every picture in the library is already in use.'], 422);
        }

        if (AvatarBatch::query()->whereIn('status', ['queued', 'running'])->exists()) {
            return response()->json(['message' => 'A run is already in progress. Stop it or wait for it to finish.'], 422);
        }

        // Profiles a past run could not make a picture for get another chance.
        DB::table('users')->where('is_ai', true)->whereNull('avatar_path')->where('ai_profile->avatar', 'failed')
            ->update(['ai_profile' => DB::raw("(ai_profile::jsonb - 'avatar')::json")]);

        // Uploaded pictures cost nothing, so every waiting profile is gone through.
        $waiting = max(1, GenerateAvatars::waiting()->count());
        $batch = AvatarBatch::create(['requested' => $fromLibrary ? $waiting : min($data['count'], $waiting)]);
        // Handing out uploaded pictures is quick, so a modest number is done
        // at once; generating, or a very large pool, goes to the background.
        $fromLibrary && $waiting <= 2000 ? GenerateAvatars::dispatchSync($batch->id) : GenerateAvatars::dispatch($batch->id);

        return response()->json(['data' => $this->batchData($batch->fresh())], 201);
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source' => ['sometimes', Rule::in(self::SOURCES)],
            'model' => ['sometimes', 'string', 'max:80', 'regex:/^[a-z0-9.\-]+$/i'],
            'price' => ['sometimes', 'numeric', 'min:0', 'max:5'],
        ]);

        foreach ($data as $key => $value) {
            $this->settings->set('ai.avatars.'.$key, (string) $value);
        }

        return response()->json(['data' => ['source' => $this->source(), 'model' => (string) $this->settings->get('ai.avatars.model'), 'price' => (float) $this->settings->get('ai.avatars.price')]]);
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

    /**
     * Adds pictures to the library. The dashboard sends them a few at a time,
     * already shrunk in the browser, so thousands can be uploaded in one go.
     */
    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(AvatarPhoto::KINDS)],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['image', 'mimes:jpeg,png,webp', 'max:8192'],
        ], ['files.*.image' => 'Only pictures can be uploaded (JPEG, PNG or WebP).']);

        $added = 0;
        foreach ($request->file('files') as $file) {
            $this->library->add($file->get(), $data['kind']);
            $added++;
        }

        return response()->json(['data' => ['added' => $added, 'library' => $this->library->counts()]], 201);
    }

    /** Removes pictures nobody is using from the library, for one set or all. */
    public function removeUnused(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['nullable', Rule::in(AvatarPhoto::KINDS)]]);
        $unused = AvatarPhoto::query()->whereNull('user_id')->when($data['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind));

        Storage::disk('public')->delete($unused->pluck('path')->all());
        $removed = $unused->delete();

        return response()->json(['data' => ['removed' => $removed, 'library' => $this->library->counts()]]);
    }

    /**
     * Takes the picture off every automated profile, so they can be done
     * again from the other source. Uploaded pictures go back into the
     * library; generated ones are deleted.
     */
    public function clear(Request $request): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'in:remove']], ['confirm.in' => 'Type "remove" to confirm.']);

        if (AvatarBatch::query()->whereIn('status', ['queued', 'running'])->exists()) {
            return response()->json(['message' => 'Stop the run in progress first.'], 422);
        }

        $cleared = DB::transaction(function () {
            $generated = DB::table('users')->where('is_ai', true)->where('avatar_path', 'like', 'avatars/auto/%')->pluck('avatar_path')->all();
            AvatarPhoto::query()->whereNotNull('user_id')->update(['user_id' => null]);

            $cleared = DB::table('users')->where('is_ai', true)
                ->where(fn ($q) => $q->where('avatar_path', 'like', 'avatars/auto/%')->orWhere('avatar_path', 'like', 'avatars/library/%')->orWhereNotNull('ai_profile->avatar'))
                ->update(['avatar_path' => null, 'ai_profile' => DB::raw("(ai_profile::jsonb - 'avatar')::json")]);

            Storage::disk('public')->delete($generated);

            return $cleared;
        });

        return response()->json(['data' => ['cleared' => $cleared]]);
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

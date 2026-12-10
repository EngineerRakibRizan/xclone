<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Ai\Text\GenerationFailed;
use App\Ai\Text\TextGenerators;
use App\Http\Controllers\Controller;
use App\Mail\Mailer;
use App\Mail\MailFailed;
use App\Models\Post;
use App\Models\User;
use App\Networks\NetworkEditor;
use App\Platform\Daily;
use App\Social\PostPublisher;
use App\Tenancy\CurrentNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * What a network's own administrator can do. Every action here is limited
 * to the network the request is for; nothing reaches another network or the
 * shared AI accounts.
 */
class ManageController extends Controller
{
    public function __construct(private CurrentNetwork $current, private NetworkEditor $editor) {}

    public function overview(): JsonResponse
    {
        $id = $this->current->id();
        $network = $this->current->get();
        $week = now()->subDays(7);

        // People only: the network's own AI accounts are never members.
        $members = fn () => DB::table('users')->where('network_id', $id)->where('is_ai', false)->where('is_official', false)->where('is_hidden', false);
        $posts = fn (bool $ai) => DB::table('posts')->where('network_id', $id)->where('is_ai', $ai)->whereNull('deleted_at');

        $joined = Daily::counts($members());
        $written = Daily::counts($posts(false));
        $replies = Daily::counts($posts(true));

        $people = $members()->count();

        return response()->json(['data' => [
            'people' => $people,
            'people_new_7d' => $members()->where('created_at', '>=', $week)->count(),
            'suspended' => $members()->whereNotNull('suspended_at')->count(),
            'posts_7d' => $posts(false)->where('created_at', '>=', $week)->count(),
            'ai_replies_7d' => $posts(true)->where('created_at', '>=', $week)->count(),
            'own_key_cost_30d' => round((float) DB::table('ai_actions')->where('network_id', $id)->where('own_key', true)->where('created_at', '>=', now()->subDays(30))->sum('cost_usd'), 4),

            // One entry per day, oldest first. People and AI stay separate series.
            'daily' => array_map(fn (string $day) => [
                'day' => $day,
                'joined' => $joined[$day],
                'posts' => $written[$day],
                'ai_replies' => $replies[$day],
            ], Daily::days()),

            'recent_members' => User::query()->people()->where('network_id', $id)->orderByDesc('id')->limit(6)->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'avatar_url' => $user->avatarUrl(),
                    'role' => $user->role,
                    'joined_at' => $user->created_at?->toIso8601String(),
                ]),

            'recent_posts' => Post::query()->where('network_id', $id)->where('is_ai', false)->with('user')->orderByDesc('id')->limit(6)->get()
                ->map(fn (Post $post) => [
                    'id' => $post->id,
                    'body' => Str::limit((string) $post->body, 140),
                    'name' => $post->user?->name,
                    'username' => $post->user?->username,
                    'avatar_url' => $post->user?->avatarUrl(),
                    'created_at' => $post->created_at?->toIso8601String(),
                ]),

            // What is still worth doing before inviting people.
            'setup' => [
                'logo' => (bool) $network->logo_path,
                'banner' => (bool) $network->banner_path,
                'text' => (bool) ($network->headline || $network->intro),
                'members' => $people > 1,
            ],

            // The shared AI accounts every network sees. Never counted as members.
            'ai' => [
                'accounts' => DB::table('users')->where('is_ai', true)->whereNull('suspended_at')->count(),
                // Of those, the ones created for this network alone.
                'own_accounts' => DB::table('users')->where('is_ai', true)->where('network_id', $id)->whereNull('suspended_at')->count(),
                'shared_posts_24h' => DB::table('posts')->where('is_ai', true)->whereNull('network_id')->whereNull('deleted_at')->where('created_at', '>=', now()->subDay())->count(),
                'own_key_allowed' => (bool) $network->allow_own_ai_keys,
                'own_key_active' => (bool) $network->usesOwnAiKey(),
            ],
        ]]);
    }

    public function network(): JsonResponse
    {
        return response()->json(['data' => $this->payload()]);
    }

    public function updateNetwork(Request $request): JsonResponse
    {
        $this->editor->updateContent($this->current->get(), $request->validate(NetworkEditor::contentRules()));

        return response()->json(['data' => $this->payload()]);
    }

    public function storeImage(Request $request, string $kind): JsonResponse
    {
        $request->validate(NetworkEditor::imageRules($kind));

        try {
            $this->editor->storeImage($this->current->get(), $kind, $request->file('image'));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->payload()]);
    }

    public function removeImage(Request $request, string $kind): JsonResponse
    {
        $this->editor->removeImage($this->current->get(), $kind, $request->has('index') ? (int) $request->query('index') : null);

        return response()->json(['data' => $this->payload()]);
    }

    public function updateIntegrations(Request $request): JsonResponse
    {
        try {
            $this->editor->updateIntegrations($this->current->get(), $request->validate(NetworkEditor::integrationRules()));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json(['data' => $this->payload()]);
    }

    public function testAi(TextGenerators $generators): JsonResponse
    {
        $network = $this->current->get();

        if (! $network->usesOwnAiKey()) {
            return response()->json(['ok' => false, 'message' => 'Save a provider and key first.'], 422);
        }

        try {
            $result = $generators->test($network->ai_provider, $network->ai_key, $network->ai_model);
        } catch (GenerationFailed $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'text' => $result->text, 'model' => $result->model]);
    }

    public function testEmail(Request $request, Mailer $mailer): JsonResponse
    {
        $network = $this->current->get();

        if (! $network->usesOwnMailKey()) {
            return response()->json(['ok' => false, 'message' => 'Save a Resend key and a sender address first.'], 422);
        }

        try {
            // Only ever to the administrator's own address.
            $mailer->test($network->mail_key, $network->mail_from_address, $network->mail_from_name ?: $network->name, $request->user()->getAttributes()['email']);
        } catch (MailFailed $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function members(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $members = User::query()
            ->people()
            ->where('network_id', $this->current->id())
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'ilike', $like)->orWhere('username', 'ilike', $like)->orWhere('email', 'ilike', $like)))
            ->orderByDesc('id')
            ->paginate(30);

        return response()->json([
            'data' => $members->getCollection()->map(fn (User $user) => $this->member($user)),
            'meta' => ['total' => $members->total(), 'page' => $members->currentPage(), 'last_page' => $members->lastPage()],
        ]);
    }

    public function updateMember(Request $request, int $id): JsonResponse
    {
        // Members of this network only: never a shared AI account.
        $member = User::query()->people()->where('network_id', $this->current->id())->findOrFail($id);

        $data = $request->validate([
            'role' => ['sometimes', Rule::in(['user', 'operator', 'network_admin'])],
            'suspended' => ['sometimes', 'boolean'],
        ]);

        if ($member->id === $request->user()->id) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own role or suspend yourself.']);
        }

        if ($request->user()->role !== 'network_admin' && (isset($data['role']) || $member->role !== 'user')) {
            return response()->json(['message' => 'Only an administrator can change roles or suspend a colleague.'], 403);
        }

        if (isset($data['role'])) {
            $member->role = $data['role'];
        }

        if (array_key_exists('suspended', $data)) {
            $member->suspended_at = $data['suspended'] ? ($member->suspended_at ?? now()) : null;

            if ($data['suspended']) {
                $member->tokens()->delete();
            }
        }

        $member->save();

        return response()->json(['data' => $this->member($member)]);
    }

    /** Remove a post made inside this network. Shared AI posts are not the network's to delete. */
    /** @return array<string, mixed> */
    private function payload(): array
    {
        $network = $this->current->get()->fresh();

        return [
            ...NetworkEditor::content($network),
            'headline_custom' => $network->headline,
            'intro_custom' => $network->intro,
            'terms_text' => $network->terms_text,
            'privacy_text' => $network->privacy_text,
            'templates' => config('xclone.landing_templates'),
            'integrations' => NetworkEditor::integrations($network),
        ];
    }

    /** @return array<string, mixed> */
    private function member(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->getAttributes()['email'],
            'role' => $user->role,
            'suspended' => $user->suspended_at !== null,
            'email_verified' => $user->email_verified_at !== null,
            'posts_count' => (int) $user->posts_count,
            'joined_at' => $user->created_at?->toIso8601String(),
        ];
    }
}

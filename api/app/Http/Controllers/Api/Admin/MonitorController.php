<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiAction;
use App\Models\Network;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The platform owner's view across every network: the people registered,
 * what the AI accounts have been doing, and how private messaging is going.
 *
 * Message monitoring is numbers only. The owner sees how many conversations
 * are waiting and for how long, never what anyone wrote.
 */
class MonitorController extends Controller
{
    private const ROLES = ['user', 'operator', 'network_admin'];

    // --- Registered users --------------------------------------------------------

    public function users(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:80'],
            'network' => ['nullable', 'integer'],
            'role' => ['nullable', Rule::in(self::ROLES)],
            'status' => ['nullable', Rule::in(['active', 'suspended', 'unverified'])],
        ]);

        $like = isset($filters['search']) ? '%'.addcslashes(mb_strtolower(ltrim(trim($filters['search']), '@')), '%_\\').'%' : null;

        $users = User::query()->people()
            ->when($like, fn ($q) => $q->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$like])
                ->orWhereRaw('lower(username) like ?', [$like])->orWhereRaw('lower(email) like ?', [$like])))
            ->when($filters['network'] ?? null, fn ($q, $network) => $q->where('network_id', $network))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when(($filters['status'] ?? null) === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->whereNull('suspended_at'))
            ->when(($filters['status'] ?? null) === 'unverified', fn ($q) => $q->whereNull('email_verified_at'))
            ->orderByDesc('id')
            ->paginate(30);

        $networks = Network::query()->orderBy('name')->get(['id', 'name', 'slug']);
        $names = $networks->keyBy('id');

        return response()->json([
            'data' => $users->getCollection()->map(fn (User $user) => $this->user($user, $names->get($user->network_id))),
            'meta' => ['total' => $users->total(), 'page' => $users->currentPage(), 'last_page' => $users->lastPage()],
            'networks' => $networks,
            'totals' => [
                'people' => User::query()->people()->count(),
                'suspended' => User::query()->people()->whereNotNull('suspended_at')->count(),
                'operators' => User::query()->people()->where('role', 'operator')->count(),
                'administrators' => User::query()->people()->where('role', 'network_admin')->count(),
            ],
        ]);
    }

    /** Suspend or reactivate an account, or make it a member, operator or administrator of its network. */
    public function updateUser(Request $request, int $id): JsonResponse
    {
        $user = User::query()->people()->findOrFail($id);

        $data = $request->validate([
            'role' => ['sometimes', Rule::in(self::ROLES)],
            'suspended' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['role'])) {
            // A network must keep someone who can run it.
            if ($user->role === 'network_admin' && $data['role'] !== 'network_admin'
                && ! User::query()->people()->active()->where('network_id', $user->network_id)->where('role', 'network_admin')->where('id', '!=', $user->id)->exists()) {
                throw ValidationException::withMessages(['role' => 'This is the network\'s only administrator. Make someone else an administrator first.']);
            }

            $user->role = $data['role'];
        }

        if (array_key_exists('suspended', $data)) {
            $user->suspended_at = $data['suspended'] ? ($user->suspended_at ?? now()) : null;

            if ($data['suspended']) {
                $user->tokens()->delete();
            }
        }

        $user->save();

        return response()->json(['data' => $this->user($user, Network::query()->find($user->network_id, ['id', 'name', 'slug']))]);
    }

    /** @return array<string, mixed> */
    private function user(User $user, ?Network $network): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'avatar_url' => $user->avatarUrl(),
            'role' => $user->role,
            'network' => $network ? ['id' => $network->id, 'name' => $network->name, 'slug' => $network->slug] : null,
            'suspended' => $user->isSuspended(),
            'email_verified' => $user->email_verified_at !== null,
            'posts_count' => (int) $user->posts_count,
            'joined_at' => $user->created_at?->toIso8601String(),
        ];
    }

    // --- AI activity -------------------------------------------------------------

    public function aiActivity(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(['post', 'reply', 'like', 'repost', 'follow', 'suggestion'])],
            'status' => ['nullable', Rule::in([AiAction::PUBLISHED, AiAction::BLOCKED, AiAction::SKIPPED, AiAction::FAILED])],
            'network' => ['nullable', 'integer'],
        ]);

        $actions = DB::table('ai_actions as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('networks as n', 'n.id', '=', 'a.network_id')
            ->leftJoin('posts as p', 'p.id', '=', 'a.post_id')
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('a.type', $type))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('a.status', $status))
            ->when($filters['network'] ?? null, fn ($q, $network) => $q->where('a.network_id', $network))
            ->orderByDesc('a.id')
            ->select(['a.id', 'a.type', 'a.status', 'a.reason', 'a.model', 'a.cost_usd', 'a.own_key', 'a.created_at',
                'u.name as account', 'u.username', 'n.name as network', 'p.body as text'])
            ->paginate(40);

        $day = now()->subDay();
        $counts = DB::table('ai_actions')->where('created_at', '>=', $day)->groupBy('type', 'status')
            ->selectRaw('type, status, count(*) as total')->get();

        return response()->json([
            'data' => collect($actions->items())->map(fn ($row) => [
                'id' => $row->id,
                'type' => $row->type,
                'status' => $row->status,
                'reason' => $row->reason,
                'account' => $row->account ?? 'Deleted account',
                'username' => $row->username,
                // Shared activity has no network.
                'network' => $row->network,
                'text' => $row->text === null ? null : mb_substr($row->text, 0, 160),
                'model' => $row->model,
                'cost_usd' => round((float) $row->cost_usd, 6),
                'own_key' => (bool) $row->own_key,
                'at' => Carbon::parse($row->created_at)->toIso8601String(),
            ]),
            'meta' => ['total' => $actions->total(), 'page' => $actions->currentPage(), 'last_page' => $actions->lastPage()],
            'networks' => Network::query()->orderBy('name')->get(['id', 'name']),
            // The last 24 hours, by kind of action and how it ended.
            'last_24h' => collect(['post', 'reply', 'like', 'repost', 'follow', 'suggestion'])->map(fn (string $type) => [
                'type' => $type,
                'published' => (int) $counts->where('type', $type)->where('status', AiAction::PUBLISHED)->sum('total'),
                'blocked' => (int) $counts->where('type', $type)->where('status', AiAction::BLOCKED)->sum('total'),
                'skipped' => (int) $counts->where('type', $type)->where('status', AiAction::SKIPPED)->sum('total'),
                'failed' => (int) $counts->where('type', $type)->where('status', AiAction::FAILED)->sum('total'),
            ]),
        ]);
    }

    // --- Private messaging -------------------------------------------------------

    public function messages(): JsonResponse
    {
        $week = now()->subDays(7);

        $conversations = DB::table('conversations')->whereNotNull('last_message_id')->groupBy('network_id')
            ->selectRaw('network_id')
            ->selectRaw('count(*) filter (where persona_id is not null) as assisted')
            ->selectRaw('count(*) filter (where persona_id is null) as direct')
            ->selectRaw('count(*) filter (where waiting_since is not null) as waiting')
            ->selectRaw('count(*) filter (where waiting_since is not null and assigned_to is null) as unassigned')
            ->selectRaw('min(waiting_since) as oldest')
            ->get()->keyBy('network_id');

        $messages = DB::table('messages as m')->join('conversations as c', 'c.id', '=', 'm.conversation_id')
            ->where('m.created_at', '>=', $week)->groupBy('m.network_id')
            ->selectRaw('m.network_id')
            ->selectRaw('count(*) filter (where c.persona_id is not null and m.sent_by_operator_id is null) as to_ai')
            ->selectRaw('count(*) filter (where m.sent_by_operator_id is not null) as replies')
            ->selectRaw('count(*) filter (where m.from_suggestion) as from_suggestions')
            ->selectRaw('count(*) filter (where c.persona_id is null) as direct')
            ->get()->keyBy('network_id');

        $operators = DB::table('users')->where('is_ai', false)->where('is_official', false)->where('is_hidden', false)->whereNull('suspended_at')
            ->whereIn('role', ['operator', 'network_admin'])->groupBy('network_id')
            ->selectRaw('network_id, count(*) as total')->pluck('total', 'network_id');

        $networks = Network::query()->orderBy('name')->get()->map(function (Network $network) use ($conversations, $messages, $operators) {
            $c = $conversations->get($network->id);
            $m = $messages->get($network->id);

            return [
                'id' => $network->id,
                'name' => $network->name,
                'slug' => $network->slug,
                'status' => $network->status,
                'operators' => (int) ($operators[$network->id] ?? 0),
                'ai_conversations' => (int) ($c->assisted ?? 0),
                'waiting' => (int) ($c->waiting ?? 0),
                'unassigned' => (int) ($c->unassigned ?? 0),
                'oldest_waiting_since' => isset($c->oldest) ? Carbon::parse($c->oldest)->toIso8601String() : null,
                'messages_to_ai_7d' => (int) ($m->to_ai ?? 0),
                'operator_replies_7d' => (int) ($m->replies ?? 0),
                'replies_from_suggestions_7d' => (int) ($m->from_suggestions ?? 0),
                // Between people: counted, never read.
                'member_conversations' => (int) ($c->direct ?? 0),
                'member_messages_7d' => (int) ($m->direct ?? 0),
            ];
        });

        return response()->json(['data' => [
            'networks' => $networks,
            'totals' => [
                'waiting' => $networks->sum('waiting'),
                'unassigned' => $networks->sum('unassigned'),
                'ai_conversations' => $networks->sum('ai_conversations'),
                'operator_replies_7d' => $networks->sum('operator_replies_7d'),
                'messages_to_ai_7d' => $networks->sum('messages_to_ai_7d'),
                'member_messages_7d' => $networks->sum('member_messages_7d'),
                'oldest_waiting_since' => $networks->pluck('oldest_waiting_since')->filter()->min(),
            ],
        ]]);
    }

    /** Reports a business passed up, because the post belongs to a shared profile every network sees. */
    public function reports(): JsonResponse
    {
        $reports = \App\Models\Report::query()->where('status', \App\Models\Report::ESCALATED)
            ->with(['post.user', 'reporter'])->orderByDesc('id')->limit(300)->get();
        $networks = \App\Models\Network::query()->whereIn('id', $reports->pluck('network_id')->unique())->pluck('name', 'id');

        return response()->json(['data' => $reports->groupBy('post_id')->map(fn ($group) => [
            'post' => ($post = $group->first()->post) ? [
                'id' => $post->id,
                'body' => (string) $post->body,
                'removed' => $post->trashed(),
                'author' => $post->user ? ['name' => $post->user->name, 'username' => $post->user->username] : null,
                'created_at' => $post->created_at?->toIso8601String(),
            ] : null,
            'count' => $group->count(),
            'networks' => $group->pluck('network_id')->unique()->map(fn ($id) => $networks[$id] ?? null)->filter()->values(),
            'reasons' => $group->pluck('reason')->unique()->values(),
            'notes' => $group->pluck('note')->filter()->take(5)->values(),
        ])->values()]);
    }

    /** Removes a reported shared post for every network, or decides it can stay. */
    public function settleReports(Request $request, \App\Social\PostPublisher $publisher, int $post): JsonResponse
    {
        $data = $request->validate(['action' => ['required', \Illuminate\Validation\Rule::in(['remove', 'dismiss'])]]);
        $open = \App\Models\Report::query()->where('post_id', $post)->where('status', \App\Models\Report::ESCALATED);
        abort_unless((clone $open)->exists(), 404);

        if ($data['action'] === 'remove' && ($found = \App\Models\Post::query()->find($post))) {
            $publisher->delete($found);
        }

        $open->update(['status' => $data['action'] === 'remove' ? \App\Models\Report::REMOVED : \App\Models\Report::DISMISSED, 'handled_at' => now()]);

        return response()->json(['data' => ['status' => $data['action'] === 'remove' ? 'removed' : 'dismissed']]);
    }
}

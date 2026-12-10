<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Messaging\Messenger;
use App\Models\Conversation;
use App\Models\ConversationNote;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The operator console: the conversations members hold with AI accounts in
 * this network. Operators read them, answer through the AI profile, assign
 * them to each other and leave notes. Conversations between two people are
 * never listed or readable here.
 */
class ConsoleController extends Controller
{
    public function __construct(private Messenger $messenger) {}

    private function assisted(): Builder
    {
        return Conversation::query()->assisted()->whereNotNull('last_message_id');
    }

    /** Counts for the menu badge and the console's filters, and who can be assigned. */
    public function summary(Request $request): JsonResponse
    {
        $me = $request->user();

        return response()->json(['data' => [
            'waiting' => $this->assisted()->whereNotNull('waiting_since')->count(),
            'unassigned' => $this->assisted()->whereNotNull('waiting_since')->whereNull('assigned_to')->count(),
            'mine' => $this->assisted()->where('assigned_to', $me->id)->whereNotNull('waiting_since')->count(),
            'all' => $this->assisted()->count(),
            'oldest_waiting_since' => $this->assisted()->min('waiting_since'),
            'operators' => $this->operators()->map(fn (User $user) => self::person($user)),
            'personas' => User::query()->where(fn ($q) => $q->where('is_ai', true)->orWhere('is_official', true))
                ->whereIn('id', $this->assisted()->select('persona_id'))->orderBy('name')->get()
                ->map(fn (User $user) => self::person($user)),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $me = $request->user();
        $filter = $request->query('filter', 'waiting');

        $conversations = $this->assisted()
            ->when($filter === 'waiting', fn ($q) => $q->whereNotNull('waiting_since'))
            ->when($filter === 'unassigned', fn ($q) => $q->whereNotNull('waiting_since')->whereNull('assigned_to'))
            ->when($filter === 'mine', fn ($q) => $q->where('assigned_to', $me->id))
            ->when($request->integer('persona'), fn ($q, $persona) => $q->where('persona_id', $persona))
            ->with(['member', 'persona', 'assignee', 'lastMessage'])
            // Longest wait first; answered conversations after, newest first.
            ->orderByRaw('waiting_since is null, waiting_since asc, last_message_at desc')
            ->paginate(30);

        return response()->json([
            'data' => $conversations->getCollection()->map(fn (Conversation $c) => $this->row($c)),
            'meta' => ['total' => $conversations->total(), 'page' => $conversations->currentPage(), 'last_page' => $conversations->lastPage()],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $conversation = $this->find($id)->load(['member', 'persona', 'assignee', 'lastMessage']);

        $messages = $conversation->messages()->with('operator')
            ->when($request->integer('after'), fn ($q, $after) => $q->where('id', '>', $after))
            ->orderByDesc('id')->limit(200)->get()->reverse()->values();

        return response()->json([
            'data' => $this->row($conversation),
            'messages' => $messages->map(fn (Message $m) => self::message($m, $conversation)),
            'notes' => $conversation->notes()->with('author')->orderBy('id')->get()->map(fn (ConversationNote $note) => self::note($note)),
        ]);
    }

    /** Answers the member through the AI profile. Shown to them as human-assisted. */
    public function reply(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.Message::MAX_LENGTH],
            'from_suggestion' => ['sometimes', 'boolean'],
        ]);

        $conversation = $this->find($id);
        $message = $this->messenger->replyAsPersona($conversation, $request->user(), $data['body'], (bool) ($data['from_suggestion'] ?? false));

        return response()->json([
            'data' => self::message($message->load('operator'), $conversation),
            'conversation' => $this->row($conversation->load(['member', 'persona', 'assignee', 'lastMessage'])),
        ], 201);
    }

    /** An AI-written draft. Nothing is sent. */
    public function suggest(int $id): JsonResponse
    {
        return response()->json(['data' => ['text' => $this->messenger->suggest($this->find($id))]]);
    }

    public function assign(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['operator_id' => ['present', 'nullable', 'integer']]);
        $conversation = $this->find($id);

        if ($data['operator_id'] !== null && ! $this->operators()->contains('id', $data['operator_id'])) {
            throw ValidationException::withMessages(['operator_id' => 'Choose one of this community\'s operators.']);
        }

        $conversation->forceFill(['assigned_to' => $data['operator_id']])->save();

        return response()->json(['data' => $this->row($conversation->load(['member', 'persona', 'assignee', 'lastMessage']))]);
    }

    public function addNote(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $conversation = $this->find($id);

        $note = $conversation->notes()->create([
            'network_id' => $conversation->network_id,
            'author_id' => $request->user()->id,
            'body' => trim($data['body']),
            'created_at' => now(),
        ]);

        return response()->json(['data' => self::note($note->load('author'))], 201);
    }

    /** Nothing more to say: takes the conversation out of the waiting list without a reply. */
    public function settle(int $id): JsonResponse
    {
        $conversation = $this->find($id);
        $conversation->forceFill(['waiting_since' => null])->save();

        return response()->json(['data' => $this->row($conversation->load(['member', 'persona', 'assignee', 'lastMessage']))]);
    }

    private function find(int $id): Conversation
    {
        return $this->assisted()->findOrFail($id);
    }

    /** @return Collection<int, User> */
    private function operators()
    {
        return User::query()->people()->active()->whereIn('role', ['operator', 'network_admin'])
            ->whereNotNull('network_id')->orderBy('name')->get();
    }

    /** @return array<string, mixed> */
    private function row(Conversation $conversation): array
    {
        $last = $conversation->lastMessage;

        return [
            'id' => $conversation->id,
            'member' => $conversation->member ? self::person($conversation->member) : null,
            'persona' => $conversation->persona ? self::person($conversation->persona) : null,
            'assignee' => $conversation->assignee ? self::person($conversation->assignee) : null,
            'waiting_since' => $conversation->waiting_since?->toIso8601String(),
            'last_message' => $last ? [
                'body' => mb_substr($last->body, 0, 140),
                'from_member' => $last->sender_id === $conversation->member_id,
                'at' => $last->created_at?->toIso8601String(),
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function person(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'username' => $user->username, 'is_ai' => (bool) $user->is_ai, 'is_official' => (bool) $user->is_official, 'avatar_url' => $user->avatarUrl()];
    }

    /** @return array<string, mixed> */
    private static function message(Message $message, Conversation $conversation): array
    {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'from_member' => $message->sender_id === $conversation->member_id,
            // Operators see which colleague answered; the member only sees "human-assisted".
            'operator' => $message->operator ? ['id' => $message->operator->id, 'name' => $message->operator->name] : null,
            'from_suggestion' => (bool) $message->from_suggestion,
            'at' => $message->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private static function note(ConversationNote $note): array
    {
        return ['id' => $note->id, 'body' => $note->body, 'author' => $note->author?->name ?? 'Former operator', 'at' => $note->created_at?->toIso8601String()];
    }
}

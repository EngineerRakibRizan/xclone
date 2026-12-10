<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Messaging\Messenger;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A member's own private messages. Only a participant can reach a conversation. */
class ConversationController extends Controller
{
    public function __construct(private Messenger $messenger) {}

    public function index(Request $request): JsonResponse
    {
        $me = $request->user();

        $conversations = Conversation::query()->of($me)
            ->whereNotNull('last_message_id')
            ->with(['userOne', 'userTwo', 'lastMessage'])
            ->orderByDesc('last_message_at')
            ->limit(100)
            ->get();

        $read = DB::table('conversation_reads')->where('user_id', $me->id)
            ->whereIn('conversation_id', $conversations->pluck('id'))->pluck('last_read_message_id', 'conversation_id');

        return response()->json([
            'data' => $conversations->map(fn (Conversation $c) => $this->summary($c, $me, (int) ($read[$c->id] ?? 0))),
            'unread' => $this->messenger->unreadCount($me),
            // The business's own account, so a member can always reach its team.
            'team' => ($team = \App\Networks\OfficialAccount::for(app(\App\Tenancy\CurrentNetwork::class)->get()))->id === $me->id || $me->isStaff() ? null
                : ['name' => $team->name, 'username' => $team->username, 'avatar_url' => $team->avatarUrl()],
        ]);
    }

    /** How many conversations have something new, for the menu badge. */
    public function unread(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread' => $this->messenger->unreadCount($request->user())]]);
    }

    /** Opens the conversation with an account, starting it if need be. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:30']]);
        $to = User::query()->where('username', ltrim($data['username'], '@'))->firstOrFail();

        $conversation = $this->messenger->open($request->user(), $to);

        return response()->json(['data' => $this->summary($conversation->load(['userOne', 'userTwo', 'lastMessage']), $request->user(), 0)]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $me = $request->user();
        $conversation = $this->mine($me, $id);

        $messages = $conversation->messages()
            ->when($request->integer('before'), fn ($q, $before) => $q->where('id', '<', $before))
            ->when($request->integer('after'), fn ($q, $after) => $q->where('id', '>', $after))
            ->orderByDesc('id')->limit(50)->get()->reverse()->values();

        $this->messenger->markRead($conversation, $me);

        return response()->json([
            'data' => $this->summary($conversation->load(['userOne', 'userTwo', 'lastMessage']), $me, (int) $conversation->last_message_id),
            'messages' => $messages->map(fn (Message $m) => self::message($m, $me)),
            'has_more' => $messages->isNotEmpty() && $conversation->messages()->where('id', '<', $messages->first()->id)->exists(),
        ]);
    }

    public function send(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.Message::MAX_LENGTH]]);
        $message = $this->messenger->send($this->mine($request->user(), $id), $request->user(), $data['body']);

        return response()->json(['data' => self::message($message, $request->user())], 201);
    }

    private function mine(User $me, int $id): Conversation
    {
        return Conversation::query()->of($me)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function summary(Conversation $conversation, User $me, int $readUpTo): array
    {
        $other = $conversation->user_one_id === $me->id ? $conversation->userTwo : $conversation->userOne;
        $last = $conversation->lastMessage;

        return [
            'id' => $conversation->id,
            'with' => [
                'id' => $other?->id,
                'name' => $other?->name ?? 'Deleted account',
                'username' => $other?->username,
                'is_ai' => (bool) $other?->is_ai,
                'is_official' => (bool) $other?->is_official,
                'avatar_url' => $other?->avatarUrl(),
            ],
            // With an AI account, the community's team reads and answers the messages.
            'assisted' => $conversation->isAssisted(),
            'last_message' => $last ? ['body' => mb_substr($last->body, 0, 140), 'mine' => $last->sender_id === $me->id, 'at' => $last->created_at?->toIso8601String()] : null,
            'unread' => $last !== null && $last->id > $readUpTo && $last->sender_id !== $me->id,
        ];
    }

    /**
     * What the member sees of a message. An answer that came through an AI
     * profile is marked as human-assisted; who the operator was stays internal.
     *
     * @return array<string, mixed>
     */
    public static function message(Message $message, User $me): array
    {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'mine' => $message->sender_id === $me->id,
            'human_assisted' => $message->isHumanAssisted(),
            'at' => $message->created_at?->toIso8601String(),
        ];
    }
}

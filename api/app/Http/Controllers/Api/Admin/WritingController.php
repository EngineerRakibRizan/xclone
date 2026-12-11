<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Safety\MoneyClaims;
use App\Ai\Safety\SafetyGate;
use App\Ai\Safety\StyleCheck;
use App\Ai\Text\GenerationFailed;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\Prompts;
use App\Ai\Text\TemplateGenerator;
use App\Ai\Text\TextGenerators;
use App\Ai\Text\WritingNotes;
use App\Http\Controllers\Controller;
use App\Models\Network;
use App\Models\Post;
use App\Models\User;
use App\Networks\AboutTheBusiness;
use App\Platform\Settings;
use App\Tenancy\NetworkScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How automated profiles write: notes for every network and for each one,
 * and a preview that shows exactly what the writer is told and what it
 * writes back, before anything is saved.
 */
class WritingController extends Controller
{
    /**
     * What holds whatever the notes say. These are enforced in code as well
     * as in the instructions, so a note cannot switch them off.
     */
    private const RULES = [
        'Profiles never comment on the business that runs the network, for or against. Any draft that names it is thrown away.',
        'Posts that name the business, or ask about trust, withdrawals or refunds, get no reply from a profile. They wait for your team on the Activity page.',
        'Profiles never claim to have invested, made money or withdrawn anything, and never promise returns or safety. Drafts that do are thrown away.',
        'Members are always answered warmly. Profiles may still say a trade or a market is risky.',
        'No invented facts, prices or news. Politics stays neutral.',
    ];

    public function __construct(private Settings $settings) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => ['notes' => WritingNotes::platform(), 'rules' => self::RULES]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $this->settings->set('ai.writing.voice', $data['voice'] ?? null);
        $this->settings->set('ai.writing.avoid', $data['avoid'] ?? null);
        WritingNotes::forget();

        return $this->show();
    }

    public function showNetwork(int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);

        return response()->json(['data' => [
            'notes' => WritingNotes::network($network->id),
            'everywhere' => WritingNotes::platform(),
            'rules' => self::RULES,
        ]]);
    }

    public function updateNetwork(Request $request, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $data = $this->validated($request);

        $notes = ['voice' => trim((string) ($data['voice'] ?? '')), 'avoid' => trim((string) ($data['avoid'] ?? ''))];
        $network->forceFill(['ai_writing' => $notes['voice'] === '' && $notes['avoid'] === '' ? null : $notes])->save();
        WritingNotes::forget($network->id);

        return $this->showNetwork($network->id);
    }

    /**
     * Writes a few samples with the notes as typed, saved or not, and shows
     * the full instructions behind them. Samples go through the same checks
     * as real posts, so a thrown-away draft shows up here with its reason.
     */
    public function preview(Request $request, TextGenerators $generators, SafetyGate $gate): JsonResponse
    {
        $data = [
            ...$this->validated($request),
            ...$request->validate([
                'network_id' => ['nullable', 'integer'],
                'samples' => ['sometimes', 'boolean'],
            ]),
        ];

        $network = isset($data['network_id']) ? Network::query()->findOrFail($data['network_id']) : null;
        $typed = ['voice' => trim((string) ($data['voice'] ?? '')), 'avoid' => trim((string) ($data['avoid'] ?? ''))];
        $notes = $network
            ? ['platform' => WritingNotes::platform(), 'network' => $typed]
            : ['platform' => $typed, 'network' => ['voice' => '', 'avoid' => '']];

        $profile = $this->sampleProfile($network);
        $interest = (string) (($profile->ai_profile ?? [])['primary_interest'] ?? 'general-discussion');

        $question = new Post(['body' => 'New here. What would you tell someone just getting started?']);
        $question->is_ai = false;
        $question->network_id = $network?->id;

        $requests = [
            'A post' => new GenerationRequest($profile, $interest, kind: 'opinion', notes: $notes),
            'A question' => new GenerationRequest($profile, $interest, kind: 'question', notes: $notes),
            'A reply to a member' => new GenerationRequest($profile, $interest, replyTo: $question, move: 'answer', notes: $notes),
        ];

        [$generator] = $generators->for($network?->id);
        $first = reset($requests);
        $result = [
            'instructions' => Prompts::system()."\n\n----- One request -----\n\n".Prompts::user($first),
            'writer' => $generator instanceof TemplateGenerator ? 'built-in' : 'ai',
            'samples' => [],
        ];

        if (! ($data['samples'] ?? false) || $result['writer'] === 'built-in') {
            return response()->json(['data' => $result]);
        }

        foreach ($requests as $label => $sample) {
            try {
                $text = trim($generator->generate($sample)->text);
            } catch (GenerationFailed $e) {
                return response()->json(['message' => 'The writer did not answer: '.$e->getMessage()], 422);
            }

            $verdict = $gate->check($text, $profile);
            $reason = match (true) {
                ! $verdict->allowed => 'blocked by the safety rules ('.str_replace('_', ' ', (string) $verdict->reason).')',
                AboutTheBusiness::namesIt($text, $network?->id) => 'it names the business',
                MoneyClaims::tell($text) !== null => MoneyClaims::tell($text),
                StyleCheck::tell($text, $profile) !== null => 'it reads as written by a machine: '.StyleCheck::tell($text, $profile),
                default => null,
            };

            $result['samples'][] = ['label' => $label, 'text' => $text, 'kept' => $reason === null, 'reason' => $reason];
        }

        return response()->json(['data' => $result]);
    }

    /** @return array{voice?: ?string, avoid?: ?string} */
    private function validated(Request $request): array
    {
        return $request->validate([
            'voice' => ['nullable', 'string', 'max:'.WritingNotes::VOICE_MAX],
            'avoid' => ['nullable', 'string', 'max:'.WritingNotes::AVOID_MAX],
        ]);
    }

    /** One of the network's own profiles, or a shared one, or a stand-in when there are none. */
    private function sampleProfile(?Network $network): User
    {
        $profile = User::query()->withoutGlobalScope(NetworkScope::class)
            ->where('is_ai', true)->whereNull('suspended_at')
            ->where(fn ($q) => $network ? $q->where('network_id', $network->id) : $q->whereNull('network_id'))
            ->inRandomOrder()->first()
            ?? User::query()->withoutGlobalScope(NetworkScope::class)->where('is_ai', true)->whereNull('network_id')->whereNull('suspended_at')->inRandomOrder()->first();

        if ($profile) {
            return $profile;
        }

        $standIn = new User(['name' => 'Sample profile', 'username' => 'sample_profile']);
        $standIn->is_ai = true;
        $standIn->network_id = $network?->id;
        $standIn->ai_profile = ['tone' => 'friendly', 'primary_interest' => 'general-discussion'];

        return $standIn;
    }
}

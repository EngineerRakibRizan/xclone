<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Cost\CostGovernor;
use App\Ai\Text\GenerationFailed;
use App\Ai\Text\TextGenerators;
use App\Http\Controllers\Controller;
use App\Mail\Mailer;
use App\Mail\MailFailed;
use App\Platform\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    private const HOSTED = ['anthropic', 'openai', 'gemini'];

    public function __construct(private Settings $settings) {}

    public function show(CostGovernor $governor): JsonResponse
    {
        $pricing = $this->settings->pricing();
        $providers = [];

        foreach (self::HOSTED as $provider) {
            $model = (string) $this->settings->get("ai.{$provider}.model");
            $key = $this->settings->get("ai.{$provider}.key");

            $providers[$provider] = [
                'model' => $model,
                'key_set' => (bool) $key,
                'key_hint' => Settings::mask($key),
                'price_input' => $pricing[$model]['input'] ?? null,
                'price_output' => $pricing[$model]['output'] ?? null,
            ];
        }

        $mailKey = $this->settings->get('mail.resend_key');

        return response()->json(['data' => [
            'ai' => [
                'engine_enabled' => (bool) config('ai.enabled'),
                'provider' => $this->settings->get('ai.provider'),
                'daily_budget_usd' => (float) $this->settings->get('ai.daily_budget_usd'),
                'spent_today_usd' => round($governor->spentToday(), 4),
                'providers' => $providers,
            ],
            'mail' => [
                'key_set' => (bool) $mailKey,
                'key_hint' => Settings::mask($mailKey),
                'from_address' => $this->settings->get('mail.from_address'),
                'from_name' => $this->settings->get('mail.from_name'),
            ],
        ]]);
    }

    /**
     * A key field left out keeps the saved key. Sending an empty string
     * removes it (falling back to the server's environment file, if set).
     */
    public function update(Request $request, CostGovernor $governor): JsonResponse
    {
        $rules = [
            'ai.provider' => ['sometimes', Rule::in(Settings::PROVIDERS)],
            'ai.daily_budget_usd' => ['sometimes', 'numeric', 'min:0', 'max:100000'],
            'mail.resend_key' => ['sometimes', 'nullable', 'string', 'max:300'],
            'mail.from_address' => ['sometimes', 'nullable', 'email', 'max:255'],
            'mail.from_name' => ['sometimes', 'nullable', 'string', 'max:80'],
        ];

        foreach (self::HOSTED as $provider) {
            $rules["ai.{$provider}.key"] = ['sometimes', 'nullable', 'string', 'max:300'];
            $rules["ai.{$provider}.model"] = ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:\-]+$/'];
            $rules["ai.{$provider}.price_input"] = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10000'];
            $rules["ai.{$provider}.price_output"] = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10000'];
        }

        $data = $request->validate($rules);

        foreach (['ai.provider', 'ai.daily_budget_usd', 'mail.resend_key', 'mail.from_address', 'mail.from_name'] as $key) {
            if ($request->has($key)) {
                $this->settings->set($key, (string) data_get($data, $key));
            }
        }

        foreach (self::HOSTED as $provider) {
            foreach (['key', 'model'] as $field) {
                if ($request->has("ai.{$provider}.{$field}")) {
                    $this->settings->set("ai.{$provider}.{$field}", data_get($data, "ai.{$provider}.{$field}"));
                }
            }

            $input = data_get($data, "ai.{$provider}.price_input");
            $output = data_get($data, "ai.{$provider}.price_output");

            if ($input !== null && $output !== null) {
                $this->settings->setPrice((string) $this->settings->get("ai.{$provider}.model"), (float) $input, (float) $output);
            }
        }

        return $this->show($governor);
    }

    /** Ask the provider for one sentence, using the saved key unless one is given. */
    public function testAi(Request $request, TextGenerators $generators): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(self::HOSTED)],
            'key' => ['nullable', 'string', 'max:300'],
            'model' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:\-]+$/'],
        ]);

        try {
            $result = $generators->test(
                $data['provider'],
                ($data['key'] ?? null) ?: $this->settings->get("ai.{$data['provider']}.key"),
                ($data['model'] ?? null) ?: $this->settings->get("ai.{$data['provider']}.model"),
            );
        } catch (GenerationFailed $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'text' => $result->text,
            'model' => $result->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
        ]);
    }

    public function testEmail(Request $request, Mailer $mailer): JsonResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:255']]);

        $key = $this->settings->get('mail.resend_key');
        $from = $this->settings->get('mail.from_address');

        if (! $key || ! $from) {
            return response()->json(['ok' => false, 'message' => 'Save a Resend key and a sender address first.'], 422);
        }

        try {
            $id = $mailer->test($key, $from, (string) $this->settings->get('mail.from_name'), $data['to']);
        } catch (MailFailed $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'id' => $id]);
    }
}

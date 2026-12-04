<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Cost\CostGovernor;
use App\Ai\Market\TwelveDataMarketData;
use App\Ai\News\NewsDataNews;
use App\Ai\Text\GenerationFailed;
use App\Ai\Text\TextGenerators;
use App\Http\Controllers\Controller;
use App\Mail\Mailer;
use App\Mail\MailFailed;
use App\Models\Event;
use App\Platform\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                'engine_enabled' => $this->settings->engineEnabled(),
                'actions_per_tick' => $this->settings->actionsPerTick(),
                'provider' => $this->settings->get('ai.provider'),
                'daily_budget_usd' => (float) $this->settings->get('ai.daily_budget_usd'),
                'spent_today_usd' => round($governor->spentToday(), 4),
                'providers' => $providers,
            ],
            // Where AI accounts get something real to talk about.
            'feeds' => [
                'market' => [
                    'driver' => $this->feedDriver('ai.market.driver', Settings::MARKET_DRIVERS),
                    'key_set' => $this->settings->has('ai.market.twelvedata_key'),
                    'key_hint' => Settings::mask($this->settings->get('ai.market.twelvedata_key')),
                    'symbols' => array_column(config('ai.market.symbols', []), 'name'),
                    'last_event_at' => DB::table('events')->where('kind', Event::MARKET_MOVE)->max('created_at'),
                ],
                'news' => [
                    'driver' => $this->feedDriver('ai.news.driver', Settings::NEWS_DRIVERS),
                    'key_set' => $this->settings->has('ai.news.newsdata_key'),
                    'key_hint' => Settings::mask($this->settings->get('ai.news.newsdata_key')),
                    'last_event_at' => DB::table('events')->where('kind', Event::NEWS)->max('created_at'),
                ],
                'media' => [
                    // False: the platform is text only and this section is hidden.
                    'available' => (bool) config('xclone.media_enabled'),
                    'driver' => $this->feedDriver('ai.media.driver', Settings::MEDIA_DRIVERS),
                    'key_set' => $this->settings->has('ai.media.pixabay_key'),
                    'key_hint' => Settings::mask($this->settings->get('ai.media.pixabay_key')),
                    'image_chance' => (int) $this->settings->get('ai.media.image_chance'),
                    'video_chance' => (int) $this->settings->get('ai.media.video_chance'),
                    'stored_count' => DB::table('media')->whereIn('source', ['pixabay', 'news'])->count(),
                ],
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
            'ai.enabled' => ['sometimes', 'boolean'],
            'ai.max_actions_per_tick' => ['sometimes', 'integer', 'min:1', 'max:600'],
            'ai.market.driver' => ['sometimes', Rule::in(Settings::MARKET_DRIVERS)],
            'ai.market.twelvedata_key' => ['sometimes', 'nullable', 'string', 'max:300'],
            'ai.news.driver' => ['sometimes', Rule::in(Settings::NEWS_DRIVERS)],
            'ai.news.newsdata_key' => ['sometimes', 'nullable', 'string', 'max:300'],
            'ai.media.driver' => ['sometimes', Rule::in(Settings::MEDIA_DRIVERS)],
            'ai.media.pixabay_key' => ['sometimes', 'nullable', 'string', 'max:300'],
            'ai.media.image_chance' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'ai.media.video_chance' => ['sometimes', 'integer', 'min:0', 'max:100'],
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

        foreach (['ai.provider', 'ai.daily_budget_usd', 'ai.max_actions_per_tick', 'mail.resend_key', 'mail.from_address', 'mail.from_name',
            'ai.market.driver', 'ai.market.twelvedata_key', 'ai.news.driver', 'ai.news.newsdata_key',
            'ai.media.driver', 'ai.media.pixabay_key', 'ai.media.image_chance', 'ai.media.video_chance'] as $key) {
            if ($request->has($key)) {
                $this->settings->set($key, (string) data_get($data, $key));
            }
        }

        // Stored as 1 or 0, so "off" is a saved choice and not "back to the server's default".
        if ($request->has('ai.enabled')) {
            $this->settings->set('ai.enabled', data_get($data, 'ai.enabled') ? '1' : '0');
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

    /** The saved choice, or "none" when the server is set to something the dashboard does not offer. */
    private function feedDriver(string $key, array $offered): string
    {
        $driver = (string) $this->settings->get($key);

        return in_array($driver, $offered, true) ? $driver : 'none';
    }

    /** Asks the market or news provider for one item with the saved key, to prove the key works. */
    public function testFeed(Request $request): JsonResponse
    {
        $feed = $request->validate(['feed' => ['required', Rule::in(['market', 'news', 'media'])]])['feed'];

        if ($feed === 'media') {
            $key = $this->settings->get('ai.media.pixabay_key');
            $got = $key ? (new \App\Ai\Media\PixabayMedia($key))->images('gold bars', 3) : [];

            return $got !== []
                ? response()->json(['data' => ['ok' => true, 'message' => 'Pixabay answered with '.count($got).' pictures. The key works.']])
                : response()->json(['message' => $key ? 'Pixabay returned no pictures. Check the key.' : 'Save a Pixabay key first.'], 422);
        }

        if ($feed === 'market') {
            $key = $this->settings->get('ai.market.twelvedata_key');
            $got = $key ? (new TwelveDataMarketData($key))->prices(['XAU/USD']) : [];

            return $got !== []
                ? response()->json(['data' => ['ok' => true, 'message' => 'Twelve Data answered with a gold price. The key works.']])
                : response()->json(['message' => $key ? 'Twelve Data returned nothing for gold. Check the key and that your plan includes XAU/USD.' : 'Save a Twelve Data key first.'], 422);
        }

        $key = $this->settings->get('ai.news.newsdata_key');
        $got = $key ? (new NewsDataNews($key, (string) config('ai.news.newsdata.language')))->latest('business') : [];

        return $got !== []
            ? response()->json(['data' => ['ok' => true, 'message' => 'NewsData answered with '.count($got).' business headlines. The key works.']])
            : response()->json(['message' => $key ? 'NewsData returned no headlines. Check the key.' : 'Save a NewsData key first.'], 422);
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

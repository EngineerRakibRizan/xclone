<?php

namespace App\Providers;

use App\Ai\Market\MarketDataProvider;
use App\Ai\Market\NullMarketData;
use App\Ai\Market\SimulatedMarketData;
use App\Ai\Market\TwelveDataMarketData;
use App\Ai\News\NewsDataNews;
use App\Ai\News\NewsProvider;
use App\Ai\News\NullNews;
use App\Ai\Text\TextGenerator;
use App\Ai\Text\TextGenerators;
use App\Platform\Settings;
use App\Tenancy\CurrentNetwork;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request (and per queued job): which network is being served.
        $this->app->scoped(CurrentNetwork::class);

        // AI engine drivers, chosen in config/ai.php.
        // Not a singleton: the platform owner can change provider, key or
        // model from the dashboard at any time, and the next text written
        // must use the new choice.
        $this->app->scoped(Settings::class);
        $this->app->bind(TextGenerator::class, fn ($app) => $app->make(TextGenerators::class)->buildPlatform());

        $this->app->singleton(MarketDataProvider::class, fn () => match (config('ai.market.driver')) {
            'twelvedata' => new TwelveDataMarketData(config('ai.market.twelvedata.key')),
            'simulated' => new SimulatedMarketData,
            'none' => new NullMarketData,
            default => throw new InvalidArgumentException('Unknown AI_MARKET_DRIVER ['.config('ai.market.driver').'].'),
        });

        $this->app->singleton(NewsProvider::class, fn () => match (config('ai.news.driver')) {
            'newsdata' => new NewsDataNews(config('ai.news.newsdata.key'), config('ai.news.newsdata.language')),
            'none' => new NullNews,
            default => throw new InvalidArgumentException('Unknown AI_NEWS_DRIVER ['.config('ai.news.driver').'].'),
        });
    }

    public function boot(): void
    {
        // The web app calls the API server-side on behalf of each visitor and
        // passes their address in X-Forwarded-For. It is only believed when the
        // caller is listed in TRUSTED_PROXIES.
        if ($proxies = config('xclone.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by(
            $request->user()?->id ?: $request->ip()
        ));

        RateLimiter::for('posting', fn (Request $request) => Limit::perMinute(30)->by(
            $request->user()?->id ?: $request->ip()
        ));
    }
}

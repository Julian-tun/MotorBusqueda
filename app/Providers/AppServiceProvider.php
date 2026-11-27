<?php

namespace App\Providers;

use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Repositories\Failover\FailoverArticleTextRepository;
use App\Repositories\Failover\FailoverSummaryRepository;
use App\Repositories\Failover\StorageHealth;
use App\Repositories\File\FileArticleTextRepository;
use App\Repositories\File\FileSummaryRepository;
use App\Repositories\InMemory\InMemoryArticleTextRepository;
use App\Repositories\InMemory\InMemorySummaryRepository;
use App\Repositories\Mongo\MongoArticleTextRepository;
use App\Repositories\Mongo\MongoSummaryRepository;
use App\Services\Ai\AiChat;
use App\Services\Ai\OpenAiChat;
use App\Support\UrlGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->registerRepositories();

        $this->app->bind(AiChat::class, OpenAiChat::class);
        $this->app->singleton(UrlGuard::class, fn () => new UrlGuard);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Límites por IP (hallazgo S4): protegen el crédito de OpenAI y la cuota de búsqueda.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(
            max(1, (int) config('codice.security.rate_limit_ai', 10)),
        )->by('ai|'.$request->ip()));

        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(
            max(1, (int) config('codice.security.rate_limit_search', 30)),
        )->by('search|'.$request->ip()));
    }

    private function registerRepositories(): void
    {
        // memory: tests/desarrollo · file: solo disco · mongodb: Atlas con respaldo automático en disco.
        $storage = config('codice.storage');

        $this->app->singleton(SummaryRepository::class, fn ($app) => match ($storage) {
            'memory' => new InMemorySummaryRepository,
            'file' => new FileSummaryRepository,
            default => new FailoverSummaryRepository(
                $app->make(MongoSummaryRepository::class), new FileSummaryRepository, $app->make(StorageHealth::class),
            ),
        });

        $this->app->singleton(ArticleTextRepository::class, fn ($app) => match ($storage) {
            'memory' => new InMemoryArticleTextRepository,
            'file' => new FileArticleTextRepository,
            default => new FailoverArticleTextRepository(
                $app->make(MongoArticleTextRepository::class), new FileArticleTextRepository, $app->make(StorageHealth::class),
            ),
        });
    }
}

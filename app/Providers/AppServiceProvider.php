<?php

namespace App\Providers;

use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Repositories\InMemory\InMemoryArticleTextRepository;
use App\Repositories\InMemory\InMemorySummaryRepository;
use App\Repositories\Mongo\MongoArticleTextRepository;
use App\Repositories\Mongo\MongoSummaryRepository;
use App\Services\Ai\AiChat;
use App\Services\Ai\OpenAiChat;
use App\Support\UrlGuard;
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
        //
    }

    private function registerRepositories(): void
    {
        $inMemory = config('codice.storage') === 'memory';

        $this->app->singleton(
            SummaryRepository::class,
            $inMemory ? InMemorySummaryRepository::class : MongoSummaryRepository::class,
        );

        $this->app->singleton(
            ArticleTextRepository::class,
            $inMemory ? InMemoryArticleTextRepository::class : MongoArticleTextRepository::class,
        );
    }
}

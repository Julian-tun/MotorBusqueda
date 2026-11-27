<?php

namespace Tests;

use App\Exceptions\AiException;
use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Ai\AiChat;
use App\Support\UrlGuard;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAiChat;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Ningún test puede llamar por accidente a una API real.
        Http::preventStrayRequests();

        // Las vistas no necesitan los assets compilados de Vite en los tests.
        $this->withoutVite();
    }

    protected function fakeAi(string|AiException ...$replies): FakeAiChat
    {
        $fake = new FakeAiChat(...$replies);
        $this->app->instance(AiChat::class, $fake);

        return $fake;
    }

    /**
     * Todos los hosts resuelven a una IP pública de documentación (sin DNS real).
     */
    protected function fakeDns(string $ip = '93.184.216.34'): void
    {
        $this->app->instance(UrlGuard::class, new UrlGuard(fn () => [$ip]));
    }

    protected function summaries(): SummaryRepository
    {
        return $this->app->make(SummaryRepository::class);
    }

    protected function texts(): ArticleTextRepository
    {
        return $this->app->make(ArticleTextRepository::class);
    }
}

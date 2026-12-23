<?php

namespace App\Providers;

use App\Llm\ProviderRegistry;
use App\Llm\Providers\GroqProvider;
use App\Llm\Providers\StubProvider;
use App\RateLimiting\ProviderLimiter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** Здесь решаем, кто отвечает под каким именем. Остальной код знает только интерфейс LlmProvider. */
final class LlmServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ProviderRegistry::class, fn (Application $app) => new ProviderRegistry(
            providers: [
                'groq' => new GroqProvider(...config('llm.providers.groq.api')),
                'stub' => new StubProvider(...config('llm.providers.stub.answers')),
            ],
            limiter: $app->make(ProviderLimiter::class),
        ));
    }
}

<?php

namespace App\Llm;

use App\Llm\Providers\LimitedProvider;
use App\RateLimiting\ProviderLimiter;
use InvalidArgumentException;

/** Все нейросети, которых можно спросить. Список собирает LlmServiceProvider. */
final readonly class ProviderRegistry
{
    /** @param array<string, LlmProvider> $providers */
    public function __construct(private array $providers, private ProviderLimiter $limiter) {}

    public function get(string $name): LlmProvider
    {
        $provider = $this->providers[$name]
            ?? throw new InvalidArgumentException(__('llm.not_registered', ['name' => $name]));

        return new LimitedProvider($name, $provider, $this->limiter);
    }

    /** @return list<string> */
    public function enabled(): array
    {
        return array_values(array_filter(array_keys($this->providers), $this->isEnabled(...)));
    }

    public function isEnabled(string $name): bool
    {
        return (bool) config("llm.providers.{$name}.enabled");
    }
}

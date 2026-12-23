<?php

namespace App\Llm\Providers;

use App\Llm\Exceptions\NotSent;
use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\LlmProvider;
use App\Llm\LlmResponse;
use App\RateLimiting\ProviderLimiter;

/**
 * Добавляет лимит к любому провайдеру. ProviderRegistry отдаёт провайдеров только в этой обёртке,
 * поэтому отправить запрос в обход лимита нельзя.
 */
final readonly class LimitedProvider implements LlmProvider
{
    public function __construct(
        private string $name,
        private LlmProvider $provider,
        private ProviderLimiter $limiter,
    ) {}

    public function isReady(): bool
    {
        return $this->provider->isReady();
    }

    public function ask(string $prompt, bool $withSources = false): LlmResponse
    {
        // Без ключа отправлять нечего, поэтому и место в лимите не занимаем.
        if (! $this->isReady()) {
            throw new RequestRejected(__('llm.no_key'));
        }

        $wait = $this->limiter->reserve($this->name);

        if ($wait > 0) {
            throw new RateLimited($wait);
        }

        try {
            $response = $this->provider->ask($prompt, $withSources);
        } catch (RateLimited $e) {
            throw $this->stop($e->retryAfter, $e->reason);
        } catch (NotSent $e) {
            $this->limiter->cancel($this->name);

            throw $this->stop(null, $e->getMessage());
        }

        $this->limiter->answered($this->name);

        return $response;
    }

    /** Отказ и обрыв связи касаются всех запросов к провайдеру, а не только этого, поэтому останавливаем его целиком. */
    private function stop(?int $seconds, ?string $reason): RateLimited
    {
        $seconds = $this->limiter->pause($this->name, $seconds);

        logger()->warning(__('llm.paused', ['name' => $this->name, 'seconds' => $seconds]), ['reason' => $reason]);

        return new RateLimited($seconds, $reason);
    }
}

<?php

namespace App\Actions;

use App\Jobs\SendRequestJob;
use App\Llm\ProviderRegistry;
use App\Measurements\RequestQueue;
use App\RateLimiting\ProviderLimiter;
use Illuminate\Support\Facades\Queue;

/** Один шаг диспетчера: каждому провайдеру выдаёт столько задач, сколько позволяет его лимит. */
final readonly class DispatchRequests
{
    public function __construct(
        private ProviderRegistry $providers,
        private ProviderLimiter $limiter,
        private RequestQueue $queue,
    ) {}

    /** @return int сколько задач поставлено */
    public function handle(): int
    {
        return array_sum(array_map($this->dispatchTo(...), $this->providers->enabled()));
    }

    private function dispatchTo(string $provider): int
    {
        $this->returnLost($provider);

        $room = min($this->limiter->available($provider), config('measurement.queue_size'));
        $ids = $this->queue->take($provider, $room - $this->inQueue($provider));

        foreach ($ids as $id) {
            SendRequestJob::dispatch($id)->onQueue($provider);
        }

        return count($ids);
    }

    /**
     * Сколько задач ждёт воркера. Считаем и сами задачи в Redis: если воркер не запущен, старые остаются там, хотя их
     * запросы уже вернулись в базу. Иначе очередь росла бы бесконечно.
     */
    private function inQueue(string $provider): int
    {
        return max($this->queue->queued($provider), Queue::connection(SendRequestJob::CONNECTION)->pendingSize($provider));
    }

    private function returnLost(string $provider): void
    {
        $this->queue->returnAbandoned($provider);

        if (($untaken = $this->queue->returnUntaken($provider)) > 0) {
            logger()->warning(__('measurement.untaken', ['provider' => $provider]), ['requests' => $untaken]);
        }
    }
}

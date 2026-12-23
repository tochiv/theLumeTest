<?php

namespace App\Actions;

use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\ProviderRegistry;
use App\Measurements\RequestQueue;

/** Задаёт нейросети один вопрос и сохраняет ответ. */
final readonly class SendRequest
{
    public function __construct(private ProviderRegistry $providers, private RequestQueue $queue) {}

    public function handle(int $requestId): void
    {
        $request = $this->queue->start($requestId);

        if ($request === null) {
            return;
        }

        // Нейросеть могли выключить, пока задача стояла в очереди. Запрос подождёт: вдруг её включат снова.
        if (! $this->providers->isEnabled($request->provider)) {
            $this->queue->postpone($request, seconds: 0);

            return;
        }

        try {
            $answer = $this->providers->get($request->provider)->ask($request->prompt->text, withSources: true);
        } catch (RateLimited $e) {
            $this->queue->postpone($request, (int) $e->retryAfter);

            return;
        } catch (TemporaryFailure $e) {
            $this->queue->retryOrFail($request, $e->getMessage());

            return;
        } catch (RequestRejected $e) {
            $this->queue->reject($request, $e->getMessage());

            return;
        }

        $this->queue->finish($request, $answer);
    }
}

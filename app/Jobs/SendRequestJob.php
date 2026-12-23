<?php

namespace App\Jobs;

use App\Actions\SendRequest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Один запрос к одной нейросети. Повтор — это новая задача, которую поставит диспетчер. */
final class SendRequestJob implements ShouldQueue
{
    use Queueable;

    public const CONNECTION = 'redis';

    public int $tries = 1;

    public int $timeout;

    public function __construct(public readonly int $requestId)
    {
        $this->timeout = config('measurement.job_timeout');
        $this->onConnection(self::CONNECTION);
    }

    public function handle(SendRequest $send): void
    {
        $send->handle($this->requestId);
    }
}

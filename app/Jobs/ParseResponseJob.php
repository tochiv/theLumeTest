<?php

namespace App\Jobs;

use App\Actions\ParseResponse;
use App\Models\ProviderResponse;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Отдельно от запроса: ошибка в разборе не приведёт к новому вопросу нейросети. */
final class ParseResponseJob implements ShouldQueue
{
    use Queueable;

    public const CONNECTION = 'redis';

    public const QUEUE = 'parsing';

    public int $tries = 3;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly ProviderResponse $response)
    {
        $this->onConnection(self::CONNECTION)->onQueue(self::QUEUE);
    }

    public function handle(ParseResponse $parse): void
    {
        $parse->handle($this->response);
    }
}

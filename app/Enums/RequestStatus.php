<?php

namespace App\Enums;

enum RequestStatus: string
{
    /** Ждёт своей очереди в базе. */
    case Pending = 'pending';

    /** Диспетчер поставил задачу, воркер её ещё не взял. */
    case Queued = 'queued';

    /** Воркер спрашивает нейросеть. */
    case Processing = 'processing';

    /** Ответ сохранён. */
    case Done = 'done';

    /** Повторы закончились или повторять бессмысленно. */
    case Failed = 'failed';
}

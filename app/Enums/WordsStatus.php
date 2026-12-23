<?php

namespace App\Enums;

/** Состояние слов, по которым разбор отличает бренд от обычных слов. */
enum WordsStatus: string
{
    /** Ещё не составлены, ответы ждут разбора. */
    case Pending = 'pending';

    /** Составлены нейросетью. */
    case Ready = 'ready';

    /** Составить не удалось, разбор смотрит только на написание названия. */
    case Unavailable = 'unavailable';
}

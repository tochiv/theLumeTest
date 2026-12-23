<?php

namespace App\Reports;

/** Видимость: в какой доле ответов назван бренд или конкурент. */
final readonly class Visibility
{
    /** Знаков после запятой: 4 упоминания на 10 000 ответов не должны превратиться в ноль. */
    private const DIGITS = 2;

    public int $responses;

    public int $mentions;

    /** Пока ответов нет, доля неизвестна. Ноль значил бы, что бренд не называют. */
    public ?float $percent;

    public function __construct(int $responses, int $mentions)
    {
        $this->responses = $responses;
        $this->mentions = $mentions;
        $this->percent = $responses === 0 ? null : round(100 * $mentions / $responses, self::DIGITS);
    }
}

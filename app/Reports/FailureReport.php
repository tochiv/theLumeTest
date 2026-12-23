<?php

namespace App\Reports;

/** Одна причина ошибок и сколько запросов из-за неё не удалось. */
final readonly class FailureReport
{
    public function __construct(
        public string $provider,
        public string $error,
        public int $requests,
    ) {}
}

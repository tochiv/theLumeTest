<?php

namespace App\Reports;

/** Сайт, на который опирались нейросети, и в скольких ответах он встретился. */
final readonly class SourceReport
{
    public function __construct(
        public string $domain,
        public int $responses,
    ) {}
}

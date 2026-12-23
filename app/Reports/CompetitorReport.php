<?php

namespace App\Reports;

final readonly class CompetitorReport
{
    public function __construct(
        public string $name,
        public Visibility $visibility,
    ) {}
}

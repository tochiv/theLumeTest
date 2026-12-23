<?php

namespace App\Reports;

use Illuminate\Support\Collection;

/** Отчёт по замеру. Ответ API — это ровно этот объект: имена свойств и есть ключи JSON. */
final readonly class MeasurementReport
{
    /**
     * @param  Collection<int, ProviderReport>  $providers
     * @param  Collection<int, CompetitorReport>  $competitors
     * @param  Collection<int, SourceReport>  $sources
     * @param  Collection<int, FailureReport>  $failures
     */
    public function __construct(
        public int $id,
        public string $key,
        public string $brand,
        public Progress $progress,
        public Collection $providers,
        public Collection $competitors,
        public Collection $sources,
        public Collection $failures,
    ) {}
}

<?php

namespace App\Actions;

use App\Llm\ProviderRegistry;
use App\Models\Competitor;
use App\Models\Measurement;
use App\Models\ProviderRequest;
use App\Models\ResponseSource;
use App\Reports\CompetitorReport;
use App\Reports\FailureReport;
use App\Reports\MeasurementReport;
use App\Reports\Progress;
use App\Reports\ProviderReport;
use App\Reports\SourceReport;
use App\Reports\Visibility;
use Illuminate\Support\Collection;

/** Собирает отчёт по замеру. Его можно смотреть, пока замер ещё идёт. */
final readonly class BuildReport
{
    public function __construct(private ProviderRegistry $registry) {}

    public function handle(Measurement $measurement): MeasurementReport
    {
        return new MeasurementReport(
            id: $measurement->id,
            key: $measurement->key,
            brand: $measurement->project->brand,
            progress: $this->progress($measurement),
            providers: $this->providers($measurement),
            competitors: $this->competitors($measurement),
            sources: $this->sources($measurement),
            failures: $this->failures($measurement),
        );
    }

    private function progress(Measurement $measurement): Progress
    {
        $enabled = $this->registry->enabled();

        return new Progress(
            requests: $measurement->requests()->count(),
            waiting: $measurement->requests()->unfinished()->whereIn('provider', $enabled)->count(),
            paused: $measurement->requests()->unfinished()->whereNotIn('provider', $enabled)->count(),
            failed: $measurement->requests()->failed()->count(),
            unparsed: $measurement->responses()->unparsed()->count(),
        );
    }

    /** @return Collection<int, ProviderReport> */
    private function providers(Measurement $measurement): Collection
    {
        return $measurement->requests()
            ->distinct()
            ->orderBy('provider')
            ->pluck('provider')
            ->map(fn (string $provider) => $this->provider($measurement, $provider));
    }

    private function provider(Measurement $measurement, string $provider): ProviderReport
    {
        $requests = fn () => $measurement->requests()->where('provider', $provider);
        $responses = fn () => $measurement->responses()->where('provider', $provider)->parsed();
        $unfinished = $requests()->unfinished()->count();
        $isEnabled = $this->registry->isEnabled($provider);

        return new ProviderReport(
            provider: $provider,
            requests: $requests()->count(),
            waiting: $isEnabled ? $unfinished : 0,
            paused: $isEnabled ? 0 : $unfinished,
            failed: $requests()->failed()->count(),
            visibility: new Visibility(
                responses: $responses()->count(),
                mentions: $responses()->mentionsBrand()->count(),
            ),
            unbranded: new Visibility(
                responses: $responses()->unbranded()->count(),
                mentions: $responses()->unbranded()->mentionsBrand()->count(),
            ),
        );
    }

    /** @return Collection<int, CompetitorReport> кого называют чаще, те первые */
    private function competitors(Measurement $measurement): Collection
    {
        $responses = $measurement->responses()->parsed()->count();

        return Competitor::query()
            ->join('response_competitors', 'competitor_id', '=', 'competitors.id')
            ->whereIn('response_id', $measurement->responses()->parsed()->select('id'))
            ->select('name')
            ->selectRaw('count(*) as responses_count')
            ->groupBy('name')
            ->orderByDesc('responses_count')
            ->orderBy('name')
            ->limit(config('measurement.report_top'))
            ->get()
            ->map(fn (Competitor $competitor) => new CompetitorReport(
                name: $competitor->name,
                visibility: new Visibility(responses: $responses, mentions: $competitor->responses_count),
            ));
    }

    /** @return Collection<int, SourceReport> */
    private function sources(Measurement $measurement): Collection
    {
        return ResponseSource::query()
            ->whereIn('response_id', $measurement->responses()->parsed()->select('id'))
            ->select('domain')
            ->selectRaw('count(*) as responses_count')
            ->groupBy('domain')
            ->orderByDesc('responses_count')
            ->orderBy('domain')
            ->limit(config('measurement.report_top'))
            ->get()
            ->map(fn (ResponseSource $source) => new SourceReport(
                domain: $source->domain,
                responses: $source->responses_count,
            ));
    }

    /** @return Collection<int, FailureReport> */
    private function failures(Measurement $measurement): Collection
    {
        return $measurement->requests()
            ->failed()
            ->select('provider', 'last_error')
            ->selectRaw('count(*) as requests_count')
            ->groupBy('provider', 'last_error')
            ->orderByDesc('requests_count')
            ->orderBy('provider')
            ->limit(config('measurement.report_top'))
            ->get()
            ->map(fn (ProviderRequest $request) => new FailureReport(
                provider: $request->provider,
                error: $request->last_error,
                requests: $request->requests_count,
            ));
    }
}

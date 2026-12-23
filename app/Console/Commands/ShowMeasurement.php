<?php

namespace App\Console\Commands;

use App\Actions\BuildReport;
use App\Console\Concerns\FindsByNumber;
use App\Models\Measurement;
use App\Reports\ProviderReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('measurement:show {measurement : номер замера}')]
#[Description('Показать, как идёт замер. Ничего не запускает и не меняет')]
class ShowMeasurement extends Command
{
    use FindsByNumber;

    public function handle(BuildReport $report): int
    {
        if (! $measurement = $this->findByNumber(Measurement::class, 'measurement', 'measurement.not_found')) {
            return self::FAILURE;
        }

        $this->info(__('measurement.title', ['id' => $measurement->id, 'key' => $measurement->key]));
        $this->table(__('measurement.columns'), $report->handle($measurement)->providers->map(fn (ProviderReport $provider) => [
            $provider->provider,
            $provider->requests,
            $provider->waiting,
            $provider->paused,
            $provider->failed,
            $provider->visibility->percent ?? '—',
        ]));

        return self::SUCCESS;
    }
}

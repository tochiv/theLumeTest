<?php

namespace App\Actions;

use App\Exceptions\CannotStartMeasurement;
use App\Llm\ProviderRegistry;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\ProviderRequest;
use Illuminate\Support\Facades\DB;

/**
 * Запускает замер: на каждую пару «промпт + нейросеть» появляется запрос. Раздаст их диспетчер.
 *
 * Повторный запуск с тем же ключом безопасен: добавляется только то, чего ещё нет.
 */
final readonly class StartMeasurement
{
    public function __construct(
        private ProviderRegistry $providers,
        private ParseWaitingResponses $parseWaiting,
    ) {}

    /** @throws CannotStartMeasurement */
    public function handle(Project $project, ?string $key = null): Measurement
    {
        $providers = $this->readyProviders();
        $this->ensureHasPrompts($project);

        $measurement = DB::transaction(function () use ($project, $key, $providers) {
            $measurement = $project->measurements()->firstOrCreate(['key' => blank($key) ? now()->toDateString() : $key]);

            foreach ($providers as $provider) {
                $this->addRequests($measurement, $provider);
            }

            return $measurement;
        });

        // Составит слова для поиска бренда, если их ещё нет, и подберёт ответы, до разбора которых раньше не дошло.
        $this->parseWaiting->handle($project);

        return $measurement;
    }

    /**
     * База сама копирует промпты в запросы одной командой, не загружая их в PHP: их может быть 10 000 и больше.
     * Поэтому здесь выражение на SQL. Существующие запросы она пропустит.
     */
    private function addRequests(Measurement $measurement, string $provider): void
    {
        $prompts = $measurement->project->prompts()
            ->selectRaw(
                '?::bigint as measurement_id, id as prompt_id, ? as provider, ?::timestamp as available_at',
                [$measurement->id, $provider, now()],
            )
            ->toBase();

        ProviderRequest::query()->toBase()->insertOrIgnoreUsing(
            ['measurement_id', 'prompt_id', 'provider', 'available_at'],
            $prompts,
        );
    }

    /** @return list<string> */
    private function readyProviders(): array
    {
        $names = $this->providers->enabled();

        if ($names === []) {
            throw CannotStartMeasurement::providersDisabled();
        }

        foreach ($names as $name) {
            if (! $this->providers->get($name)->isReady()) {
                throw CannotStartMeasurement::providerNotReady($name);
            }
        }

        return $names;
    }

    private function ensureHasPrompts(Project $project): void
    {
        $import = $project->imports()->latest('id')->first();

        if ($import?->isRunning()) {
            throw CannotStartMeasurement::importRunning();
        }

        if ($import?->isPartial()) {
            throw CannotStartMeasurement::importPartial();
        }

        if ($project->prompts()->doesntExist()) {
            throw CannotStartMeasurement::noPrompts();
        }
    }
}

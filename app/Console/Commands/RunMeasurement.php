<?php

namespace App\Console\Commands;

use App\Actions\StartMeasurement;
use App\Console\Concerns\FindsByNumber;
use App\Exceptions\CannotStartMeasurement;
use App\Models\Project;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('measurement:run {project : номер проекта} {--key= : имя замера, по умолчанию сегодняшняя дата по UTC}')]
#[Description('Запустить замер. С тем же именем второй раз — добавить в него только то, чего ещё нет')]
class RunMeasurement extends Command
{
    use FindsByNumber;

    public function handle(StartMeasurement $start): int
    {
        if (! $project = $this->findByNumber(Project::class, 'project', 'project.not_found')) {
            return self::FAILURE;
        }

        try {
            $measurement = $start->handle($project, $this->option('key'));
        } catch (CannotStartMeasurement $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->call(ShowMeasurement::class, ['measurement' => $measurement->id]);
        $this->comment(__('measurement.how_to_look', ['id' => $measurement->id]));

        return self::SUCCESS;
    }
}

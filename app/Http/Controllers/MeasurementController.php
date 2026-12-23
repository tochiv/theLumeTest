<?php

namespace App\Http\Controllers;

use App\Actions\StartMeasurement;
use App\Http\Requests\StartMeasurementRequest;
use App\Http\Resources\MeasurementResource;
use App\Models\Project;

final class MeasurementController
{
    /** Новый замер вернёт 201, повторный запуск того же — 200. */
    public function store(StartMeasurementRequest $request, Project $project, StartMeasurement $start): MeasurementResource
    {
        $measurement = $start->handle($project, $request->validated('key'));

        return new MeasurementResource($measurement->loadCount('requests'));
    }
}

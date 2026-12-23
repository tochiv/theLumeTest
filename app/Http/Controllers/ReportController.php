<?php

namespace App\Http\Controllers;

use App\Actions\BuildReport;
use App\Http\Resources\ReportResource;
use App\Models\Measurement;

final class ReportController
{
    public function show(Measurement $measurement, BuildReport $report): ReportResource
    {
        return new ReportResource($report->handle($measurement));
    }
}

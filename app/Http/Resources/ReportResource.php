<?php

namespace App\Http\Resources;

use App\Reports\MeasurementReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property MeasurementReport $resource */
final class ReportResource extends JsonResource
{
    /** Отчёт уже собран: имена его свойств и есть ключи JSON, перечислять их ещё раз незачем. */
    public function toArray(Request $request): array
    {
        return get_object_vars($this->resource);
    }
}

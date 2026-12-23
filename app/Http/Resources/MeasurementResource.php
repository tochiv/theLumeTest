<?php

namespace App\Http\Resources;

use App\Models\Measurement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Measurement */
final class MeasurementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'key' => $this->key,
            'requests' => $this->requests_count,
            'report' => route('measurements.report', $this->id),
        ];
    }
}

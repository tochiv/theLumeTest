<?php

namespace App\Http\Resources;

use App\Models\Competitor;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Project */
final class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'brand' => $this->brand,
            'domain' => $this->domain,
            'description' => $this->description,
            'competitors' => $this->competitors->sortBy('id')->values()->map(fn (Competitor $competitor) => [
                'id' => $competitor->id,
                'name' => $competitor->name,
                'domain' => $competitor->domain,
            ]),
        ];
    }
}

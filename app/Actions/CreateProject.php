<?php

namespace App\Actions;

use App\Models\Project;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class CreateProject
{
    /** @param array{brand: string, domain: string, description?: ?string, competitors?: ?list<array{name: string, domain?: ?string}>} $data */
    public function handle(array $data): Project
    {
        return DB::transaction(function () use ($data) {
            $project = Project::create(Arr::only($data, ['brand', 'domain', 'description']));
            $project->competitors()->createMany($data['competitors'] ?? []);

            return $project;
        });
    }
}

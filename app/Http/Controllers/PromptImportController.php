<?php

namespace App\Http\Controllers;

use App\Actions\StartImport;
use App\Http\Requests\ImportPromptsRequest;
use App\Http\Resources\PromptImportResource;
use App\Models\Project;
use App\Models\PromptImport;

final class PromptImportController
{
    public function store(ImportPromptsRequest $request, Project $project, StartImport $start): PromptImportResource
    {
        return new PromptImportResource($start->handle($project, $request->file('file')));
    }

    public function show(PromptImport $import): PromptImportResource
    {
        return new PromptImportResource($import);
    }
}

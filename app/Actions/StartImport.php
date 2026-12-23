<?php

namespace App\Actions;

use App\Jobs\ImportPromptsJob;
use App\Models\Project;
use App\Models\PromptImport;
use Illuminate\Http\UploadedFile;

/** Принимает файл с промптами: сохраняет его и ставит задачу на обработку. Сам файл здесь не читаем. */
final class StartImport
{
    public function handle(Project $project, UploadedFile $file): PromptImport
    {
        $import = $project->imports()->create(['path' => $file->store('imports')]);

        ImportPromptsJob::dispatch($import);

        return $import;
    }
}

<?php

namespace Database\Seeders;

use App\Actions\CreateProject;
use App\Imports\PromptFile;
use App\Models\Project;
use App\Models\Prompt;
use Illuminate\Database\Seeder;

/** Демо-проект из папки examples, чтобы попробовать замер сразу после запуска. Повторный вызов ничего не дублирует. */
class DatabaseSeeder extends Seeder
{
    public function run(CreateProject $create): void
    {
        $example = json_decode(file_get_contents(base_path('examples/project.json')), true, flags: JSON_THROW_ON_ERROR);
        $project = Project::firstWhere('domain', $example['domain']) ?? $create->handle($example);

        $file = new PromptFile(base_path('examples/prompts.txt'), config('import.max_prompt_length'));

        foreach ($file->prompts() as $text) {
            Prompt::insertOrIgnore(['project_id' => $project->id, ...Prompt::prepare($text, $project->profile())]);
        }

        $this->command?->info("Демо-проект №{$project->id}. Запустить замер: php artisan measurement:run {$project->id}");
    }
}

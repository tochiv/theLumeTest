<?php

namespace App\Console\Commands;

use App\Actions\RefreshBrandWords;
use App\Console\Concerns\FindsByNumber;
use App\Models\Project;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('project:words {project : номер проекта}')]
#[Description('Заново составить слова для поиска бренда и разобрать с ними сохранённые ответы')]
class RebuildBrandWords extends Command
{
    use FindsByNumber;

    public function handle(RefreshBrandWords $refresh): int
    {
        if (! $project = $this->findByNumber(Project::class, 'project', 'project.not_found')) {
            return self::FAILURE;
        }

        $refresh->handle($project);
        $this->info(__('words.refreshing'));

        return self::SUCCESS;
    }
}

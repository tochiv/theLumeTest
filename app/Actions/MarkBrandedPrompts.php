<?php

namespace App\Actions;

use App\Models\Project;
use App\Models\Prompt;
use Illuminate\Database\Eloquent\Collection;

/**
 * Отмечает промпты, в которых назван сам бренд: ответы на них отчёт считает отдельно.
 *
 * Впервые отметку ставит импорт, но тогда слов для поиска бренда ещё нет, и часть упоминаний не видна.
 */
final class MarkBrandedPrompts
{
    private const CHUNK = 1000;

    public function handle(Project $project): void
    {
        $brand = $project->profile();

        $project->prompts()->select(['id', 'text', 'names_brand'])->chunkById(self::CHUNK, function (Collection $prompts) use ($brand) {
            // Пишем в базу только то, что изменилось.
            $changed = $prompts->filter(fn (Prompt $prompt) => $prompt->names_brand !== Prompt::namesBrand($prompt->text, $brand));

            foreach ($changed->groupBy('names_brand') as $group) {
                $group->toQuery()->update(['names_brand' => ! $group->first()->names_brand]);
            }
        });
    }
}

<?php

namespace App\Actions;

use App\Enums\WordsStatus;
use App\Jobs\BuildBrandWordsJob;
use App\Models\Project;
use App\Models\ProviderResponse;
use Illuminate\Support\Facades\DB;

/** Составляет слова для поиска бренда заново. После этого сохранённые ответы разберутся ещё раз. */
final class RefreshBrandWords
{
    public function handle(Project $project): void
    {
        DB::transaction(function () use ($project) {
            // Сначала проект: пока мы держим его строку, ParseResponse не сохранит результат по старым словам.
            $project->update(['words_status' => WordsStatus::Pending]);
            ProviderResponse::whereIn('measurement_id', $project->measurements()->select('id'))->update(['parsed_at' => null]);

            BuildBrandWordsJob::dispatch($project);
        });
    }
}

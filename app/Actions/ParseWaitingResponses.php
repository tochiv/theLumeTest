<?php

namespace App\Actions;

use App\Enums\WordsStatus;
use App\Jobs\BuildBrandWordsJob;
use App\Jobs\ParseResponseJob;
use App\Models\Project;
use App\Models\ProviderResponse;

/**
 * Отправляет на разбор все ответы проекта, которые его ждут.
 *
 * Пока слова для поиска бренда не составлены, разбирать рано. Тогда сначала слова, а за ними и ответы уйдут на разбор.
 */
final class ParseWaitingResponses
{
    private const CHUNK = 1000;

    public function handle(Project $project): void
    {
        if ($project->words_status === WordsStatus::Pending) {
            BuildBrandWordsJob::dispatch($project);

            return;
        }

        ProviderResponse::query()
            ->whereIn('measurement_id', $project->measurements()->select('id'))
            ->unparsed()
            ->select('id')
            ->chunkById(self::CHUNK, function ($responses) {
                foreach ($responses as $response) {
                    ParseResponseJob::dispatch($response);
                }
            });
    }
}

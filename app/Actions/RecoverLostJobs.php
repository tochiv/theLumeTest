<?php

namespace App\Actions;

use App\Jobs\BuildBrandWordsJob;
use App\Jobs\ImportPromptsJob;
use App\Jobs\ParseResponseJob;
use App\Models\Project;
use App\Models\PromptImport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

/**
 * Ставит заново фоновые задачи, которые пропали вместе с Redis: импорт промптов, слова для бренда, разбор ответов.
 *
 * Файлы и ответы лежат в хранилище и Postgres, поэтому сама работа не потеряна. Запросы к нейросетям возвращает
 * DispatchRequests: у них есть срок захвата.
 */
final readonly class RecoverLostJobs
{
    private const CHECKED = 'measurement:lost_jobs_checked';

    public function __construct(private ParseWaitingResponses $parseWaiting) {}

    public function handle(): void
    {
        // Пока в очередях что-то есть, до остального ещё дойдёт, и копии задач не нужны.
        if (! $this->queuesAreEmpty()) {
            return;
        }

        $seconds = config('measurement.lease.lost');

        // Раз в столько секунд и только один диспетчер, даже если их несколько.
        if (! Cache::add(self::CHECKED, true, $seconds)) {
            return;
        }

        $this->recoverImports(now()->subSeconds($seconds));
        $this->recoverResponses(now()->subSeconds($seconds));
    }

    /** Импорт и слова для бренда идут через одну очередь, разбор ответов через другую. */
    private function queuesAreEmpty(): bool
    {
        return Queue::connection(BuildBrandWordsJob::CONNECTION)->size(BuildBrandWordsJob::QUEUE) === 0
            && Queue::connection(ParseResponseJob::CONNECTION)->size(ParseResponseJob::QUEUE) === 0;
    }

    private function recoverImports(Carbon $waitingSince): void
    {
        PromptImport::running()->where('updated_at', '<=', $waitingSince)->each(function (PromptImport $import) {
            logger()->warning(__('import.lost'), ['import' => $import->id]);
            ImportPromptsJob::dispatch($import);
        });
    }

    private function recoverResponses(Carbon $waitingSince): void
    {
        $waiting = fn (Builder $responses) => $responses->unparsed()->where('created_at', '<=', $waitingSince);

        Project::whereHas('measurements.responses', $waiting)->each(function (Project $project) {
            logger()->warning(__('measurement.lost_responses'), ['project' => $project->id]);
            $this->parseWaiting->handle($project);
        });
    }
}

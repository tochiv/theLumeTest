<?php

namespace App\Actions;

use App\Enums\WordsStatus;
use App\Models\Competitor;
use App\Models\Project;
use App\Models\ProviderResponse;
use App\Parsing\BrandDetector;
use App\Parsing\SourceExtractor;
use App\Parsing\Text;
use Illuminate\Support\Facades\DB;

/** Находит в сохранённом ответе бренд, конкурентов и источники. Повторный разбор заменяет прошлый результат. */
final readonly class ParseResponse
{
    public function __construct(private BrandDetector $detector, private SourceExtractor $sources) {}

    public function handle(ProviderResponse $response): void
    {
        $project = $response->measurement->project;

        // Слова ещё составляются. Как только закончат, эти ответы разберут.
        if ($project->words_status === WordsStatus::Pending) {
            return;
        }

        $text = new Text($response->text);
        $brandMentioned = $this->detector->isMentioned($text, $project->profile());
        $competitors = $project->competitors
            ->filter(fn (Competitor $competitor) => $this->detector->isMentioned($text, $competitor->profile()));
        $domains = $this->sources->domains($text, $response->sources);

        DB::transaction(function () use ($response, $project, $brandMentioned, $competitors, $domains) {
            // Пока мы разбирали, слова могли начать составлять заново. Тогда этот ответ разберут ещё раз, с новыми.
            if (Project::whereKey($project->id)->sharedLock()->value('words_status') === WordsStatus::Pending) {
                return;
            }

            $response->competitors()->sync($competitors);

            $response->domains()->delete();
            $response->domains()->createMany(array_map(fn (string $domain) => ['domain' => $domain], $domains));

            $response->update(['brand_mentioned' => $brandMentioned, 'parsed_at' => now()]);
        });
    }
}

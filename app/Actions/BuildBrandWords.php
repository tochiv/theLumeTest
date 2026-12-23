<?php

namespace App\Actions;

use App\Enums\WordsStatus;
use App\Llm\Exceptions\LlmException;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\ProviderRegistry;
use App\Models\Project;
use App\Words\WordsAnswer;
use App\Words\WordsPrompt;
use Illuminate\Support\Facades\DB;

/** Один раз на проект просит нейросеть составить слова для поиска бренда и конкурентов. */
final readonly class BuildBrandWords
{
    public function __construct(private ProviderRegistry $providers, private MarkBrandedPrompts $markPrompts) {}

    /** @throws LlmException */
    public function handle(Project $project): void
    {
        $provider = config('llm.words.provider');

        if (! $this->providers->isEnabled($provider)) {
            throw new RequestRejected(__('llm.disabled', ['name' => $provider]));
        }

        $answer = WordsAnswer::parse($this->providers->get($provider)->ask(WordsPrompt::for($project))->text);

        if (! $answer->has($project->brand)) {
            throw new TemporaryFailure(__('words.no_brand'));
        }

        DB::transaction(function () use ($project, $answer) {
            $project->update([
                'words' => $answer->for($project->brand)->toArray(),
                'words_status' => WordsStatus::Ready,
            ]);

            foreach ($project->competitors as $competitor) {
                $competitor->update(['words' => $answer->for($competitor->name)->toArray()]);
            }

            // Вместе со словами, чтобы отчёт никогда не видел новые слова и старые отметки.
            $this->markPrompts->handle($project);
        });
    }
}

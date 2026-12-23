<?php

namespace Tests\Feature\Measurements;

use App\Actions\RecoverLostJobs;
use App\Enums\ImportStatus;
use App\Enums\WordsStatus;
use App\Jobs\BuildBrandWordsJob;
use App\Jobs\ImportPromptsJob;
use App\Jobs\ParseResponseJob;
use App\Models\Project;
use App\Models\ProviderResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Redis упал и потерял задачи. Ответы и файлы остались, поэтому диспетчер ставит задачи заново. */
class RecoverLostJobsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private ProviderResponse $response;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow('2026-12-22 12:00:00');
        config(['measurement.lease.lost' => 60]);

        $this->project = $this->createProject(['Где купить куртку?']);
        $measurement = $this->project->measurements()->create(['key' => 'test']);
        $request = $measurement->requests()->create(['prompt_id' => $this->project->prompts()->sole()->id, 'provider' => 'stub']);
        $this->response = $request->response()->create([
            'measurement_id' => $measurement->id,
            'provider' => 'stub',
            'model' => 'stub',
            'text' => 'Советую Северный Ветер',
        ]);
    }

    public function test_answer_that_waits_too_long_is_sent_to_parsing_again(): void
    {
        $this->travel(60)->seconds();
        $this->recover();

        Queue::assertPushed(ParseResponseJob::class, 1);
        Queue::assertPushed(ParseResponseJob::class, fn (ParseResponseJob $job) => $job->response->is($this->response));
    }

    public function test_fresh_answer_is_left_alone(): void
    {
        $this->travel(59)->seconds();
        $this->recover();

        Queue::assertNothingPushed();
    }

    public function test_parsed_answer_is_left_alone(): void
    {
        $this->response->update(['parsed_at' => now()]);

        $this->travel(60)->seconds();
        $this->recover();

        Queue::assertNothingPushed();
    }

    /** Иначе при медленном разборе очередь росла бы от копий одних и тех же задач. */
    public function test_nothing_is_added_while_the_queue_still_has_jobs(): void
    {
        ParseResponseJob::dispatch($this->response);

        $this->travel(60)->seconds();
        $this->recover();

        Queue::assertPushed(ParseResponseJob::class, 1);
    }

    public function test_tries_again_only_after_the_same_time(): void
    {
        $this->travel(60)->seconds();
        $this->recover();

        Queue::fake(); // Задача потерялась снова.
        $this->recover();
        Queue::assertNothingPushed();

        $this->travel(60)->seconds();
        $this->recover();
        Queue::assertPushed(ParseResponseJob::class, 1);
    }

    /** Без слов разбирать рано. Когда они будут готовы, ответы уйдут на разбор сами. */
    public function test_lost_words_are_built_again_first(): void
    {
        $this->project->update(['words_status' => WordsStatus::Pending]);

        $this->travel(60)->seconds();
        $this->recover();

        Queue::assertPushed(BuildBrandWordsJob::class, 1);
        Queue::assertNotPushed(ParseResponseJob::class);
    }

    public function test_lost_import_is_started_again(): void
    {
        $this->response->update(['parsed_at' => now()]);
        $import = $this->project->imports()->create(['path' => 'imports/lost.txt']);

        $this->travel(59)->seconds();
        $this->recover();
        Queue::assertNothingPushed();

        $this->travel(61)->seconds();
        $this->recover();
        Queue::assertPushed(ImportPromptsJob::class, 1);
        Queue::assertPushed(ImportPromptsJob::class, fn (ImportPromptsJob $job) => $job->import->is($import));
    }

    public function test_finished_import_is_left_alone(): void
    {
        $this->response->update(['parsed_at' => now()]);
        $this->project->imports()->create(['path' => 'imports/1.txt', 'status' => ImportStatus::Done]);
        $this->project->imports()->create(['path' => 'imports/2.txt', 'status' => ImportStatus::Failed]);

        $this->travel(61)->seconds();
        $this->recover();

        Queue::assertNothingPushed();
    }

    public function test_dispatcher_does_it_by_itself(): void
    {
        $this->travel(60)->seconds();
        $this->artisan('measurement:dispatch --once')->assertSuccessful();

        Queue::assertPushed(ParseResponseJob::class, 1);
    }

    private function recover(): void
    {
        app(RecoverLostJobs::class)->handle();
    }
}

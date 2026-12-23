<?php

namespace Tests\Feature\Measurements;

use App\Actions\StartMeasurement;
use App\Enums\ImportStatus;
use App\Enums\RequestStatus;
use App\Enums\WordsStatus;
use App\Exceptions\CannotStartMeasurement;
use App\Jobs\BuildBrandWordsJob;
use App\Jobs\ParseResponseJob;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\Prompt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeProvider;
use Tests\TestCase;

class StartMeasurementTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->useProviders(['groq' => new FakeProvider, 'stub' => new FakeProvider]);
        $this->project = $this->createProject();
    }

    public function test_every_prompt_goes_to_every_provider(): void
    {
        $requests = $this->start()->requests;

        $this->assertCount(4, $requests);
        $this->assertCount(2, $requests->where('provider', 'groq'));
        $this->assertCount(2, $requests->where('provider', 'stub'));
        $this->assertTrue($requests->every(fn ($request) => $request->status === RequestStatus::Pending));
    }

    public function test_starting_the_same_measurement_again_changes_nothing(): void
    {
        $first = $this->start();
        $first->requests()->first()->update(['status' => RequestStatus::Done]);

        $second = $this->start();

        $this->assertTrue($second->is($first));
        $this->assertSame(4, $second->requests()->count());
        $this->assertSame(1, $second->requests()->where('status', RequestStatus::Done)->count());
    }

    public function test_starting_again_adds_only_what_is_missing(): void
    {
        $this->start();
        $this->project->prompts()->create(Prompt::prepare('Новый вопрос', $this->project->profile()));

        $this->assertSame(6, $this->start()->requests()->count());
    }

    public function test_another_key_is_another_measurement(): void
    {
        $this->start('утро');
        $this->start('вечер');

        $this->assertSame(2, Measurement::count());
    }

    public function test_key_is_today_by_default(): void
    {
        $this->travelTo('2026-12-22 15:00:00');

        $this->assertSame('2026-12-22', $this->start(null)->key);
        $this->assertSame('2026-12-22', $this->start('')->key, 'Пустое имя — то же самое, что никакого');
    }

    public function test_does_not_touch_other_projects(): void
    {
        $other = Project::create(['brand' => 'Ромашка', 'domain' => 'romashka.ru']);
        $other->prompts()->create(Prompt::prepare('Чужой вопрос', $other->profile()));

        $this->assertSame(4, $this->start()->requests()->count());
    }

    public function test_words_are_built_once(): void
    {
        $this->project->update(['words_status' => WordsStatus::Pending]);
        $this->start();
        Queue::assertPushed(BuildBrandWordsJob::class, 1);

        $this->project->update(['words_status' => WordsStatus::Ready]);
        $this->start();
        Queue::assertPushed(BuildBrandWordsJob::class, 1);
    }

    public function test_starting_again_sends_unparsed_answers_to_parsing(): void
    {
        $request = $this->start()->requests()->first();
        $answer = ['measurement_id' => $request->measurement_id, 'provider' => 'stub', 'model' => 'stub', 'text' => 'Ответ'];
        $lost = $request->response()->create($answer);
        $request->measurement->requests()->latest('id')->first()->response()->create([...$answer, 'parsed_at' => now()]);

        $this->start();

        Queue::assertPushed(ParseResponseJob::class, 1);
        Queue::assertPushed(ParseResponseJob::class, fn ($job) => $job->response->is($lost));
    }

    public function test_refuses_without_prompts(): void
    {
        $this->project->prompts()->delete();

        $this->assertRefuses('нет промптов');
    }

    public function test_refuses_while_prompts_are_being_imported(): void
    {
        $this->project->imports()->create(['path' => 'x.txt', 'status' => ImportStatus::Processing]);

        $this->assertRefuses('загружаются');
    }

    /** Иначе замер прошёл бы по части промптов, и никто бы этого не заметил. */
    public function test_refuses_when_only_a_part_of_the_file_was_imported(): void
    {
        $this->project->imports()->create(['path' => 'x.txt', 'status' => ImportStatus::Failed, 'rows_added' => 2]);

        $this->assertRefuses('только часть');
    }

    public function test_failed_import_that_added_nothing_does_not_matter(): void
    {
        $this->project->imports()->create(['path' => 'x.txt', 'status' => ImportStatus::Failed]);

        $this->assertSame(4, $this->start()->requests()->count());
    }

    public function test_refuses_when_provider_has_no_key(): void
    {
        $this->useProviders(['groq' => new FakeProvider(ready: false), 'stub' => new FakeProvider]);

        $this->assertRefuses('[groq]');
    }

    public function test_refuses_when_all_providers_are_disabled(): void
    {
        config(['llm.providers.groq.enabled' => false, 'llm.providers.stub.enabled' => false]);

        $this->assertRefuses('выключены');
    }

    public function test_command_shows_progress(): void
    {
        $this->artisan("measurement:run {$this->project->id} --key=test")
            ->expectsOutputToContain('«test»')
            ->expectsTable(
                ['Нейросеть', 'Запросов', 'Ждут', 'На паузе', 'Не удались', 'Видимость, %'],
                [['groq', 2, 2, 0, 0, '—'], ['stub', 2, 2, 0, 0, '—']],
            )
            ->expectsOutputToContain('measurement:show')
            ->assertSuccessful();

        $this->assertSame(4, Measurement::sole()->requests()->count());
    }

    /** Раньше ход замера смотрели повторным запуском, а после полуночи он начинал новый замер. */
    public function test_looking_at_a_measurement_does_not_change_anything(): void
    {
        $id = $this->start()->id;
        $this->project->prompts()->create(Prompt::prepare('Загрузили после запуска', $this->project->profile()));
        $this->travel(1)->day();

        $this->artisan("measurement:show {$id}")->expectsOutputToContain('«test»')->assertSuccessful();

        $this->assertSame(4, Measurement::sole()->requests()->count());
    }

    public function test_command_explains_why_it_cannot_start(): void
    {
        $this->project->prompts()->delete();

        $this->artisan("measurement:run {$this->project->id}")
            ->expectsOutputToContain('нет промптов')
            ->assertFailed();
    }

    public function test_commands_say_that_there_is_no_such_project(): void
    {
        $this->artisan('measurement:run 999')->expectsOutputToContain('Проекта №999 нет')->assertFailed();
        $this->artisan('project:words 999')->expectsOutputToContain('Проекта №999 нет')->assertFailed();
        $this->artisan('measurement:show 999')->expectsOutputToContain('Замера №999 нет')->assertFailed();
    }

    private function start(?string $key = 'test'): Measurement
    {
        return app(StartMeasurement::class)->handle($this->project->fresh(), $key);
    }

    private function assertRefuses(string $reason): void
    {
        try {
            $this->start();
            $this->fail('Замер не должен был запуститься');
        } catch (CannotStartMeasurement $e) {
            $this->assertStringContainsString($reason, $e->getMessage());
            $this->assertSame(0, Measurement::count());
        }
    }
}

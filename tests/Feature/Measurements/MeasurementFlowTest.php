<?php

namespace Tests\Feature\Measurements;

use App\Actions\DispatchRequests;
use App\Actions\StartMeasurement;
use App\Enums\RequestStatus;
use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\LlmResponse;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\ProviderResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\FakeProvider;
use Tests\TestCase;

/** Весь путь замера: запуск, диспетчер, нейросеть, разбор. Задачи выполняются сразу, без воркеров. */
class MeasurementFlowTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-22 12:00:00');
        config(['measurement.retry_pauses' => [10, 30, 90]]);
        $this->project = $this->createProject(['Вопрос 1', 'Вопрос 2']);
    }

    public function test_whole_measurement(): void
    {
        $this->useProviders([
            'groq' => $groq = new FakeProvider([new LlmResponse('Советую Северный Ветер', 'модель')]),
            'stub' => $stub = new FakeProvider,
        ]);

        $measurement = $this->measure();

        $this->assertSame(4, $measurement->requests()->where('status', RequestStatus::Done)->count());
        $this->assertSame(4, $measurement->responses()->whereNotNull('parsed_at')->count());
        $this->assertSame(1, $measurement->responses()->where('brand_mentioned', true)->count());
        $this->assertSame(['Вопрос 1', 'Вопрос 2'], $groq->questions);
        $this->assertSame(['Вопрос 1', 'Вопрос 2'], $stub->questions);
    }

    public function test_starting_again_does_not_repeat_questions_or_answers(): void
    {
        $this->useProviders(['stub' => $stub = new FakeProvider]);

        $this->measure();
        $this->measure();

        $this->assertCount(2, $stub->questions);
        $this->assertSame(2, ProviderResponse::count());
    }

    public function test_recovers_after_429_and_500(): void
    {
        $this->useProviders(['stub' => $stub = new FakeProvider([
            new RateLimited(5),
            new TemporaryFailure('HTTP 500'),
        ])]);

        $measurement = $this->measure();
        $this->assertSame(0, $measurement->requests()->where('status', RequestStatus::Done)->count());

        foreach (range(1, 15) as $second) {
            $this->travel(1)->seconds();
            app(DispatchRequests::class)->handle();
        }

        $this->assertSame(2, $measurement->requests()->where('status', RequestStatus::Done)->count());
        $this->assertCount(4, $stub->questions);
    }

    public function test_provider_that_never_answers_does_not_block_the_other(): void
    {
        $this->useProviders([
            'groq' => $groq = new FakeProvider(array_fill(0, 20, new TemporaryFailure('HTTP 500'))),
            'stub' => new FakeProvider,
        ]);

        $measurement = $this->measure();

        foreach ([10, 30, 90, 90] as $pause) {
            $this->travel($pause)->seconds();
            app(DispatchRequests::class)->handle();
        }

        $this->assertSame(['groq'], $measurement->requests()->where('status', RequestStatus::Failed)->distinct()->pluck('provider')->all());
        $this->assertSame(2, $measurement->responses()->count());
        $this->assertCount(8, $groq->questions, 'Каждый из двух вопросов: первая попытка и три повтора');
    }

    private function measure(): Measurement
    {
        $measurement = app(StartMeasurement::class)->handle($this->project->fresh(), 'test');
        app(DispatchRequests::class)->handle();

        return $measurement;
    }
}

<?php

namespace Tests\Feature\Measurements;

use App\Enums\RequestStatus;
use App\Llm\LlmResponse;
use App\Measurements\RequestQueue;
use App\Models\Measurement;
use App\Models\ProviderRequest;
use App\Models\ProviderResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RequestQueueTest extends TestCase
{
    use RefreshDatabase;

    private RequestQueue $queue;

    private Measurement $measurement;

    /** @var list<ProviderRequest> */
    private array $requests;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow('2026-12-22 12:00:00');
        config([
            'measurement.retry_pauses' => [10, 30, 90],
            'measurement.lease' => ['queued' => 120, 'processing' => 60],
        ]);

        $project = $this->createProject(['Вопрос 1', 'Вопрос 2', 'Вопрос 3']);
        $this->measurement = $project->measurements()->create(['key' => 'test']);
        $this->requests = $project->prompts->map(fn ($prompt) => $this->measurement->requests()->create([
            'prompt_id' => $prompt->id,
            'provider' => 'stub',
            'available_at' => now(),
        ]))->all();
        $this->queue = app(RequestQueue::class);
    }

    // Выдача

    public function test_gives_out_requests_in_order_and_no_more_than_asked(): void
    {
        $this->assertSame([$this->requests[0]->id, $this->requests[1]->id], $this->queue->take('stub', 2));

        $this->assertStatus(RequestStatus::Queued, 0);
        $this->assertStatus(RequestStatus::Pending, 2);
    }

    public function test_never_gives_out_the_same_request_twice(): void
    {
        $this->assertCount(3, $this->queue->take('stub', 10));
        $this->assertSame([], $this->queue->take('stub', 10));
    }

    public function test_gives_nothing_when_there_is_no_room(): void
    {
        $this->assertSame([], $this->queue->take('stub', 0));
        $this->assertSame([], $this->queue->take('stub', -5));
    }

    public function test_gives_out_only_requests_of_that_provider(): void
    {
        $this->assertSame([], $this->queue->take('groq', 10));
    }

    public function test_counts_requests_waiting_for_a_worker(): void
    {
        $this->queue->take('stub', 2);
        $this->assertSame(2, $this->queue->queued('stub'));

        $this->queue->start($this->requests[0]->id);
        $this->assertSame(1, $this->queue->queued('stub'));
        $this->assertSame(0, $this->queue->queued('groq'));
    }

    public function test_two_jobs_for_one_request_start_it_only_once(): void
    {
        $this->queue->take('stub', 1);

        $this->assertSame('Вопрос 1', $this->queue->start($this->requests[0]->id)->prompt->text);
        $this->assertNull($this->queue->start($this->requests[0]->id));
    }

    // Ответ получен

    public function test_finish_saves_the_answer(): void
    {
        $this->queue->finish($this->started(), new LlmResponse('Ответ', 'модель', ['https://vc.ru/1']));

        $response = ProviderResponse::sole();
        $this->assertStatus(RequestStatus::Done, 0);
        $this->assertSame(['Ответ', 'модель', 'stub', ['https://vc.ru/1']], [$response->text, $response->model, $response->provider, $response->sources]);
        $this->assertTrue($response->measurement->is($this->measurement));
    }

    public function test_finishing_twice_keeps_the_first_answer(): void
    {
        $request = $this->started();

        $this->queue->finish($request, new LlmResponse('Первый', 'модель'));
        $this->queue->finish($request, new LlmResponse('Второй', 'модель'));

        $this->assertSame('Первый', ProviderResponse::sole()->text);
    }

    // Лимит: ждём, ошибкой не считаем

    public function test_postponed_request_waits_and_is_not_an_error(): void
    {
        $this->queue->postpone($this->started(), 40);

        $this->assertStatus(RequestStatus::Pending, 0);
        $this->assertSame(0, $this->requests[0]->error_count);
        $this->assertGivenOutAfter(40);
    }

    // Сбой: повторяем с растущей паузой, но не бесконечно

    public function test_failed_request_is_retried_with_growing_pauses_and_then_given_up(): void
    {
        foreach ([10, 30, 90] as $attempt => $pause) {
            $this->queue->retryOrFail($this->started(), 'HTTP 500');

            $this->assertStatus(RequestStatus::Pending, 0);
            $this->assertSame($attempt + 1, $this->requests[0]->error_count);
            $this->assertGivenOutAfter($pause);
        }

        $this->queue->retryOrFail($this->queue->start($this->requests[0]->id), 'HTTP 500');

        $this->assertStatus(RequestStatus::Failed, 0);
        $this->assertSame(4, $this->requests[0]->error_count);
        $this->assertSame('HTTP 500', $this->requests[0]->last_error);
        $this->assertNotNull($this->requests[0]->finished_at);
    }

    public function test_rejected_request_fails_at_once(): void
    {
        $this->queue->reject($this->started(), 'Неверная модель');

        $this->assertStatus(RequestStatus::Failed, 0);
        $this->assertSame('Неверная модель', $this->requests[0]->last_error);
    }

    public function test_late_error_does_not_reopen_a_finished_request(): void
    {
        $request = $this->started();
        $this->queue->finish($request, new LlmResponse('Ответ', 'модель'));

        $this->queue->retryOrFail($request, 'HTTP 500');
        $this->queue->postpone($request, 5);

        $this->assertStatus(RequestStatus::Done, 0);
    }

    // Падения

    public function test_request_nobody_took_is_given_out_again(): void
    {
        $this->queue->take('stub', 1);

        $this->travel(119)->seconds();
        $this->assertSame(0, $this->queue->returnUntaken('stub'));

        $this->travel(1)->seconds();
        $this->assertSame(1, $this->queue->returnUntaken('stub'));
        $this->assertContains($this->requests[0]->id, $this->queue->take('stub', 3));
        $this->assertSame(0, $this->requests[0]->refresh()->error_count);
    }

    public function test_request_of_a_crashed_worker_is_retried_as_an_error(): void
    {
        $this->started();

        $this->travel(59)->seconds();
        $this->queue->returnAbandoned('stub');
        $this->assertStatus(RequestStatus::Processing, 0);

        $this->travel(1)->seconds();
        $this->queue->returnAbandoned('stub');
        $this->assertStatus(RequestStatus::Pending, 0);
        $this->assertSame(1, $this->requests[0]->error_count);
        $this->assertGivenOutAfter(10);
    }

    public function test_request_that_always_kills_the_worker_is_given_up(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->queue->take('stub', 1);
            $this->queue->start($this->requests[0]->id);
            $this->travel(60)->seconds();
            $this->queue->returnAbandoned('stub');
            $this->requests[1]->update(['available_at' => now()->addDay()]);
            $this->requests[2]->update(['available_at' => now()->addDay()]);
            $this->travel(90)->seconds();
        }

        $this->assertStatus(RequestStatus::Failed, 0);
    }

    private function started(): ProviderRequest
    {
        $this->queue->take('stub', 1);

        return $this->queue->start($this->requests[0]->id);
    }

    private function assertStatus(RequestStatus $expected, int $index): void
    {
        $this->assertSame($expected, $this->requests[$index]->refresh()->status);
    }

    private function assertGivenOutAfter(int $seconds): void
    {
        $id = $this->requests[0]->id;
        $this->measurement->requests()->whereKeyNot($id)->update(['available_at' => now()->addDay()]);

        $this->travel($seconds - 1)->seconds();
        $this->assertSame([], $this->queue->take('stub', 10));

        $this->travel(1)->seconds();
        $this->assertSame([$id], $this->queue->take('stub', 10));
    }
}

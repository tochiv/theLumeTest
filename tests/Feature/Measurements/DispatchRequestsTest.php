<?php

namespace Tests\Feature\Measurements;

use App\Actions\DispatchRequests;
use App\Enums\RequestStatus;
use App\Jobs\SendRequestJob;
use App\Models\Measurement;
use App\RateLimiting\ProviderLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeProvider;
use Tests\TestCase;

class DispatchRequestsTest extends TestCase
{
    use RefreshDatabase;

    private Measurement $measurement;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow('2026-12-22 12:00:00');
        config(['measurement.queue_size' => 50, 'measurement.lease.queued' => 120]);
        $this->useProviders(['groq' => new FakeProvider, 'stub' => new FakeProvider]);

        $project = $this->createProject(array_map(fn (int $i) => "Вопрос {$i}", range(1, 6)));
        $this->measurement = $project->measurements()->create(['key' => 'test']);

        foreach (['groq', 'stub'] as $provider) {
            foreach ($project->prompts as $prompt) {
                $this->measurement->requests()->create(['prompt_id' => $prompt->id, 'provider' => $provider, 'available_at' => now()]);
            }
        }
    }

    public function test_every_request_becomes_a_separate_job_in_the_queue_of_its_provider(): void
    {
        $this->assertSame(12, $this->dispatchRequests());

        Queue::assertCount(12);
        $this->assertCount(6, Queue::pushed(SendRequestJob::class, fn ($job, $queue) => $queue === 'groq'));
        $this->assertCount(6, Queue::pushed(SendRequestJob::class, fn ($job, $queue) => $queue === 'stub'));
    }

    public function test_gives_out_no_more_than_the_limit_allows(): void
    {
        $this->limitPerMinute('groq', 2);

        $this->dispatchRequests();
        $this->assertQueued('groq', 2);
        $this->assertQueued('stub', 6);

        // Эти двое ещё не взяты воркером, поэтому места по-прежнему нет.
        $this->dispatchRequests();
        $this->assertQueued('groq', 2);
    }

    public function test_keeps_the_queue_short(): void
    {
        config(['measurement.queue_size' => 4]);

        $this->dispatchRequests();
        $this->dispatchRequests();

        $this->assertQueued('stub', 4);
    }

    public function test_pause_of_one_provider_does_not_stop_the_other(): void
    {
        app(ProviderLimiter::class)->pause('groq', 30);

        $this->dispatchRequests();

        $this->assertQueued('groq', 0);
        $this->assertQueued('stub', 6);
    }

    public function test_disabled_provider_gets_nothing(): void
    {
        config(['llm.providers.groq.enabled' => false]);

        $this->dispatchRequests();

        $this->assertQueued('groq', 0);
    }

    public function test_warns_when_nobody_takes_the_jobs(): void
    {
        $this->dispatchRequests();
        Log::spy();

        $this->travel(120)->seconds();
        $this->dispatchRequests();

        // Их снова поставили в очередь, но о проблеме сказали.
        $this->assertQueued('stub', 6);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, '[stub]'))->once();
    }

    /** Воркера нет: каждые две минуты в Redis добавлялась бы ещё одна порция тех же задач. */
    public function test_queue_does_not_grow_when_nobody_takes_the_jobs(): void
    {
        config(['measurement.queue_size' => 6]);

        foreach (range(1, 5) as $step) {
            $this->dispatchRequests();
            $this->travel(120)->seconds();
        }

        $this->assertCount(6, Queue::pushed(SendRequestJob::class, fn ($job, $queue) => $queue === 'stub'));
    }

    public function test_command_makes_one_step(): void
    {
        $this->artisan('measurement:dispatch --once')->assertSuccessful();

        Queue::assertCount(12);
    }

    private function dispatchRequests(): int
    {
        return app(DispatchRequests::class)->handle();
    }

    private function limitPerMinute(string $provider, int $limit): void
    {
        config(["llm.providers.{$provider}.limits.per_minute" => $limit]);
    }

    private function assertQueued(string $provider, int $expected): void
    {
        $this->assertSame($expected, $this->measurement->requests()
            ->where(['provider' => $provider, 'status' => RequestStatus::Queued])
            ->count());
    }
}

<?php

namespace Tests\Feature\Measurements;

use App\Actions\SendRequest;
use App\Enums\RequestStatus;
use App\Jobs\ParseResponseJob;
use App\Jobs\SendRequestJob;
use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\Exceptions\TemporaryFailure;
use App\Measurements\RequestQueue;
use App\Models\ProviderRequest;
use App\Models\ProviderResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeProvider;
use Tests\TestCase;

class SendRequestTest extends TestCase
{
    use RefreshDatabase;

    private ProviderRequest $request;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow('2026-12-22 12:00:00');

        $project = $this->createProject(['Где купить куртку?']);
        $this->request = $project->measurements()->create(['key' => 'test'])->requests()->create([
            'prompt_id' => $project->prompts()->sole()->id,
            'provider' => 'stub',
            'available_at' => now(),
        ]);
    }

    public function test_saves_the_answer_and_sends_it_to_parsing(): void
    {
        $provider = $this->send();

        $this->assertSame(RequestStatus::Done, $this->request->status);
        $this->assertSame(['Где купить куртку?'], $provider->questions);
        $this->assertTrue($provider->searched, 'Для источников нужен поиск в интернете');

        $response = ProviderResponse::sole();
        Queue::assertPushedOn('parsing', ParseResponseJob::class, fn ($job) => $job->response->is($response));
    }

    public function test_disabled_provider_is_not_asked(): void
    {
        $this->useProvider('stub', $provider = new FakeProvider);
        app(RequestQueue::class)->take('stub', 1);
        config(['llm.providers.stub.enabled' => false]);

        app(SendRequest::class)->handle($this->request->id);

        $this->assertSame([], $provider->questions);
        $this->assertSame(RequestStatus::Pending, $this->request->refresh()->status);
        $this->assertSame(0, $this->request->error_count);
    }

    public function test_429_postpones_the_request_and_is_not_an_error(): void
    {
        $this->send(new RateLimited(40));

        $this->assertSame(RequestStatus::Pending, $this->request->status);
        $this->assertSame(0, $this->request->error_count);
        $this->assertEquals(now()->addSeconds(40), $this->request->available_at);
    }

    public function test_500_is_retried_later(): void
    {
        $this->send(new TemporaryFailure('HTTP 500'));

        $this->assertSame(RequestStatus::Pending, $this->request->status);
        $this->assertSame(1, $this->request->error_count);
        $this->assertSame('HTTP 500', $this->request->last_error);
        $this->assertTrue($this->request->available_at->isFuture());
    }

    public function test_our_own_mistake_is_not_retried(): void
    {
        $this->send(new RequestRejected('Неверная модель'));

        $this->assertSame(RequestStatus::Failed, $this->request->status);
        $this->assertSame('Неверная модель', $this->request->last_error);
    }

    public function test_second_job_for_the_same_request_does_not_ask_again(): void
    {
        $this->send();
        $provider = $this->send();

        $this->assertSame([], $provider->questions);
        $this->assertSame(1, ProviderResponse::count());
    }

    /** Иначе один запрос могут выполнять два воркера одновременно. */
    public function test_each_time_limit_is_longer_than_the_previous_one(): void
    {
        $limits = [
            'ответ нейросети' => config('llm.providers.groq.api.timeout'),
            'задача' => (new SendRequestJob(1))->timeout,
            'захват строки' => config('measurement.lease.processing'),
            'повторная выдача из Redis' => config('queue.connections.redis.retry_after'),
        ];

        $sorted = $limits;
        asort($sorted);

        $this->assertSame($sorted, $limits);
        $this->assertCount(4, array_unique($limits));
    }

    private function send(mixed ...$results): FakeProvider
    {
        $provider = new FakeProvider($results);
        $this->useProvider('stub', $provider);

        app(RequestQueue::class)->take('stub', 1);
        app(SendRequest::class)->handle($this->request->id);
        $this->request->refresh();

        return $provider;
    }
}

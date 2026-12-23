<?php

namespace Tests\Feature\Llm;

use App\Llm\Exceptions\LlmException;
use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\LlmProvider;
use App\Llm\ProviderRegistry;
use App\Llm\Providers\ChatApiProvider;
use App\RateLimiting\ProviderLimiter;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTransferException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChatApiProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->useKey('test-key');
    }

    public function test_sends_question_and_returns_answer(): void
    {
        Http::fake(['*' => $this->answer(' Советую Северный Ветер ')]);

        $response = $this->provider()->ask('Где купить куртку?');

        $this->assertSame('Советую Северный Ветер', $response->text);
        $this->assertSame('test-model-v2', $response->model);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://llm.test/chat'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['model'] === 'test-model'
            && $request['max_completion_tokens'] === 100
            && $request['messages'] === [['role' => 'user', 'content' => 'Где купить куртку?']]);
    }

    public function test_cannot_search_so_has_no_sources(): void
    {
        Http::fake(['*' => $this->answer('Ответ')]);

        $this->assertSame([], $this->provider()->ask('Вопрос', withSources: true)->sources);
    }

    public function test_429_tells_how_long_to_wait(): void
    {
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '7.2'])]);

        $this->assertSame(8, $this->failure(RateLimited::class)->retryAfter);
    }

    public function test_after_429_nobody_bothers_the_provider(): void
    {
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '7'])]);

        $this->failure(RateLimited::class);
        $this->failure(RateLimited::class);

        Http::assertSentCount(1);
    }

    public function test_request_over_limit_is_not_sent(): void
    {
        config(['llm.providers.real.limits.per_minute' => 1]);
        Http::fake(['*' => $this->answer('Ответ')]);

        $this->provider()->ask('Первый');
        $this->assertGreaterThan(0, $this->failure(RateLimited::class)->retryAfter);

        Http::assertSentCount(1);
    }

    #[DataProvider('temporaryCodes')]
    public function test_provider_side_errors_can_be_retried(int $code): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Сломалось']], $code)]);

        $this->assertStringContainsString((string) $code, $this->failure(TemporaryFailure::class)->getMessage());
    }

    public static function temporaryCodes(): array
    {
        return [[500], [502], [503], [408], [422], [498]];
    }

    #[DataProvider('finalCodes')]
    public function test_our_mistakes_are_not_retried(int $code): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Неверный запрос']], $code)]);

        $this->assertStringContainsString('Неверный запрос', $this->failure(RequestRejected::class)->getMessage());
    }

    public static function finalCodes(): array
    {
        return [[400], [401], [403], [404], [413]];
    }

    public function test_timeout_can_be_retried(): void
    {
        $this->timesOutAfter(30001);

        $this->assertSame('Нет ответа: cURL error 28: Operation timed out', $this->failure(TemporaryFailure::class)->getMessage());
    }

    /** Иначе в отчёте каждый таймаут стал бы отдельной причиной: в тексте cURL разные миллисекунды. */
    public function test_same_failure_has_the_same_text(): void
    {
        $this->timesOutAfter(30001);
        $first = $this->failure(TemporaryFailure::class)->getMessage();

        $this->timesOutAfter(30017);
        $this->assertSame($first, $this->failure(TemporaryFailure::class)->getMessage());
    }

    /** Пропал интернет: вопрос никуда не ушёл, и ни сам вопрос, ни лимит в этом не виноваты. */
    public function test_without_connection_we_wait_and_keep_the_place_in_the_limit(): void
    {
        config(['llm.providers.real.limits' => ['per_minute' => 1, 'per_day' => 1], 'llm.pause.first' => 5]);
        Http::fake(['*' => Http::failedConnection('cURL error 6: Could not resolve host: llm.test (see https://curl.haxx.se) for https://llm.test')]);

        $failure = $this->failure(RateLimited::class);

        $this->assertSame(5, $failure->retryAfter);
        $this->assertSame('Нет ответа: cURL error 6: Could not resolve host: llm.test. Подождите 5 с', $failure->getMessage());

        $this->travel(5)->seconds();
        $this->assertSame(1, app(ProviderLimiter::class)->available('real'));
    }

    public function test_error_code_is_enough_when_the_text_is_cut_off(): void
    {
        Http::fake(['*' => fn (Request $request) => Create::rejectionFor(new ResponseTransferException(
            'cURL error 18: transfer closed', $request->toPsrRequest(), new Response(429, ['Retry-After' => '7'], '{"err'),
        ))]);

        $this->assertSame(7, $this->failure(RateLimited::class)->retryAfter);
    }

    public function test_reason_of_429_is_kept_and_logged(): void
    {
        Log::spy();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Tokens per day: limit 200000']], 429, ['Retry-After' => '60'])]);

        $this->assertStringContainsString('Tokens per day: limit 200000', $this->failure(RateLimited::class)->getMessage());

        Log::shouldHaveReceived('warning')->withArgs(
            fn (string $message, array $context) => str_contains($message, '[real]') && str_contains($context['reason'], 'Tokens per day'),
        )->once();
    }

    #[DataProvider('strangeErrors')]
    public function test_strange_error_body_does_not_break_us(mixed $body, string $expected): void
    {
        Http::fake(['*' => Http::response($body, 400)]);

        $this->assertSame("HTTP 400: {$expected}", $this->failure(RequestRejected::class)->getMessage());
    }

    public static function strangeErrors(): array
    {
        return [
            'страница вместо JSON' => ['<html>Bad Request</html>', 'без описания'],
            'описание строкой' => [['error' => 'Bad key'], 'Bad key'],
            'описание списком' => [['error' => ['message' => ['a', 'b']]], 'без описания'],
        ];
    }

    public function test_answer_cut_off_by_the_token_limit_is_noted(): void
    {
        Log::spy();
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Лучшие магазины: 1.'], 'finish_reason' => 'length']]])]);

        $this->assertSame('Лучшие магазины: 1.', $this->provider()->ask('Вопрос')->text);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'обрезан'))->once();
    }

    public function test_empty_answer_can_be_retried(): void
    {
        Http::fake(['*' => $this->answer('  ')]);

        $this->failure(TemporaryFailure::class);
    }

    public function test_without_key_nothing_is_sent(): void
    {
        $this->useKey('');
        Http::fake();

        config(['llm.providers.real.limits.per_minute' => 1]);

        $this->assertStringContainsString('ключ', $this->failure(RequestRejected::class)->getMessage());
        Http::assertNothingSent();
        $this->assertSame(1, app(ProviderLimiter::class)->available('real'), 'Место в лимите осталось свободным');
    }

    private function timesOutAfter(int $milliseconds): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => fn (Request $request) => Create::rejectionFor(new NetworkTimeoutException(
            "cURL error 28: Operation timed out after {$milliseconds} milliseconds with 0 bytes received (see https://curl.haxx.se) for https://llm.test",
            $request->toPsrRequest(),
        ))]);
    }

    private function useKey(string $key): void
    {
        $this->useProvider('real', new ChatApiProvider(
            url: 'https://llm.test/chat',
            key: $key,
            model: 'test-model',
            timeout: 30,
            body: ['max_completion_tokens' => 100],
        ));
    }

    private function provider(): LlmProvider
    {
        return app(ProviderRegistry::class)->get('real');
    }

    private function answer(string $text)
    {
        return Http::response(['model' => 'test-model-v2', 'choices' => [['message' => ['content' => $text]]]]);
    }

    /**
     * @template T of LlmException
     *
     * @param  class-string<T>  $expected
     * @return T
     */
    private function failure(string $expected): LlmException
    {
        try {
            $this->provider()->ask('Вопрос');
        } catch (LlmException $e) {
            $this->assertInstanceOf($expected, $e);

            return $e;
        }

        $this->fail("Ожидали {$expected}");
    }
}

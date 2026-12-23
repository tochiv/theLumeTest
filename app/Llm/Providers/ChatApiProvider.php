<?php

namespace App\Llm\Providers;

use App\Llm\Exceptions\NotSent;
use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\LlmProvider;
use App\Llm\LlmResponse;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * Любая нейросеть с общепринятым Chat API. Какая именно, говорят адрес, ключ и модель.
 *
 * Искать в интернете общий API не умеет, поэтому источников у таких ответов нет.
 */
readonly class ChatApiProvider implements LlmProvider
{
    /** Не 5xx, но повторить стоит: таймаут, «попробуйте ещё раз», нет свободных мощностей. */
    private const TEMPORARY_CODES = [408, 422, 498];

    private const CONNECT_TIMEOUT = 5;

    /** Почему модель замолчала: закончились токены, а не мысль. */
    private const CUT_OFF = 'length';

    public function __construct(
        private string $url,
        #[SensitiveParameter] private ?string $key,
        protected string $model,
        private int $timeout,
        private array $body = [],
    ) {}

    public function isReady(): bool
    {
        return filled($this->key);
    }

    public function ask(string $prompt, bool $withSources = false): LlmResponse
    {
        $response = $this->send($prompt);
        $this->throwIfFailed($response);

        return $this->read($response);
    }

    /** @param array<string, mixed> $extra дополнительные поля запроса */
    protected function send(string $prompt, array $extra = []): Response
    {
        if (! $this->isReady()) {
            throw new RequestRejected(__('llm.no_key'));
        }

        try {
            return Http::withToken($this->key)
                ->connectTimeout(self::CONNECT_TIMEOUT)
                ->timeout($this->timeout)
                ->post($this->url, [
                    ...$this->body,
                    ...$extra,
                    'model' => $this->model,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                ]);
        } catch (RequestException $e) {
            // Провайдер успел прислать код ошибки, а текст оборвался. Кода достаточно, чтобы понять, что делать.
            return $e->response;
        } catch (ConnectionException $e) {
            $message = __('llm.no_response', ['reason' => $this->withoutDetails($e->getMessage())]);

            throw $e->getPrevious() instanceof ConnectException
                ? new NotSent($message, previous: $e)
                : new TemporaryFailure($message, previous: $e);
        }
    }

    protected function throwIfFailed(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $message = __('llm.http_error', [
            'status' => $status,
            'reason' => $this->reason($response),
        ]);

        throw match (true) {
            $response->tooManyRequests() => new RateLimited($this->retryAfter($response), $message),
            $response->serverError(), in_array($status, self::TEMPORARY_CODES, true) => new TemporaryFailure($message),
            default => new RequestRejected($message),
        };
    }

    /** @param list<string> $sources */
    protected function read(Response $response, array $sources = []): LlmResponse
    {
        $text = $response->json('choices.0.message.content');

        if ($response->json('choices.0.finish_reason') === self::CUT_OFF) {
            logger()->warning(__('llm.cut_off'), ['model' => $this->model]);
        }

        return new LlmResponse(
            text: is_string($text) ? $text : '',
            model: $response->json('model') ?? $this->model,
            sources: $sources,
        );
    }

    /** Обычно описание лежит в error.message, но бывает и строкой прямо в error, а бывает, что его нет. */
    protected function reason(Response $response): string
    {
        $reason = $response->json('error.message') ?? $response->json('error');

        return is_string($reason) ? $reason : __('llm.no_reason');
    }

    /** Убирает из текста cURL миллисекунды и ссылки, иначе в отчёте каждый таймаут стал бы отдельной причиной. */
    private function withoutDetails(string $message): string
    {
        return preg_replace('/(?: after \d+ (?:ms|milliseconds)\b| \(see https?:).*$/s', '', $message);
    }

    private function retryAfter(Response $response): ?int
    {
        $seconds = $response->header('Retry-After');

        return is_numeric($seconds) ? (int) ceil((float) $seconds) : null;
    }
}

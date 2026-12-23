<?php

namespace App\Llm\Providers;

use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\LlmResponse;
use Illuminate\Http\Client\Response;

/** Groq: обычный Chat API и собственный поиск в интернете. */
final readonly class GroqProvider extends ChatApiProvider
{
    private const SEARCH = [
        'tools' => [['type' => 'browser_search']],
        // С «auto» модель почти всегда отвечает по памяти, и источников нет.
        'tool_choice' => 'required',
    ];

    /** Без подсказки модель иногда отвечает по памяти, даже когда поиск обязателен. */
    private const HINT = 'Найди ответ в интернете.';

    public function ask(string $prompt, bool $withSources = false): LlmResponse
    {
        if (! $withSources) {
            return parent::ask($prompt);
        }

        $response = $this->send($prompt."\n\n".self::HINT, self::SEARCH);

        if ($response->json('error.code') === 'tool_use_failed') {
            return $this->readAnswerWithoutSearch($response);
        }

        $this->throwIfFailed($response);

        return $this->read($response, $this->readPages($response));
    }

    protected function throwIfFailed(Response $response): void
    {
        // Модель выдала то, что Groq не смог прочитать. Код 400, но виноваты не мы: в следующий раз она ответит нормально.
        if ($response->json('error.failed_generation') !== null) {
            throw new TemporaryFailure(__('llm.bad_generation', ['reason' => $this->reason($response)]));
        }

        parent::throwIfFailed($response);
    }

    /**
     * Модель ответила сразу, хотя поиск обязателен. Groq считает это ошибкой 400, но готовый ответ кладёт в неё же.
     * Берём его без источников, чтобы не тратить лимит на повтор.
     */
    private function readAnswerWithoutSearch(Response $response): LlmResponse
    {
        $message = (string) $response->json('error.message');

        // В остальных случаях модель ошиблась, вызывая поиск, и вместо ответа там обрывок этого вызова.
        if (! str_contains($message, 'did not call a tool')) {
            throw new TemporaryFailure(__('llm.search_failed', ['reason' => $message]));
        }

        return new LlmResponse((string) $response->json('error.failed_generation'), $this->model);
    }

    /**
     * Страницы, которые модель открыла. То, что нашлось, но не прочитано, источником не считаем.
     *
     * @return list<string>
     */
    private function readPages(Response $response): array
    {
        return $response->collect('choices.0.message.executed_tools')
            ->where('name', 'browser.open')
            ->flatMap(fn (array $tool) => data_get($tool, 'search_results.results.*.url') ?? [])
            ->filter(fn (mixed $url) => is_string($url))
            ->unique()
            ->values()
            ->all();
    }
}

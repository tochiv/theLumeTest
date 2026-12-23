<?php

namespace Tests\Support;

use App\Llm\LlmProvider;
use App\Llm\LlmResponse;
use Throwable;

/** Нейросеть для тестов: по очереди возвращает заданные ответы и ошибки, потом отвечает «Ответ». */
final class FakeProvider implements LlmProvider
{
    /** @var list<string> */
    public array $questions = [];

    public bool $searched = false;

    /** @param list<LlmResponse|Throwable> $results */
    public function __construct(private array $results = [], private readonly bool $ready = true) {}

    public function isReady(): bool
    {
        return $this->ready;
    }

    public function ask(string $prompt, bool $withSources = false): LlmResponse
    {
        $this->questions[] = $prompt;
        $this->searched = $withSources;

        $result = array_shift($this->results) ?? new LlmResponse('Ответ', 'fake');

        return $result instanceof Throwable ? throw $result : $result;
    }
}

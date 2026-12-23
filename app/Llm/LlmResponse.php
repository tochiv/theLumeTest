<?php

namespace App\Llm;

use App\Llm\Exceptions\TemporaryFailure;

/** Ответ нейросети. Одинаковый для всех провайдеров, что бы ни вернул их API. */
final readonly class LlmResponse
{
    public string $text;

    /** @param list<string> $sources адреса страниц, если провайдер назвал их отдельно от текста */
    public function __construct(string $text, public string $model, public array $sources = [])
    {
        $this->text = trim($text);

        if ($this->text === '') {
            throw new TemporaryFailure(__('llm.empty_answer'));
        }
    }
}

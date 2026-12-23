<?php

namespace App\Llm;

use App\Llm\Exceptions\LlmException;

interface LlmProvider
{
    /** Есть ли всё, чтобы отвечать, например ключ. */
    public function isReady(): bool;

    /**
     * @param  bool  $withSources  искать ответ в интернете и назвать прочитанные страницы, если провайдер так умеет
     *
     * @throws LlmException
     */
    public function ask(string $prompt, bool $withSources = false): LlmResponse;
}

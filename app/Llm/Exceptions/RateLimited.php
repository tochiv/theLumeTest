<?php

namespace App\Llm\Exceptions;

/**
 * Сейчас спросить нельзя: лимит исчерпан, наш или провайдера, либо нет связи.
 * Сам вопрос в этом не виноват: ждём и спрашиваем снова.
 */
final class RateLimited extends LlmException
{
    /**
     * @param  int|null  $retryAfter  через сколько секунд повторить; null, если провайдер не сказал
     * @param  string|null  $reason  что ответил провайдер; null, если упёрлись в свой лимит
     */
    public function __construct(public readonly ?int $retryAfter = null, public readonly ?string $reason = null)
    {
        $reason ??= __('llm.limit_reached');

        parent::__construct($retryAfter === null ? $reason : __('llm.wait', ['reason' => $reason, 'seconds' => $retryAfter]));
    }
}

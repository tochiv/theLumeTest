<?php

namespace App\Reports;

/** Что показала одна нейросеть. */
final readonly class ProviderReport
{
    /**
     * @param  Visibility  $visibility  видимость бренда. Ошибки в неё не входят, иначе сбой выглядел бы как её падение
     * @param  Visibility  $unbranded  то же, но без вопросов, которые сами называют бренд: на них его повторят почти всегда
     */
    public function __construct(
        public string $provider,
        public int $requests,
        public int $waiting,
        public int $paused,
        public int $failed,
        public Visibility $visibility,
        public Visibility $unbranded,
    ) {}
}

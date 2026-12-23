<?php

namespace App\Reports;

/** Как идёт замер. */
final readonly class Progress
{
    public bool $finished;

    /**
     * @param  int  $requests  сколько всего вопросов задаём
     * @param  int  $waiting  на сколько ещё не ответили
     * @param  int  $paused  сколько ждут нейросеть, которую выключили. Замер заканчивается без них, а включат — продолжится
     * @param  int  $failed  сколько закончились ошибкой
     * @param  int  $unparsed  сколько ответов ждут разбора
     */
    public function __construct(
        public int $requests,
        public int $waiting,
        public int $paused,
        public int $failed,
        public int $unparsed,
    ) {
        $this->finished = $waiting === 0 && $unparsed === 0;
    }
}

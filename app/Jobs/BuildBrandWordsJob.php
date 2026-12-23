<?php

namespace App\Jobs;

use App\Actions\BuildBrandWords;
use App\Actions\ParseWaitingResponses;
use App\Enums\WordsStatus;
use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\Exceptions\TemporaryFailure;
use App\Models\Project;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Если составить слова не вышло, проект работает без них: разбор смотрит только на написание названия. */
final class BuildBrandWordsJob implements ShouldQueue
{
    use Queueable;

    public const CONNECTION = 'redis-long';

    public const QUEUE = 'background';

    /** Только на случай, если воркер упал. Сбои нейросети считаем сами, в $failures. */
    public int $tries = 3;

    /** @param int $failures сколько раз нейросеть уже не ответила */
    public function __construct(public readonly Project $project, public readonly int $failures = 0)
    {
        $this->onConnection(self::CONNECTION)->onQueue(self::QUEUE);
    }

    public function handle(BuildBrandWords $build): void
    {
        if ($this->project->words_status !== WordsStatus::Pending) {
            return;
        }

        try {
            $build->handle($this->project);
            $this->parseWaiting();
        } catch (RateLimited $e) {
            $this->waitForPlace($e);
        } catch (TemporaryFailure $e) {
            $this->retry($e);
        } catch (RequestRejected $e) {
            $this->giveUp($e);
        }
    }

    /** Неожиданная ошибка в нашем коде не должна навсегда остановить разбор. */
    public function failed(?Throwable $e): void
    {
        $this->giveUp($e);
    }

    /** Место в лимите занято. Это не сбой: нейросеть ещё не спрашивали. */
    private function waitForPlace(RateLimited $e): void
    {
        $seconds = (int) $e->retryAfter;

        $seconds <= config('llm.words.longest_wait') ? $this->repeat($seconds, $this->failures) : $this->giveUp($e);
    }

    private function retry(TemporaryFailure $e): void
    {
        $pause = config('llm.words.retry_pauses')[$this->failures] ?? null;

        $pause === null ? $this->giveUp($e) : $this->repeat($pause, $this->failures + 1);
    }

    /** Повтор — это новая задача, как и у вопросов. Встроенный release() посчитал бы попыткой и простое ожидание. */
    private function repeat(int $seconds, int $failures): void
    {
        self::dispatch($this->project, $failures)->delay($seconds);
    }

    private function giveUp(?Throwable $e): void
    {
        logger()->warning(__('words.not_built'), ['project' => $this->project->id, 'reason' => $e?->getMessage()]);

        $this->project->update(['words_status' => WordsStatus::Unavailable]);
        $this->parseWaiting();
    }

    /** Ответы могли прийти раньше, чем закончилась работа над словами. */
    private function parseWaiting(): void
    {
        app(ParseWaitingResponses::class)->handle($this->project);
    }
}

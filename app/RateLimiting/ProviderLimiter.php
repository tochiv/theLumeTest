<?php

namespace App\RateLimiting;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Следит, чтобы провайдеру уходило не больше N запросов в минуту и M в сутки. Сами N и M лежат в config/llm.php. */
final class ProviderLimiter
{
    private const SECOND_MS = 1000;

    private const MINUTE_MS = 60 * self::SECOND_MS;

    /** Если воркер упадёт, не вернув замок, через столько секунд он откроется сам. */
    private const LOCK_SECONDS = 5;

    /** Сколько секунд ждать, пока замок вернёт другой воркер, и раз в сколько миллисекунд это проверять. */
    private const LOCK_WAIT_SECONDS = 5;

    private const LOCK_CHECK_MS = 20;

    /**
     * Занимает место под один запрос.
     *
     * @return int 0, если запрос можно отправлять, иначе через сколько секунд попробовать снова
     */
    public function reserve(string $provider): int
    {
        try {
            return $this->alone($provider, fn () => $this->takePlace($provider));
        } catch (LockTimeoutException) {
            return 1;
        }
    }

    /** Возвращает место, если запрос так и не ушёл: не было связи. */
    public function cancel(string $provider): void
    {
        try {
            $this->alone($provider, fn () => $this->returnPlace($provider));
        } catch (LockTimeoutException) {
            // Не страшно: через минуту место освободится само.
        }
    }

    /** Провайдер снова отвечает. Следующая пауза опять начнётся с самой короткой. */
    public function answered(string $provider): void
    {
        Cache::forget($this->key($provider, 'refusals'));
    }

    /** Сколько запросов можно отправить прямо сейчас. Места не занимает, это прикидка для диспетчера. */
    public function available(string $provider): int
    {
        if ($this->secondsUntil($this->pausedUntil($provider)) > 0) {
            return 0;
        }

        $limits = config("llm.providers.{$provider}.limits");

        return max(0, min(
            $limits['per_minute'] - count($this->sentInLastMinute($provider)),
            $limits['per_day'] - RateLimiter::attempts($this->dayKey($provider)),
        ));
    }

    /**
     * Останавливает провайдера: он ответил 429 или до него не достучаться.
     *
     * @param  int|null  $seconds  сколько просит подождать провайдер; если не сказал, пауза растёт с каждым разом
     * @return int на сколько секунд остановили
     */
    public function pause(string $provider, ?int $seconds): int
    {
        $seconds = max(1, $seconds ?? $this->growingPause($provider));
        $until = $this->now() + $seconds * self::SECOND_MS;

        if ($until > $this->pausedUntil($provider)) {
            Cache::put($this->key($provider, 'paused_until'), $until, $seconds);
        }

        return $seconds;
    }

    /** Без замка два воркера увидели бы одно и то же свободное место и заняли его оба. */
    private function alone(string $provider, Closure $action): mixed
    {
        return Cache::lock($this->key($provider, 'lock'), self::LOCK_SECONDS)
            ->betweenBlockedAttemptsSleepFor(self::LOCK_CHECK_MS)
            ->block(self::LOCK_WAIT_SECONDS, $action);
    }

    private function returnPlace(string $provider): void
    {
        Cache::put($this->key($provider, 'minute'), array_slice($this->sentInLastMinute($provider), 0, -1), now()->addMinute());
        RateLimiter::decrement($this->dayKey($provider), now()->addDay());
    }

    private function takePlace(string $provider): int
    {
        $sentAt = $this->sentInLastMinute($provider);
        $limits = config("llm.providers.{$provider}.limits");

        $wait = max(
            $this->secondsUntil($this->pausedUntil($provider)),
            $this->waitForDay($provider, $limits['per_day']),
            $this->waitForMinute($sentAt, $limits['per_minute']),
        );

        if ($wait === 0) {
            Cache::put($this->key($provider, 'minute'), [...$sentAt, $this->now()], now()->addMinute());
            RateLimiter::increment($this->dayKey($provider), now()->addDay());
        }

        return $wait;
    }

    private function waitForDay(string $provider, int $perDay): int
    {
        return RateLimiter::attempts($this->dayKey($provider)) >= $perDay
            ? $this->secondsUntil(now('UTC')->addDay()->startOfDay()->getTimestampMs())
            : 0;
    }

    /** @param list<int> $sentAt */
    private function waitForMinute(array $sentAt, int $perMinute): int
    {
        // Место освободится, когда самому старому из последних N запросов исполнится минута.
        return count($sentAt) >= $perMinute
            ? $this->secondsUntil($sentAt[count($sentAt) - $perMinute] + self::MINUTE_MS)
            : 0;
    }

    /** @return list<int> время запросов, от старых к новым */
    private function sentInLastMinute(string $provider): array
    {
        $minuteAgo = $this->now() - self::MINUTE_MS;

        return array_values(array_filter(
            Cache::get($this->key($provider, 'minute'), []),
            fn (int $sentAt) => $sentAt > $minuteAgo,
        ));
    }

    private function growingPause(string $provider): int
    {
        $left = $this->secondsUntil($this->pausedUntil($provider));

        // Несколько воркеров получили отказ одновременно: это одна и та же пауза, а не несколько подряд.
        if ($left > 0) {
            return $left;
        }

        ['first' => $first, 'longest' => $longest] = config('llm.pause');
        $inARow = Cache::get($this->key($provider, 'refusals'), 0) + 1;

        // Забываем о прошлых отказах, если их не было дольше двух самых длинных пауз.
        Cache::put($this->key($provider, 'refusals'), $inARow, $longest * 2);

        return min($first * 2 ** ($inARow - 1), $longest);
    }

    private function pausedUntil(string $provider): int
    {
        return Cache::get($this->key($provider, 'paused_until'), 0);
    }

    private function dayKey(string $provider): string
    {
        return $this->key($provider, 'day:'.now('UTC')->toDateString());
    }

    private function key(string $provider, string $name): string
    {
        return "llm:{$provider}:{$name}";
    }

    private function secondsUntil(int $moment): int
    {
        return max(0, (int) ceil(($moment - $this->now()) / self::SECOND_MS));
    }

    private function now(): int
    {
        return now()->getTimestampMs();
    }
}

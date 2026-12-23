<?php

namespace Tests\Feature\Llm;

use App\RateLimiting\ProviderLimiter;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProviderLimiterTest extends TestCase
{
    private ProviderLimiter $limiter;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'llm.providers.real.limits.per_minute' => 3,
            'llm.providers.real.limits.per_day' => 100,
            'llm.providers.stub.limits.per_minute' => 3,
            'llm.providers.stub.limits.per_day' => 100,
        ]);

        Carbon::setTestNow('2026-12-22 12:00:00');
        $this->limiter = app(ProviderLimiter::class);
    }

    public function test_request_over_minute_limit_has_to_wait(): void
    {
        $this->assertSame([0, 0, 0], $this->reserve('real', 3));
        $this->assertSame(60, $this->limiter->reserve('real'));
    }

    public function test_rejected_attempt_does_not_take_a_place(): void
    {
        $this->reserve('real', 10);

        $this->travel(60)->seconds();

        $this->assertSame([0, 0, 0], $this->reserve('real', 3));
    }

    public function test_minute_is_any_sixty_seconds_in_a_row(): void
    {
        // Три запроса под конец одной календарной минуты и три в начале следующей были бы шестью за две секунды.
        Carbon::setTestNow('2026-12-22 12:00:59');
        $this->reserve('real', 3);

        Carbon::setTestNow('2026-12-22 12:01:01');
        $this->assertSame(58, $this->limiter->reserve('real'));
    }

    public function test_places_are_freed_one_by_one(): void
    {
        $this->limiter->reserve('real');
        $this->travel(20)->seconds();
        $this->reserve('real', 2);

        $this->travel(40)->seconds();

        $this->assertSame([0, 20], $this->reserve('real', 2));
    }

    public function test_day_limit_waits_until_next_day(): void
    {
        config(['llm.providers.real.limits.per_day' => 2]);
        $this->reserve('real', 2);

        $this->assertSame(12 * 3600, $this->limiter->reserve('real'));

        Carbon::setTestNow('2026-12-23 00:00:00');
        $this->assertSame(0, $this->limiter->reserve('real'));
    }

    public function test_providers_have_separate_limits(): void
    {
        $this->reserve('real', 4);

        $this->assertSame(0, $this->limiter->reserve('stub'));
    }

    public function test_pause_stops_the_whole_provider(): void
    {
        $this->assertSame(30, $this->limiter->pause('real', 30));

        $this->assertSame(30, $this->limiter->reserve('real'));
        $this->assertSame(0, $this->limiter->reserve('stub'));

        $this->travel(30)->seconds();
        $this->assertSame(0, $this->limiter->reserve('real'));
    }

    public function test_pause_grows_when_provider_does_not_say_how_long_to_wait(): void
    {
        $this->assertSame([5, 10, 20, 40, 80, 160, 300, 300, 300, 300], $this->refusals(10));
    }

    /** Десять воркеров получили отказ одновременно: это одна пауза, а не десять подряд. */
    public function test_simultaneous_refusals_are_one_pause(): void
    {
        $pauses = array_map(fn () => $this->limiter->pause('real', null), range(1, 10));

        $this->assertSame(array_fill(0, 10, 5), $pauses);
    }

    public function test_pause_is_short_again_after_an_answer_or_a_long_silence(): void
    {
        $this->refusals(4);
        $this->limiter->answered('real');
        $this->assertSame([5, 10], $this->refusals(2));

        $this->travel(601)->seconds();
        $this->assertSame([5], $this->refusals(1));
    }

    public function test_place_can_be_returned_if_nothing_was_sent(): void
    {
        config(['llm.providers.real.limits' => ['per_minute' => 1, 'per_day' => 1]]);

        $this->assertSame(0, $this->limiter->reserve('real'));
        $this->assertSame(0, $this->limiter->available('real'));

        $this->limiter->cancel('real');
        $this->assertSame(1, $this->limiter->available('real'));
        $this->assertSame(0, $this->limiter->reserve('real'));
    }

    public function test_shorter_pause_does_not_cancel_a_longer_one(): void
    {
        $this->limiter->pause('real', 60);
        $this->limiter->pause('real', 1);

        $this->assertSame(60, $this->limiter->reserve('real'));
    }

    public function test_pause_is_never_empty(): void
    {
        $this->assertSame(1, $this->limiter->pause('real', 0));
    }

    public function test_tells_dispatcher_how_many_requests_can_be_sent_now(): void
    {
        $this->assertSame(3, $this->limiter->available('real'));

        $this->limiter->reserve('real');
        $this->assertSame(2, $this->limiter->available('real'));

        // Сам вопрос места не занимает.
        $this->assertSame(2, $this->limiter->available('real'));

        config(['llm.providers.real.limits.per_day' => 1]);
        $this->assertSame(0, $this->limiter->available('real'));
    }

    public function test_paused_provider_has_no_free_places(): void
    {
        $this->limiter->pause('real', 30);
        $this->assertSame(0, $this->limiter->available('real'));

        $this->travel(30)->seconds();
        $this->assertSame(3, $this->limiter->available('real'));
    }

    /**
     * Провайдер отказывает, мы ждём, спрашиваем снова, и он опять отказывает.
     *
     * @return list<int> паузы
     */
    private function refusals(int $times): array
    {
        return array_map(function () {
            $seconds = $this->limiter->pause('real', null);
            $this->travel($seconds)->seconds();

            return $seconds;
        }, range(1, $times));
    }

    /** @return list<int> */
    private function reserve(string $provider, int $times): array
    {
        return array_map(fn () => $this->limiter->reserve($provider), range(1, $times));
    }
}

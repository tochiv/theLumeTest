<?php

namespace Tests\Feature\Llm;

use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\ProviderRegistry;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class StubProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        config([
            'llm.providers.stub.limits.per_minute' => 1000,
            'llm.providers.stub.answers.errors' => [429 => 0, 500 => 0],
        ]);
    }

    public function test_answers_with_random_text_after_a_delay(): void
    {
        $answers = array_map(fn () => $this->ask(), range(1, 30));

        $this->assertNotContains('', $answers);
        $this->assertGreaterThan(5, count(array_unique($answers)));
        Sleep::assertSleptTimes(30);
    }

    public function test_sometimes_returns_429(): void
    {
        config(['llm.providers.stub.answers.errors' => [429 => 100, 500 => 0]]);

        $this->expectException(RateLimited::class);
        $this->ask();
    }

    public function test_sometimes_returns_500(): void
    {
        config(['llm.providers.stub.answers.errors' => [429 => 0, 500 => 100]]);

        $this->expectException(TemporaryFailure::class);
        $this->ask();
    }

    private function ask(): string
    {
        return app(ProviderRegistry::class)->get('stub')->ask('Где купить куртку?')->text;
    }
}

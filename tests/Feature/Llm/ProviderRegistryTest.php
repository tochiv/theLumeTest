<?php

namespace Tests\Feature\Llm;

use App\Llm\LlmProvider;
use App\Llm\LlmResponse;
use App\Llm\ProviderRegistry;
use App\Llm\Providers\LimitedProvider;
use InvalidArgumentException;
use Tests\TestCase;

class ProviderRegistryTest extends TestCase
{
    public function test_everyone_from_config_is_registered_and_limited(): void
    {
        foreach (config('llm.providers') as $name => $settings) {
            $this->assertInstanceOf(LimitedProvider::class, $this->registry()->get($name));
            $this->assertGreaterThan(0, $settings['limits']['per_minute'], $name);
            $this->assertGreaterThan(0, $settings['limits']['per_day'], $name);
        }
    }

    public function test_any_implementation_can_take_the_place(): void
    {
        $this->useProvider('groq', new EchoProvider);

        $this->assertSame('Вы спросили: Привет', $this->registry()->get('groq')->ask('Привет')->text);
    }

    public function test_disabled_provider_is_not_used(): void
    {
        $this->assertSame(['groq', 'stub'], $this->registry()->enabled());

        config(['llm.providers.groq.enabled' => false]);

        $this->assertSame(['stub'], $this->registry()->enabled());
    }

    public function test_provider_without_key_is_not_ready(): void
    {
        config(['llm.providers.groq.api.key' => '']);
        $this->assertFalse($this->registry()->get('groq')->isReady());
        $this->assertTrue($this->registry()->get('stub')->isReady());

        config(['llm.providers.groq.api.key' => 'test-key']);
        $this->assertTrue($this->registry()->get('groq')->isReady());
    }

    public function test_unknown_provider(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->registry()->get('nobody');
    }

    private function registry(): ProviderRegistry
    {
        return app(ProviderRegistry::class);
    }
}

class EchoProvider implements LlmProvider
{
    public function isReady(): bool
    {
        return true;
    }

    public function ask(string $prompt, bool $withSources = false): LlmResponse
    {
        return new LlmResponse(text: "Вы спросили: {$prompt}", model: 'echo');
    }
}

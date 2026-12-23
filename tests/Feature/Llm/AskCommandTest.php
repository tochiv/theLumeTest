<?php

namespace Tests\Feature\Llm;

use App\Llm\Providers\ChatApiProvider;
use App\Llm\Providers\GroqProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AskCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->useProvider('real', new ChatApiProvider('https://llm.test/chat', 'test-key', 'test-model', 30));
    }

    public function test_prints_answer(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Привет!']]]])]);

        $this->artisan('llm:ask', ['provider' => 'real', 'prompt' => 'Привет'])
            ->expectsOutputToContain('Привет!')
            ->assertSuccessful();
    }

    public function test_shows_sources(): void
    {
        $this->useProvider('real', new GroqProvider('https://llm.test/chat', 'test-key', 'test-model', 30));
        Http::fake(['*' => Http::response(['choices' => [['message' => [
            'content' => 'Ответ',
            'executed_tools' => [['name' => 'browser.open', 'search_results' => ['results' => [['url' => 'https://vc.ru/1']]]]],
        ]]]])]);

        $this->artisan('llm:ask', ['provider' => 'real', 'prompt' => 'Привет', '--search' => true])
            ->expectsOutputToContain('https://vc.ru/1')
            ->assertSuccessful();
    }

    public function test_explains_what_went_wrong(): void
    {
        $this->useProvider('real', new ChatApiProvider('https://llm.test/chat', null, 'test-model', 30));

        $this->artisan('llm:ask', ['provider' => 'real', 'prompt' => 'Привет'])
            ->expectsOutputToContain('Не задан ключ')
            ->assertFailed();
    }

    public function test_says_how_long_to_wait_when_limit_is_reached(): void
    {
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '42'])]);

        $this->artisan('llm:ask', ['provider' => 'real', 'prompt' => 'Привет'])
            ->expectsOutputToContain('42 с')
            ->assertFailed();
    }

    public function test_unknown_provider(): void
    {
        $this->artisan('llm:ask', ['provider' => 'nobody', 'prompt' => 'Привет'])
            ->expectsOutputToContain('nobody')
            ->assertFailed();
    }
}

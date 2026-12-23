<?php

namespace Tests\Feature\Llm;

use App\Llm\Exceptions\RequestRejected;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\LlmProvider;
use App\Llm\Providers\GroqProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroqProviderTest extends TestCase
{
    public function test_searches_the_web_only_when_sources_are_needed(): void
    {
        Http::fake(['*' => $this->answer(['content' => 'Ответ'])]);

        $this->provider()->ask('Составь список слов');
        $this->provider()->ask('Где дешевле продукты?', withSources: true);

        [[$plain], [$search]] = Http::recorded();
        $this->assertArrayNotHasKey('tools', $plain->data());
        $this->assertSame('Составь список слов', $plain['messages'][0]['content']);
        $this->assertSame([['type' => 'browser_search']], $search['tools']);
        $this->assertSame('required', $search['tool_choice']);
        $this->assertSame("Где дешевле продукты?\n\nНайди ответ в интернете.", $search['messages'][0]['content']);
    }

    public function test_sources_are_pages_it_has_read(): void
    {
        Http::fake(['*' => $this->answer([
            'content' => 'Дешевле всего в Дикси',
            'executed_tools' => [
                ['name' => 'browser.search', 'search_results' => ['results' => [['url' => 'https://found-but-not-read.ru/']]]],
                ['name' => 'browser.open', 'search_results' => ['results' => [['url' => 'https://vc.ru/food/1']]]],
                ['name' => 'browser.open', 'search_results' => ['results' => [['url' => 'https://vc.ru/food/1']]]],
                ['name' => 'browser.open'],
            ],
        ])]);

        $response = $this->provider()->ask('Где дешевле продукты?', withSources: true);

        $this->assertSame('Дешевле всего в Дикси', $response->text);
        $this->assertSame(['https://vc.ru/food/1'], $response->sources);
    }

    /** Модель иногда отвечает сразу. Groq возвращает 400, но готовый ответ кладёт в тело ошибки. */
    public function test_keeps_the_answer_when_model_did_not_search(): void
    {
        Http::fake(['*' => $this->toolError('Tool choice is required, but model did not call a tool', '**Дешевле всего в Дикси**')]);

        $response = $this->provider()->ask('Где дешевле продукты?', withSources: true);

        $this->assertSame('**Дешевле всего в Дикси**', $response->text);
        $this->assertSame('test-model', $response->model);
        $this->assertSame([], $response->sources);
    }

    public function test_broken_search_call_is_not_an_answer_and_can_be_retried(): void
    {
        Http::fake(['*' => $this->toolError('Failed to call a function', '{"name": "browser.search", "arguments": {')]);

        $this->expectException(TemporaryFailure::class);
        $this->provider()->ask('Где дешевле продукты?', withSources: true);
    }

    /** Модель сбилась и выдала то, что Groq не смог прочитать. Код 400, но в следующий раз она ответит нормально. */
    public function test_answer_that_groq_could_not_read_can_be_retried(): void
    {
        Http::fake(['*' => Http::response(['error' => [
            'message' => 'Parsing failed. The model generated output that could not be parsed.',
            'code' => 'output_parse_failed',
            'failed_generation' => '<|channel|>…',
        ]], 400)]);

        foreach ([true, false] as $withSources) {
            try {
                $this->provider()->ask('Где дешевле продукты?', $withSources);
                $this->fail('Ожидали ошибку');
            } catch (TemporaryFailure $e) {
                $this->assertStringContainsString('Parsing failed', $e->getMessage());
            }
        }
    }

    public function test_other_mistakes_in_request_are_still_not_retried(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Unknown model', 'code' => 'model_not_found']], 400)]);

        $this->expectException(RequestRejected::class);
        $this->provider()->ask('Где дешевле продукты?', withSources: true);
    }

    private function provider(): LlmProvider
    {
        return new GroqProvider('https://llm.test/chat', 'test-key', 'test-model', 30);
    }

    private function answer(array $message)
    {
        return Http::response(['choices' => [['message' => $message]]]);
    }

    private function toolError(string $message, string $generated)
    {
        return Http::response(['error' => [
            'message' => $message,
            'type' => 'invalid_request_error',
            'code' => 'tool_use_failed',
            'failed_generation' => $generated,
        ]], 400);
    }
}

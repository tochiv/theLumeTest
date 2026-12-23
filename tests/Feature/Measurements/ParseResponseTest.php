<?php

namespace Tests\Feature\Measurements;

use App\Actions\ParseResponse;
use App\Enums\WordsStatus;
use App\Jobs\BuildBrandWordsJob;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\LlmResponse;
use App\Models\Project;
use App\Models\ProviderResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeProvider;
use Tests\TestCase;

class ParseResponseTest extends TestCase
{
    use RefreshDatabase;

    private const TEXT = 'Советую Северный Ветер и Bask, обзор на https://www.tourist.ru/kurtki';

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = $this->createProject(['Где купить куртку?']);
        $this->project->competitors()->createMany([['name' => 'Bask'], ['name' => 'Red Fox']]);
    }

    public function test_saves_brand_competitors_and_sources(): void
    {
        $response = $this->parse($this->response(self::TEXT, ['https://vc.ru/food/1']));

        $this->assertTrue($response->brand_mentioned);
        $this->assertNotNull($response->parsed_at);
        $this->assertSame(['Bask'], $response->competitors->pluck('name')->all());
        $this->assertSame(['tourist.ru', 'vc.ru'], $this->domains($response));
    }

    public function test_answer_without_brand(): void
    {
        $response = $this->parse($this->response('Завтра ожидается северный ветер'));

        $this->assertFalse($response->brand_mentioned);
        $this->assertCount(0, $response->competitors);
        $this->assertSame([], $this->domains($response));
    }

    public function test_parsing_again_replaces_the_result(): void
    {
        $response = $this->parse($this->response(self::TEXT));
        $response->update(['text' => 'Берите Red Fox, см. https://otzovik.com/1']);

        $this->parse($response);
        $this->parse($response);

        $this->assertFalse($response->fresh()->brand_mentioned);
        $this->assertSame(['Red Fox'], $response->fresh()->competitors->pluck('name')->all());
        $this->assertSame(['otzovik.com'], $this->domains($response));
    }

    public function test_waits_until_words_are_ready(): void
    {
        $this->project->update(['words_status' => WordsStatus::Pending]);

        $this->assertNull($this->parse($this->response(self::TEXT))->parsed_at);
    }

    /** Команда project:words может сработать, пока воркер разбирает ответ по старым словам. */
    public function test_result_with_old_words_is_not_saved(): void
    {
        $response = $this->response(self::TEXT)->load('measurement.project');
        $this->project->update(['words_status' => WordsStatus::Pending]);

        app(ParseResponse::class)->handle($response);

        $this->assertNull($response->refresh()->parsed_at);
    }

    public function test_waiting_answers_are_parsed_as_soon_as_words_are_ready(): void
    {
        $this->project->update(['words_status' => WordsStatus::Pending]);
        $response = $this->response(self::TEXT);

        config(['llm.words.provider' => 'real']);
        $this->useProvider('real', new FakeProvider([new LlmResponse(
            '{"company": ["куртка"], "names": [{"name": "Северный Ветер", "other": [], "spellings": []}]}',
            'fake',
        )]));
        BuildBrandWordsJob::dispatch($this->project->fresh());

        $this->assertSame(WordsStatus::Ready, $this->project->refresh()->words_status);
        $this->assertTrue($response->refresh()->brand_mentioned);
    }

    public function test_waiting_answers_are_parsed_even_if_words_cannot_be_built(): void
    {
        $this->project->update(['words_status' => WordsStatus::Pending]);
        $response = $this->response(self::TEXT);

        config(['llm.words.provider' => 'real']);
        $this->useProvider('real', new FakeProvider([new RequestRejected('Нет ключа')]));
        BuildBrandWordsJob::dispatch($this->project->fresh());

        $this->assertSame(WordsStatus::Unavailable, $this->project->refresh()->words_status);
        $this->assertTrue($response->refresh()->brand_mentioned);
    }

    public function test_command_rebuilds_words_and_parses_old_answers_again(): void
    {
        $response = $this->parse($this->response('Северный Ветер принёс холод и метель'));
        $this->assertTrue($response->brand_mentioned, 'Без слов погоду с большой буквы не отличить');

        config(['llm.words.provider' => 'real']);
        $this->useProvider('real', $provider = new FakeProvider([new LlmResponse(
            '{"company": ["куртка"], "names": [{"name": "Северный Ветер", "other": ["холод", "метель"], "spellings": []}]}',
            'fake',
        )]));

        $this->artisan("project:words {$this->project->id}")->assertSuccessful();

        $this->assertFalse($response->refresh()->brand_mentioned);
        $this->assertCount(1, $provider->questions, 'Нейросеть спросили только про слова, ответы не запрашивали заново');
    }

    private function response(string $text, array $sources = []): ProviderResponse
    {
        $measurement = $this->project->measurements()->firstOrCreate(['key' => 'test']);
        $request = $measurement->requests()->create(['prompt_id' => $this->project->prompts()->sole()->id, 'provider' => 'stub']);

        return $request->response()->create([
            'measurement_id' => $measurement->id,
            'provider' => 'stub',
            'model' => 'stub',
            'text' => $text,
            'sources' => $sources,
        ]);
    }

    private function parse(ProviderResponse $response): ProviderResponse
    {
        app(ParseResponse::class)->handle($response->fresh());

        return $response->refresh();
    }

    /** @return list<string> */
    private function domains(ProviderResponse $response): array
    {
        return $response->domains()->orderBy('domain')->pluck('domain')->all();
    }
}

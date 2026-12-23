<?php

namespace Tests\Feature;

use App\Actions\BuildBrandWords;
use App\Enums\WordsStatus;
use App\Jobs\BuildBrandWordsJob;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\Providers\ChatApiProvider;
use App\Models\Competitor;
use App\Models\Project;
use App\Models\Prompt;
use App\Parsing\BrandDetector;
use App\Parsing\BrandProfile;
use App\Parsing\Text;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BuildBrandWordsTest extends TestCase
{
    use RefreshDatabase;

    /** Столько раз нейросеть уже не ответила: ещё один сбой, и сдаёмся. */
    private const MAX_FAILURES = 4;

    private const ANSWER = [
        'company' => ['куртка', 'магазин', 'бренд'],
        'names' => [
            ['name' => 'Северный Ветер', 'other' => ['холод', 'метель'], 'spellings' => ['Severny Veter', 'Ветер', 'СВ']],
            ['name' => 'red fox', 'other' => ['лес', 'животное'], 'spellings' => ['Ред Фокс']],
            ['name' => 'Кто-то ещё', 'other' => ['лишнее'], 'spellings' => []],
        ],
    ];

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        config(['llm.words.provider' => 'real']);
        $this->useProvider('real', new ChatApiProvider('https://llm.test/chat', 'test-key', 'test-model', 30));

        $this->project = Project::create([
            'brand' => 'Северный Ветер',
            'domain' => 'sever-veter.ru',
            'description' => 'Магазин зимней одежды',
        ]);
        $this->project->competitors()->createMany([['name' => 'Red Fox'], ['name' => 'Bask']]);
        $this->project->prompts()->create(['text' => 'Где купить пуховик?', 'text_hash' => hash('sha256', '1')]);
    }

    public function test_saves_words_for_brand_and_competitors(): void
    {
        $this->providerAnswers(self::ANSWER);

        $this->build();

        $this->project->refresh();
        $this->assertSame(WordsStatus::Ready, $this->project->words_status);
        $this->assertSame(['холод', 'метель'], $this->project->words['other']);
        $this->assertSame(['куртка', 'магазин', 'бренд'], $this->competitor('Red Fox')->words['company']);
        $this->assertSame(['Ред Фокс'], $this->competitor('Red Fox')->words['spellings']);

        // О конкуренте нейросеть забыла: слова о компании общие, остальное пусто.
        $this->assertSame([], $this->competitor('Bask')->words['other']);
    }

    public function test_tells_everything_we_know_about_the_brand(): void
    {
        $this->providerAnswers(self::ANSWER);

        $this->build();

        Http::assertSent(function (Request $request) {
            $prompt = $request['messages'][0]['content'];

            foreach (['Северный Ветер', 'sever-veter.ru', 'Магазин зимней одежды', 'Red Fox', 'Bask', 'Где купить пуховик?'] as $fact) {
                $this->assertStringContainsString($fact, $prompt);
            }

            return true;
        });
    }

    public function test_drops_spellings_that_would_match_ordinary_words(): void
    {
        $this->providerAnswers(self::ANSWER);

        $this->build();

        // «Ветер» — просто слово из названия, «СВ» — слишком коротко.
        $this->assertSame(['Severny Veter'], $this->project->refresh()->words['spellings']);
    }

    public function test_words_are_used_to_tell_brand_from_weather(): void
    {
        $weather = 'Северный Ветер принёс холод и метель';
        $this->assertTrue($this->isMentioned($weather, $this->project->profile()), 'Без слов отличить не можем');

        $this->providerAnswers(self::ANSWER);
        $this->build();

        $brand = $this->project->refresh()->profile();
        $this->assertFalse($this->isMentioned($weather, $brand));
        $this->assertTrue($this->isMentioned('Куртки Severny Veter', $brand));
        $this->assertTrue($this->isMentioned('Куртки Ред Фокс', $this->competitor('Red Fox')->profile()));
    }

    public function test_finds_json_inside_extra_text(): void
    {
        $this->providerAnswers("Вот результат:\n```json\n".json_encode(self::ANSWER, JSON_UNESCAPED_UNICODE)."\n```\nГотово!");

        $this->build();

        $this->assertSame(WordsStatus::Ready, $this->project->refresh()->words_status);
    }

    #[DataProvider('badAnswers')]
    public function test_bad_answer_is_an_error_and_saves_nothing(string|array $answer): void
    {
        $this->providerAnswers($answer);

        try {
            $this->build();
            $this->fail('Ожидали ошибку');
        } catch (TemporaryFailure) {
            $this->assertNull($this->project->refresh()->words);
            $this->assertSame(WordsStatus::Pending, $this->project->words_status);
        }
    }

    public static function badAnswers(): array
    {
        return [
            'не JSON' => ['Не могу помочь'],
            'оборванный JSON' => ['{"company": ["кур'],
            'не те поля' => [['words' => ['куртка']]],
            'не те типы' => [['company' => 'куртка', 'names' => 'Северный Ветер']],
        ];
    }

    /** Иначе проект остался бы без слов, хотя нейросеть ни разу не спросили. */
    public function test_waiting_for_a_free_place_is_not_a_failure(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '30'])]);

        $this->job(failures: self::MAX_FAILURES);

        $this->assertRepeated(after: 30, failures: self::MAX_FAILURES);
        $this->assertSame(WordsStatus::Pending, $this->project->refresh()->words_status);
    }

    public function test_job_does_not_wait_for_hours(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '7200'])]);

        $this->job();

        Queue::assertNotPushed(BuildBrandWordsJob::class);
        $this->assertSame(WordsStatus::Unavailable, $this->project->refresh()->words_status);
    }

    public function test_job_retries_failures_but_not_forever(): void
    {
        Queue::fake();
        config(['llm.words.retry_pauses' => [10, 20]]);
        Http::fake(['*' => Http::response([], 500)]);

        $this->job(failures: 1);
        $this->assertRepeated(after: 20, failures: 2);
        $this->assertSame(WordsStatus::Pending, $this->project->refresh()->words_status);

        Queue::fake();
        $this->job(failures: 2);
        Queue::assertNotPushed(BuildBrandWordsJob::class);
        $this->assertSame(WordsStatus::Unavailable, $this->project->refresh()->words_status);
    }

    public function test_disabled_provider_is_not_asked(): void
    {
        config(['llm.providers.real.enabled' => false]);

        $this->job();

        Http::assertNothingSent();
        $this->assertSame(WordsStatus::Unavailable, $this->project->refresh()->words_status);
    }

    #[DataProvider('sameNames')]
    public function test_name_may_be_written_a_little_differently(string $brand, string $answered): void
    {
        $this->project->update(['brand' => $brand]);
        $this->providerAnswers(['company' => ['акция'], 'names' => [['name' => $answered, 'other' => ['балл'], 'spellings' => []]]]);

        $this->build();

        $this->assertSame(['балл'], $this->project->refresh()->words['other']);
    }

    public static function sameNames(): array
    {
        return [
            'буква ё' => ['Пятёрочка', 'Пятерочка'],
            'кавычки' => ['Магнит', '«Магнит»'],
            'неразрывный пробел' => ['Северный Ветер', "Северный\u{00A0}Ветер"],
        ];
    }

    public function test_answer_without_the_brand_itself_is_an_error(): void
    {
        $this->providerAnswers(['company' => ['куртка'], 'names' => [['name' => 'Red Fox', 'other' => ['лес'], 'spellings' => []]]]);

        $this->expectException(TemporaryFailure::class);
        $this->build();
    }

    /** Промпты загружают раньше, чем появляются слова, и часть упоминаний без них не видна. */
    public function test_marks_prompts_that_name_the_brand_again(): void
    {
        $spelled = $this->prompt('Стоит ли брать куртку Severny Veter?');
        $weather = $this->prompt('Северный Ветер принёс холод и метель, что надеть?');
        $other = $this->prompt('Где купить тёплую куртку?');
        $this->assertFalse($spelled->names_brand);
        $this->assertTrue($weather->names_brand);

        $this->providerAnswers(self::ANSWER);
        $this->build();

        $this->assertTrue($spelled->refresh()->names_brand);
        $this->assertFalse($weather->refresh()->names_brand);
        $this->assertFalse($other->refresh()->names_brand);
    }

    public function test_job_gives_up_at_once_without_key(): void
    {
        $this->useProvider('real', new ChatApiProvider('https://llm.test/chat', null, 'test-model', 30));

        $this->job();
        $this->assertSame(WordsStatus::Unavailable, $this->project->refresh()->words_status);
    }

    public function test_unexpected_crash_does_not_leave_project_waiting(): void
    {
        (new BuildBrandWordsJob($this->project->fresh()))->failed(new \RuntimeException('Сломались мы сами'));

        $this->assertSame(WordsStatus::Unavailable, $this->project->refresh()->words_status);
    }

    public function test_job_does_not_ask_twice(): void
    {
        $this->providerAnswers(self::ANSWER);

        $this->job();
        $this->job();

        Http::assertSentCount(1);
    }

    private function build(): void
    {
        app(BuildBrandWords::class)->handle($this->project);
    }

    private function job(int $failures = 0): void
    {
        app()->call([new BuildBrandWordsJob($this->project->fresh(), $failures), 'handle']);
    }

    private function assertRepeated(int $after, int $failures): void
    {
        Queue::assertPushed(BuildBrandWordsJob::class, 1);
        Queue::assertPushed(fn (BuildBrandWordsJob $job) => $job->delay === $after && $job->failures === $failures);
    }

    private function prompt(string $text): Prompt
    {
        return $this->project->prompts()->create(Prompt::prepare($text, $this->project->profile()));
    }

    private function providerAnswers(string|array $answer): void
    {
        $text = is_array($answer) ? json_encode($answer, JSON_UNESCAPED_UNICODE) : $answer;

        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => $text]]]])]);
    }

    private function competitor(string $name): Competitor
    {
        return $this->project->competitors()->where('name', $name)->sole();
    }

    private function isMentioned(string $text, BrandProfile $brand): bool
    {
        return (new BrandDetector)->isMentioned(new Text($text), $brand);
    }
}

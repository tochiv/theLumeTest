<?php

namespace Tests\Feature\Api;

use App\Actions\DispatchRequests;
use App\Actions\StartMeasurement;
use App\Enums\RequestStatus;
use App\Llm\Exceptions\RequestRejected;
use App\Llm\LlmResponse;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\ProviderRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeProvider;
use Tests\TestCase;

/**
 * Пример посчитан вручную. Четыре вопроса, четвёртый сам называет бренд:
 *
 *            Вопрос 1            Вопрос 2          Вопрос 3   О бренде
 *   groq     бренд, Bask, vc     Red Fox, vc       ошибка     бренд
 *   stub     Bask, vc            Bask, otzovik     ждёт       ответ ещё не разобран
 */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Measurement $measurement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = $this->createProject(['Вопрос 1', 'Вопрос 2', 'Вопрос 3', 'Что скажешь о Северном Ветре?']);
        $this->project->competitors()->createMany([['name' => 'Bask'], ['name' => 'Red Fox'], ['name' => 'Спортмастер']]);
        $this->measurement = $this->project->measurements()->create(['key' => 'декабрь']);

        $this->answered('groq', 0, brand: true, competitors: ['Bask'], domains: ['vc.ru']);
        $this->answered('groq', 1, brand: false, competitors: ['Red Fox'], domains: ['vc.ru']);
        $this->request('groq', 2, RequestStatus::Failed, 'HTTP 500');
        $this->answered('groq', 3, brand: true);

        $this->answered('stub', 0, brand: false, competitors: ['Bask'], domains: ['vc.ru']);
        $this->answered('stub', 1, brand: false, competitors: ['Bask'], domains: ['otzovik.com']);
        $this->request('stub', 2, RequestStatus::Pending);
        $this->answered('stub', 3, brand: null);
    }

    public function test_visibility_of_the_brand_for_each_provider(): void
    {
        $this->report()->assertJsonPath('data.providers', [
            [
                'provider' => 'groq',
                'requests' => 4,
                'waiting' => 0,
                'paused' => 0,
                'failed' => 1,
                // Ошибка в расчёт не входит: два ответа с брендом из трёх.
                'visibility' => ['responses' => 3, 'mentions' => 2, 'percent' => 66.67],
                // Без вопроса, который сам называет бренд: один ответ из двух.
                'unbranded' => ['responses' => 2, 'mentions' => 1, 'percent' => 50],
            ],
            [
                'provider' => 'stub',
                'requests' => 4,
                'waiting' => 1,
                'paused' => 0,
                'failed' => 0,
                'visibility' => ['responses' => 2, 'mentions' => 0, 'percent' => 0],
                'unbranded' => ['responses' => 2, 'mentions' => 0, 'percent' => 0],
            ],
        ]);
    }

    public function test_top_competitors(): void
    {
        // Всего разобрано пять ответов. Спортмастера не назвал никто.
        $this->report()->assertJsonPath('data.competitors', [
            ['name' => 'Bask', 'visibility' => ['responses' => 5, 'mentions' => 3, 'percent' => 60]],
            ['name' => 'Red Fox', 'visibility' => ['responses' => 5, 'mentions' => 1, 'percent' => 20]],
        ]);
    }

    public function test_top_sources(): void
    {
        $this->report()->assertJsonPath('data.sources', [
            ['domain' => 'vc.ru', 'responses' => 3],
            ['domain' => 'otzovik.com', 'responses' => 1],
        ]);
    }

    public function test_failures_with_reasons(): void
    {
        $this->report()->assertJsonPath('data.failures', [
            ['provider' => 'groq', 'error' => 'HTTP 500', 'requests' => 1],
        ]);
    }

    public function test_progress(): void
    {
        $this->report()
            ->assertJsonPath('data.id', $this->measurement->id)
            ->assertJsonPath('data.key', 'декабрь')
            ->assertJsonPath('data.brand', 'Северный Ветер')
            ->assertJsonPath('data.progress', [
                'finished' => false,
                'requests' => 8,
                'waiting' => 1,
                'paused' => 0,
                'failed' => 1,
                'unparsed' => 1,
            ]);
    }

    /** Иначе замер с выключенной нейросетью не закончился бы никогда. */
    public function test_disabled_provider_does_not_hold_the_measurement(): void
    {
        $this->measurement->responses()->whereNull('parsed_at')->update(['parsed_at' => now()]);
        config(['llm.providers.stub.enabled' => false]);

        $this->report()
            ->assertJsonPath('data.progress', [
                'finished' => true,
                'requests' => 8,
                'waiting' => 0,
                'paused' => 1,
                'failed' => 1,
                'unparsed' => 0,
            ])
            ->assertJsonPath('data.providers.1.paused', 1);

        config(['llm.providers.stub.enabled' => true]);
        $this->report()->assertJsonPath('data.progress.finished', false)->assertJsonPath('data.progress.waiting', 1);
    }

    public function test_top_is_limited(): void
    {
        config(['measurement.report_top' => 1]);

        $report = $this->report();

        $this->assertCount(1, $report->json('data.competitors'));
        $this->assertCount(1, $report->json('data.sources'));
    }

    public function test_other_measurements_do_not_mix_in(): void
    {
        $before = $this->report()->json('data');

        $this->measurement = $this->project->measurements()->create(['key' => 'январь']);
        $this->answered('groq', 0, brand: true, competitors: ['Спортмастер'], domains: ['other.ru']);

        $this->measurement = Measurement::firstWhere('key', 'декабрь');
        $this->assertSame($before, $this->report()->json('data'));
    }

    public function test_just_started_measurement_has_no_visibility_yet(): void
    {
        $this->measurement = $this->project->measurements()->create(['key' => 'январь']);
        $this->request('stub', 0, RequestStatus::Pending);

        $this->report()
            ->assertJsonPath('data.progress.finished', false)
            ->assertJsonPath('data.providers.0.visibility.percent', null)
            ->assertJsonPath('data.providers.0.unbranded.percent', null)
            ->assertJsonPath('data.competitors', [])
            ->assertJsonPath('data.sources', [])
            ->assertJsonPath('data.failures', []);
    }

    public function test_answers_sent_to_parsing_again_are_not_counted_until_parsed(): void
    {
        $this->measurement->responses()->update(['parsed_at' => null]);

        $this->report()
            ->assertJsonPath('data.progress.unparsed', 6)
            ->assertJsonPath('data.providers.0.visibility.mentions', 0)
            ->assertJsonPath('data.competitors', [])
            ->assertJsonPath('data.sources', []);
    }

    public function test_report_of_a_real_measurement(): void
    {
        // Иначе диспетчер возьмётся и за незаконченный запрос из примера.
        $this->measurement->delete();

        $this->useProviders([
            'groq' => new FakeProvider(array_fill(0, 4, new RequestRejected('Неверная модель'))),
            'stub' => new FakeProvider([
                new LlmResponse('Советую Северный Ветер и Bask, обзор на https://vc.ru/1', 'модель'),
                new LlmResponse('Завтра ожидается северный ветер', 'модель', ['https://pogoda.ru/1']),
            ]),
        ]);

        $this->measurement = app(StartMeasurement::class)->handle($this->project->fresh(), 'настоящий');
        app(DispatchRequests::class)->handle();

        $this->report()
            ->assertJsonPath('data.progress.finished', true)
            ->assertJsonPath('data.providers.0.failed', 4)
            ->assertJsonPath('data.providers.1.visibility', ['responses' => 4, 'mentions' => 1, 'percent' => 25])
            ->assertJsonPath('data.competitors.0', ['name' => 'Bask', 'visibility' => ['responses' => 4, 'mentions' => 1, 'percent' => 25]])
            ->assertJsonPath('data.sources.*.domain', ['pogoda.ru', 'vc.ru'])
            ->assertJsonPath('data.failures.0', ['provider' => 'groq', 'error' => 'Неверная модель', 'requests' => 4]);
    }

    public function test_unknown_measurement(): void
    {
        $this->getJson('/api/measurements/999/report')->assertNotFound()->assertExactJson(['message' => 'Не найдено']);
    }

    public function test_start_tells_where_the_report_is(): void
    {
        $this->useProvider('stub', new FakeProvider);

        $url = $this->postJson("/api/projects/{$this->project->id}/measurements", ['key' => 'новый'])->json('data.report');

        $this->getJson($url)->assertOk()->assertJsonPath('data.key', 'новый');
    }

    private function report()
    {
        return $this->getJson("/api/measurements/{$this->measurement->id}/report")->assertOk();
    }

    /** Ответ нейросети. Если $brand не указан, ответ ещё не разобран. */
    private function answered(string $provider, int $prompt, ?bool $brand, array $competitors = [], array $domains = []): void
    {
        $response = $this->request($provider, $prompt, RequestStatus::Done)->response()->create([
            'measurement_id' => $this->measurement->id,
            'provider' => $provider,
            'model' => 'модель',
            'text' => 'Ответ',
            'brand_mentioned' => $brand,
            'parsed_at' => $brand === null ? null : now(),
        ]);

        $response->competitors()->attach($this->project->competitors()->whereIn('name', $competitors)->pluck('id'));
        $response->domains()->createMany(array_map(fn (string $domain) => ['domain' => $domain], $domains));
    }

    private function request(string $provider, int $prompt, RequestStatus $status, ?string $error = null): ProviderRequest
    {
        return $this->measurement->requests()->create([
            'prompt_id' => $this->project->prompts()->orderBy('id')->pluck('id')[$prompt],
            'provider' => $provider,
            'status' => $status,
            'last_error' => $error,
        ]);
    }
}

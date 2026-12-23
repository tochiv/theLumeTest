<?php

namespace Tests\Feature\Api;

use App\Enums\ImportStatus;
use App\Models\Measurement;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeProvider;
use Tests\TestCase;

class StartMeasurementApiTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useProvider('stub', new FakeProvider);
        $this->project = $this->createProject();
    }

    public function test_starts_measurement(): void
    {
        $this->postJson($this->url(), ['key' => 'декабрь'])
            ->assertCreated()
            ->assertJsonPath('data.id', Measurement::sole()->id)
            ->assertJsonPath('data.project_id', $this->project->id)
            ->assertJsonPath('data.key', 'декабрь')
            ->assertJsonPath('data.requests', 2);
    }

    public function test_same_key_returns_the_same_measurement(): void
    {
        $id = $this->postJson($this->url(), ['key' => 'декабрь'])->json('data.id');

        $this->postJson($this->url(), ['key' => 'декабрь'])
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.requests', 2);
    }

    public function test_key_is_optional(): void
    {
        $this->travelTo('2026-12-22 15:00:00');

        $this->postJson($this->url())->assertCreated()->assertJsonPath('data.key', '2026-12-22');
    }

    public function test_key_must_fit(): void
    {
        $this->postJson($this->url(), ['key' => str_repeat('x', 101)])->assertJsonValidationErrors('key');
    }

    public function test_says_why_it_cannot_start(): void
    {
        $this->project->prompts()->delete();

        $this->postJson($this->url())->assertConflict()->assertExactJson(['message' => 'В проекте нет промптов']);
    }

    public function test_waits_for_the_running_import(): void
    {
        $this->project->imports()->create(['path' => 'x.txt', 'status' => ImportStatus::Processing]);

        $this->postJson($this->url())->assertConflict();
    }

    /** Если Redis потерял задачу, импорт навсегда остался бы незаконченным. Новая загрузка это исправляет. */
    public function test_lost_import_does_not_block_after_a_new_one(): void
    {
        $this->project->imports()->create(['path' => 'lost.txt', 'status' => ImportStatus::Pending]);
        $this->project->imports()->create(['path' => 'new.txt', 'status' => ImportStatus::Done]);

        $this->postJson($this->url())->assertCreated();
    }

    public function test_unknown_ids(): void
    {
        $this->postJson('/api/projects/999/measurements')->assertNotFound()->assertExactJson(['message' => 'Не найдено']);
        $this->getJson('/api/imports/999')->assertNotFound()->assertExactJson(['message' => 'Не найдено']);
        $this->getJson('/api/nothing')->assertNotFound()->assertExactJson(['message' => 'Не найдено']);
    }

    private function url(): string
    {
        return "/api/projects/{$this->project->id}/measurements";
    }
}

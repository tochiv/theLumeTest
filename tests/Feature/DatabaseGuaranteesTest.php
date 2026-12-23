<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\Prompt;
use App\Models\ProviderRequest;
use App\Models\ProviderResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseGuaranteesTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Prompt $prompt;

    private Measurement $measurement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::create(['brand' => 'Северный Ветер', 'domain' => 'sever-veter.ru']);
        $this->prompt = $this->project->prompts()->create($this->promptData('Где купить куртку?'));
        $this->measurement = $this->project->measurements()->create(['key' => '2026-12-22']);
    }

    public function test_new_request_is_ready_to_be_dispatched(): void
    {
        $request = $this->ask('stub')->fresh();

        $this->assertSame(RequestStatus::Pending, $request->status);
        $this->assertSame(0, $request->error_count);
        $this->assertNotNull($request->available_at);
    }

    public function test_one_prompt_can_be_sent_to_two_providers(): void
    {
        $this->ask('groq');
        $this->ask('stub');

        $this->assertSame(2, $this->measurement->requests()->count());
    }

    public function test_same_question_to_same_provider_is_rejected(): void
    {
        $this->ask('stub');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->ask('stub');
    }

    public function test_second_response_to_one_request_is_rejected(): void
    {
        $request = $this->ask('stub');
        $answer = ['measurement_id' => $this->measurement->id, 'provider' => 'stub', 'model' => 'stub', 'text' => 'Ответ'];
        $request->response()->create($answer);

        $this->expectException(UniqueConstraintViolationException::class);
        $request->response()->create($answer);
    }

    public function test_response_keeps_sources_named_by_the_provider(): void
    {
        $response = $this->ask('stub')->response()->create([
            'measurement_id' => $this->measurement->id,
            'provider' => 'stub',
            'model' => 'stub',
            'text' => 'Ответ',
            'sources' => ['https://vc.ru/1'],
        ]);

        $this->assertSame(['https://vc.ru/1'], $response->fresh()->sources);
    }

    public function test_same_measurement_key_is_rejected_within_project(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);
        $this->project->measurements()->create(['key' => '2026-12-22']);
    }

    public function test_same_prompt_is_rejected_within_project_only(): void
    {
        $other = Project::create(['brand' => 'Ромашка', 'domain' => 'romashka.ru']);
        $other->prompts()->create($this->promptData('Где купить куртку?'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->project->prompts()->create($this->promptData('Где купить куртку?'));
    }

    public function test_project_is_deleted_with_everything_it_has(): void
    {
        $this->ask('stub')->response()->create([
            'measurement_id' => $this->measurement->id, 'provider' => 'stub', 'model' => 'stub', 'text' => 'Ответ',
        ]);

        $this->project->delete();

        $this->assertSame([0, 0, 0], [Prompt::count(), ProviderRequest::count(), ProviderResponse::count()]);
    }

    private function ask(string $provider): ProviderRequest
    {
        return $this->measurement->requests()->create(['prompt_id' => $this->prompt->id, 'provider' => $provider]);
    }

    /** @return array{text: string, text_hash: string} */
    private function promptData(string $text): array
    {
        return ['text' => $text, 'text_hash' => hash('sha256', $text)];
    }
}

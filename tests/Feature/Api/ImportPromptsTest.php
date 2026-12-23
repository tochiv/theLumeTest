<?php

namespace Tests\Feature\Api;

use App\Actions\ImportPrompts;
use App\Enums\ImportStatus;
use App\Jobs\ImportPromptsJob;
use App\Models\Project;
use App\Models\Prompt;
use App\Models\PromptImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ImportPromptsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->project = $this->createProject([]);
    }

    public function test_file_is_accepted_at_once_and_processed_later(): void
    {
        Queue::fake();

        $this->upload("Вопрос 1\nВопрос 2")
            ->assertAccepted()
            ->assertJsonPath('data.id', PromptImport::sole()->id)
            ->assertJsonPath('data.status', 'pending');

        $this->assertSame(0, $this->project->prompts()->count());
        Storage::disk('local')->assertExists(PromptImport::sole()->path);
        Queue::assertPushedOn('background', ImportPromptsJob::class);
    }

    public function test_imports_prompts_and_shows_the_result(): void
    {
        $this->upload("\u{FEFF}Где купить куртку?\r\n\r\n  Какой пуховик выбрать?  \r\nГде купить куртку?\r\n".str_repeat('я', 2001)."\r\nЧто скажешь о Северном Ветре?");

        $import = PromptImport::sole();
        $this->getJson("/api/imports/{$import->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.rows_read', 5)
            ->assertJsonPath('data.rows_added', 3)
            ->assertJsonPath('data.rows_skipped', 1)
            ->assertJsonPath('data.error', null);

        $this->assertSame(
            ['Где купить куртку?', 'Какой пуховик выбрать?', 'Что скажешь о Северном Ветре?'],
            $this->project->prompts()->orderBy('id')->pluck('text')->all(),
        );
        $this->assertSame([false, false, true], $this->project->prompts()->orderBy('id')->pluck('names_brand')->all());
    }

    public function test_uploaded_file_is_removed_after_import(): void
    {
        $this->upload('Вопрос');

        Storage::disk('local')->assertMissing(PromptImport::sole()->path);
    }

    public function test_same_file_again_adds_nothing(): void
    {
        $this->upload("Вопрос 1\nВопрос 2");
        $this->upload("Вопрос 1\nВопрос 2\nВопрос 3");

        $this->assertSame(3, $this->project->prompts()->count());
        $this->assertSame(1, PromptImport::latest('id')->first()->rows_added);
    }

    public function test_more_rows_than_one_chunk(): void
    {
        config(['import.chunk' => 10]);

        $this->upload(implode("\n", array_map(fn (int $i) => "Вопрос {$i}", range(1, 35))));

        $this->assertSame(35, $this->project->prompts()->count());
        $this->assertSame([35, 35], [PromptImport::sole()->rows_read, PromptImport::sole()->rows_added]);
    }

    public function test_wrong_encoding_is_explained(): void
    {
        $this->upload("Good line\n".mb_convert_encoding('Где купить куртку?', 'Windows-1251', 'UTF-8'));

        $import = PromptImport::sole();
        $this->assertSame(ImportStatus::Failed, $import->status);
        $this->assertSame('Строка 2 не в кодировке UTF-8. Пересохраните файл в UTF-8 и загрузите снова.', $import->error);
        $this->assertSame(0, $this->project->prompts()->count(), 'Половина файла не должна остаться в проекте');
        Storage::disk('local')->assertMissing($import->path);
    }

    /** Redis может отдать задачу второй раз, например если пропал в момент, когда она заканчивалась. */
    public function test_job_that_comes_twice_does_not_spoil_a_finished_import(): void
    {
        $this->upload("Вопрос 1\nВопрос 2");

        app()->call([new ImportPromptsJob(PromptImport::sole()), 'handle']);

        $import = PromptImport::sole();
        $this->assertSame(ImportStatus::Done, $import->status);
        $this->assertSame(2, $import->rows_read);
    }

    public function test_unexpected_failure_does_not_leave_import_running(): void
    {
        $import = $this->project->imports()->create(['path' => 'x.txt', 'status' => ImportStatus::Processing]);

        (new ImportPromptsJob($import))->failed(new RuntimeException('Внутренние подробности'));

        $this->assertSame(ImportStatus::Failed, $import->refresh()->status);
        $this->assertStringNotContainsString('Внутренние подробности', $import->error);
    }

    public function test_retry_after_a_crash_continues_without_duplicates(): void
    {
        Queue::fake();
        $this->upload("Вопрос 1\nВопрос 2\nВопрос 3");
        $import = PromptImport::sole();

        // Прошлая попытка успела добавить первый промпт и упала.
        $this->project->prompts()->create(Prompt::prepare('Вопрос 1', $this->project->profile()));
        $import->update(['status' => ImportStatus::Processing, 'rows_read' => 1, 'rows_added' => 1]);

        app(ImportPrompts::class)->handle($import);

        $this->assertSame(3, $this->project->prompts()->count());
        $this->assertSame([3, 3], [$import->rows_read, $import->rows_added]);
    }

    public function test_rejects_wrong_files(): void
    {
        config(['import.max_size_kb' => 1]);

        $this->postJson($this->url())->assertJsonValidationErrors('file');
        $this->upload('x', 'prompts.exe')->assertJsonValidationErrors('file');
        $this->upload(str_repeat('x', 2000))->assertJsonValidationErrors('file');

        $this->assertSame(0, PromptImport::count());
    }

    public function test_job_has_time_to_finish_before_it_is_given_out_again(): void
    {
        $job = new ImportPromptsJob(new PromptImport);

        $this->assertLessThan(config('queue.connections.redis-long.retry_after'), $job->timeout);
    }

    private function upload(string $content, string $name = 'prompts.txt')
    {
        return $this->post($this->url(), ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json']);
    }

    private function url(): string
    {
        return "/api/projects/{$this->project->id}/prompts/import";
    }
}

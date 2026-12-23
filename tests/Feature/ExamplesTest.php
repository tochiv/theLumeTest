<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Примеры из README должны работать. */
class ExamplesTest extends TestCase
{
    use RefreshDatabase;

    public function test_example_files_are_accepted_by_the_api(): void
    {
        Storage::fake('local');

        $id = $this->postJson('/api/projects', json_decode(file_get_contents(base_path('examples/project.json')), true))
            ->assertCreated()
            ->json('data.id');

        $prompts = UploadedFile::fake()->createWithContent('prompts.txt', file_get_contents(base_path('examples/prompts.txt')));
        $this->post("/api/projects/{$id}/prompts/import", ['file' => $prompts])->assertAccepted();

        $this->assertSame(10, Project::sole()->prompts()->count());
    }

    public function test_demo_project_can_be_created_twice(): void
    {
        $this->seed();
        $this->seed();

        $project = Project::sole();
        $this->assertSame([3, 10], [$project->competitors()->count(), $project->prompts()->count()]);
        $this->assertSame(1, $project->prompts()->where('names_brand', true)->count());
    }
}

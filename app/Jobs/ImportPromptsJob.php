<?php

namespace App\Jobs;

use App\Actions\ImportPrompts;
use App\Enums\ImportStatus;
use App\Imports\InvalidPromptFile;
use App\Models\PromptImport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class ImportPromptsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    public int $timeout;

    public function __construct(public readonly PromptImport $import)
    {
        $this->timeout = config('import.timeout');
        $this->onConnection('redis-long')->onQueue('background');
    }

    public function handle(ImportPrompts $prompts): void
    {
        // Redis мог отдать задачу второй раз, когда файл уже загружен и удалён.
        if (! $this->import->isRunning()) {
            return;
        }

        try {
            $prompts->handle($this->import);
        } catch (InvalidPromptFile $e) {
            $this->fail($e);
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->import->update([
            'status' => ImportStatus::Failed,
            'error' => $e instanceof InvalidPromptFile ? $e->getMessage() : __('import.failed'),
        ]);

        // В обоих случаях просим загрузить файл ещё раз, старый больше не нужен.
        Storage::delete($this->import->path);
    }
}

<?php

namespace App\Actions;

use App\Enums\ImportStatus;
use App\Imports\InvalidPromptFile;
use App\Imports\PromptFile;
use App\Models\Prompt;
use App\Models\PromptImport;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;

/** Переносит промпты из файла в базу пачками. Повторять безопасно: существующие промпты база пропустит. */
final class ImportPrompts
{
    /** @throws InvalidPromptFile */
    public function handle(PromptImport $import): void
    {
        $file = new PromptFile(Storage::path($import->path), config('import.max_prompt_length'));

        // Сначала весь файл: из-за ошибки в середине в проекте не должна остаться половина промптов.
        $file->validate();

        // Счётчик добавленных не обнуляем: прошлая попытка могла упасть на середине файла.
        $import->update(['status' => ImportStatus::Processing, 'rows_read' => 0, 'rows_skipped' => 0]);

        LazyCollection::make(fn () => $file->prompts())
            ->chunk(config('import.chunk'))
            ->each(fn (LazyCollection $chunk) => $this->save($import, $chunk->all()));

        $import->update(['status' => ImportStatus::Done]);

        Storage::delete($import->path);
    }

    /** @param array<string|null> $lines */
    private function save(PromptImport $import, array $lines): void
    {
        // Перечитываем проект на каждой пачке: пока идёт импорт, слова для бренда могут как раз появиться.
        $brand = $import->project()->first()->profile();
        $prompts = array_filter($lines, is_string(...));

        $added = Prompt::insertOrIgnore(array_map(
            fn (string $text) => ['project_id' => $import->project_id, ...Prompt::prepare($text, $brand)],
            $prompts,
        ));

        $import->update([
            'rows_read' => $import->rows_read + count($lines),
            'rows_added' => $import->rows_added + $added,
            'rows_skipped' => $import->rows_skipped + count($lines) - count($prompts),
        ]);
    }
}

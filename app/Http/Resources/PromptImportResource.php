<?php

namespace App\Http\Resources;

use App\Models\PromptImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;

/** @mixin PromptImport */
final class PromptImportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'status' => $this->status,
            // Прочитано непустых строк, из них добавлено и пропущено как слишком длинные. Остальные — повторы.
            'rows_read' => $this->rows_read,
            'rows_added' => $this->rows_added,
            'rows_skipped' => $this->rows_skipped,
            'error' => $this->error,
        ];
    }

    /** На новый импорт отвечаем 202 «принято»: файл сохранён, а обработает его фоновая задача. */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        if ($this->wasRecentlyCreated) {
            $response->setStatusCode(Response::HTTP_ACCEPTED);
        }
    }
}

<?php

namespace App\Models;

use App\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['path', 'status', 'rows_read', 'rows_added', 'rows_skipped', 'error'])]
class PromptImport extends Model
{
    private const RUNNING = [ImportStatus::Pending, ImportStatus::Processing];

    /** Те же значения по умолчанию, что в таблице, чтобы не перечитывать запись сразу после создания. */
    protected $attributes = [
        'status' => ImportStatus::Pending->value,
        'rows_read' => 0,
        'rows_added' => 0,
        'rows_skipped' => 0,
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, self::RUNNING, true);
    }

    /** Загрузка прервалась, но часть промптов уже попала в проект. */
    public function isPartial(): bool
    {
        return $this->status === ImportStatus::Failed && $this->rows_added > 0;
    }

    #[Scope]
    protected function running(Builder $query): void
    {
        $query->whereIn('status', self::RUNNING);
    }

    protected function casts(): array
    {
        return ['status' => ImportStatus::class];
    }
}

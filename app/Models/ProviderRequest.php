<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Один вопрос одному провайдеру. */
#[Fillable(['prompt_id', 'provider', 'status', 'available_at', 'error_count', 'last_error', 'finished_at'])]
class ProviderRequest extends Model
{
    public const UPDATED_AT = null;

    public function measurement(): BelongsTo
    {
        return $this->belongsTo(Measurement::class);
    }

    public function prompt(): BelongsTo
    {
        return $this->belongsTo(Prompt::class);
    }

    public function response(): HasOne
    {
        return $this->hasOne(ProviderResponse::class);
    }

    /** Ждут очереди или уже у воркера. */
    #[Scope]
    protected function unfinished(Builder $query): void
    {
        $query->whereNotIn('status', [RequestStatus::Done, RequestStatus::Failed]);
    }

    #[Scope]
    protected function failed(Builder $query): void
    {
        $query->where('status', RequestStatus::Failed);
    }

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'available_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}

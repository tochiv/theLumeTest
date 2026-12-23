<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Сырой ответ нейросети и результат его разбора. */
#[Fillable(['measurement_id', 'provider', 'model', 'text', 'sources', 'brand_mentioned', 'parsed_at'])]
class ProviderResponse extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'responses';

    public function request(): BelongsTo
    {
        return $this->belongsTo(ProviderRequest::class, 'provider_request_id');
    }

    public function measurement(): BelongsTo
    {
        return $this->belongsTo(Measurement::class);
    }

    /** Конкуренты, которых нейросеть назвала в этом ответе. */
    public function competitors(): BelongsToMany
    {
        return $this->belongsToMany(Competitor::class, 'response_competitors', 'response_id');
    }

    /** Сайты, на которые опирался ответ. */
    public function domains(): HasMany
    {
        return $this->hasMany(ResponseSource::class, 'response_id');
    }

    #[Scope]
    protected function parsed(Builder $query): void
    {
        $query->whereNotNull('parsed_at');
    }

    #[Scope]
    protected function unparsed(Builder $query): void
    {
        $query->whereNull('parsed_at');
    }

    #[Scope]
    protected function mentionsBrand(Builder $query): void
    {
        $query->where('brand_mentioned', true);
    }

    /** Ответы на вопросы, которые сами бренд не называют. */
    #[Scope]
    protected function unbranded(Builder $query): void
    {
        $query->whereRelation('request.prompt', 'names_brand', false);
    }

    protected function casts(): array
    {
        return [
            'sources' => 'array',
            'brand_mentioned' => 'boolean',
            'parsed_at' => 'datetime',
        ];
    }
}

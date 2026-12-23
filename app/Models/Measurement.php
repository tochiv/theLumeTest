<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['key'])]
class Measurement extends Model
{
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ProviderRequest::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(ProviderResponse::class);
    }
}

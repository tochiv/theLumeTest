<?php

namespace App\Models;

use App\Parsing\BrandProfile;
use App\Parsing\BrandWords;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'domain', 'words'])]
class Competitor extends Model
{
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function profile(): BrandProfile
    {
        return new BrandProfile($this->name, $this->domain, new BrandWords(...$this->words ?? []));
    }

    protected function casts(): array
    {
        return ['words' => 'array'];
    }
}

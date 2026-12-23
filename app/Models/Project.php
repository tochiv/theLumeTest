<?php

namespace App\Models;

use App\Enums\WordsStatus;
use App\Parsing\BrandProfile;
use App\Parsing\BrandWords;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['brand', 'domain', 'description', 'words', 'words_status'])]
class Project extends Model
{
    public function competitors(): HasMany
    {
        return $this->hasMany(Competitor::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(PromptImport::class);
    }

    public function prompts(): HasMany
    {
        return $this->hasMany(Prompt::class);
    }

    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    public function profile(): BrandProfile
    {
        return new BrandProfile($this->brand, $this->domain, new BrandWords(...$this->words ?? []));
    }

    protected function casts(): array
    {
        return [
            'words' => 'array',
            'words_status' => WordsStatus::class,
        ];
    }
}

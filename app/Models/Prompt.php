<?php

namespace App\Models;

use App\Parsing\BrandDetector;
use App\Parsing\BrandProfile;
use App\Parsing\Text;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['text', 'text_hash', 'names_brand'])]
class Prompt extends Model
{
    public const UPDATED_AT = null;

    /**
     * Готовит промпт к записи в базу.
     *
     * @return array{text: string, text_hash: string, names_brand: bool}
     */
    public static function prepare(string $text, BrandProfile $brand): array
    {
        return [
            'text' => $text,
            'text_hash' => hash('sha256', $text),
            'names_brand' => self::namesBrand($text, $brand),
        ];
    }

    /** Назван ли бренд в самом вопросе. На такой вопрос нейросеть почти всегда повторит название. */
    public static function namesBrand(string $text, BrandProfile $brand): bool
    {
        return (new BrandDetector)->isMentioned(new Text($text), $brand);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    protected function casts(): array
    {
        return ['names_brand' => 'boolean'];
    }
}

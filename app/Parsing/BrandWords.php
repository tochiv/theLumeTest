<?php

namespace App\Parsing;

/** Слова, по которым бренд отличают от обычных слов. Составляет нейросеть, поэтому всё, кроме строк, отбрасываем. */
final readonly class BrandWords
{
    /** @var list<string> стоят рядом с компанией: «магазин», «скидка» */
    public array $company;

    /** @var list<string> стоят рядом, когда речь не о компании: «погода», «мороз» */
    public array $other;

    /** @var list<string> другие написания названия: «Найк» для Nike */
    public array $spellings;

    public function __construct(array $company = [], array $other = [], array $spellings = [])
    {
        $this->company = array_values(array_filter($company, is_string(...)));
        $this->other = array_values(array_filter($other, is_string(...)));
        $this->spellings = array_values(array_filter($spellings, is_string(...)));
    }

    /** @return array{company: list<string>, other: list<string>, spellings: list<string>} так слова лежат в базе */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}

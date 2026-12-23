<?php

namespace App\Words;

use App\Llm\Exceptions\TemporaryFailure;
use App\Parsing\BrandWords;
use App\Parsing\Text;

/** Ответ нейросети на WordsPrompt, проверенный и разобранный. */
final readonly class WordsAnswer
{
    private const SHORTEST_SPELLING = 3;

    /**
     * @param  array  $company  общие для всей отрасли слова
     * @param  array<string, array>  $byName  остальное, по названию
     */
    private function __construct(private array $company, private array $byName) {}

    /** @throws TemporaryFailure если ответ не в том виде: можно спросить ещё раз */
    public static function parse(string $text): self
    {
        // Нейросеть иногда добавляет к JSON пояснения, поэтому берём всё между первой и последней скобкой.
        $json = preg_match('/\{.*\}/s', $text, $match) === 1 ? json_decode($match[0], true) : null;

        if (! is_array($json['company'] ?? null) || ! is_array($json['names'] ?? null)) {
            throw new TemporaryFailure(__('words.bad_answer'));
        }

        $byName = [];

        foreach ($json['names'] as $item) {
            if (is_string($item['name'] ?? null)) {
                $byName[self::key($item['name'])] = array_filter($item, is_array(...));
            }
        }

        return new self($json['company'], $byName);
    }

    /** Есть ли в ответе слова для этого названия. */
    public function has(string $name): bool
    {
        return isset($this->byName[self::key($name)]);
    }

    public function for(string $name): BrandWords
    {
        $own = $this->byName[self::key($name)] ?? [];
        $words = new BrandWords($this->company, $own['other'] ?? [], $own['spellings'] ?? []);

        return new BrandWords(
            $words->company,
            $words->other,
            array_filter($words->spellings, fn (string $spelling) => $this->isSafe($spelling, $name)),
        );
    }

    /** Нейросеть может вернуть «Пятерочка» вместо «Пятёрочка» или добавить кавычки. Название от этого другим не стало. */
    private static function key(string $name): string
    {
        return implode(' ', (new Text($name))->forms());
    }

    /** Короткое написание или часть названия совпали бы с обычными словами. */
    private function isSafe(string $spelling, string $name): bool
    {
        $forms = (new Text($spelling))->forms();

        return mb_strlen(implode('', $forms)) >= self::SHORTEST_SPELLING
            && array_diff($forms, (new Text($name))->forms()) !== [];
    }
}

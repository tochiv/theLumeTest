<?php

namespace App\Parsing;

/** Находит в тексте все места, похожие на название. Решает, бренд ли это, уже BrandDetector. */
final class MentionFinder
{
    /** Между словами названия: пробел, дефис, кавычка, «Яндекс.Маркет», «H & M». Точка с пробелом — уже новое предложение. */
    private const GAP = '/^(?:[\h\x{AD}-]*[«„“"]?|[.&+\'’]|\h[&+]\h)$/u';

    /** После сокращения: «Сев. Ветер». */
    private const GAP_AFTER_ABBREVIATION = '/^\.[\h-]*$/u';

    /** «Сев.» — сокращение, а «С.» может быть чем угодно. */
    private const SHORTEST_ABBREVIATION = 3;

    /** Название из нескольких слов, написанное слитно. Короче бывают обычные сокращения: «C&A» и CA, «M&M's» и MMS. */
    private const SHORTEST_JOINED = 4;

    /** @return list<Spot> */
    public function find(Text $text, BrandProfile $brand): array
    {
        $spots = [];

        foreach ($brand->names as $name) {
            foreach ($text->tokens as $first => $token) {
                $last = $token->letter === $name->tokens[0]->letter ? $this->matchAt($text, $first, $name) : null;

                if ($last !== null) {
                    $spots[] = new Spot($this->style($text, $first, $last, $name), $text->wordsAround($first, $last));
                }
            }
        }

        return $spots;
    }

    /** Возвращает номер последнего слова названия или null, если название здесь не начинается. */
    private function matchAt(Text $text, int $first, Text $name): ?int
    {
        // Середина слитного слова, например «Магнит» в «СуперМагнит».
        if ($first > 0 && $text->isGluedToNext($first - 1)) {
            return null;
        }

        return $this->matchJoined($text, $first, $name) ?? $this->matchWordByWord($text, $first, $name);
    }

    private function matchJoined(Text $text, int $first, Text $name): ?int
    {
        $last = $first;
        $joined = $text->tokens[$first]->text;

        while ($text->isGluedToNext($last)) {
            $joined .= $text->tokens[++$last]->text;
        }

        if (count($name->tokens) > 1 && mb_strlen($joined) < self::SHORTEST_JOINED) {
            return null;
        }

        return WordForm::isFormOf($joined, implode('', array_column($name->tokens, 'text'))) ? $last : null;
    }

    private function matchWordByWord(Text $text, int $first, Text $name): ?int
    {
        $last = $first + count($name->tokens) - 1;
        $fullWords = 0;

        foreach ($name->tokens as $i => $word) {
            $index = $first + $i;

            if (! isset($text->tokens[$index])) {
                return null;
            }

            $isFull = $text->tokens[$index]->isFormOf($word);

            if (! $isFull && ! $this->isAbbreviation($text, $index, $word)) {
                return null;
            }

            if ($index < $last && ! $this->isGapInsideName($text->gapAfter($index), $name->gapAfter($i), $isFull)) {
                return null;
            }

            $fullWords += (int) $isFull;
        }

        return $fullWords > 0 && ! $text->isGluedToNext($last) ? $last : null;
    }

    /** @param string $gap что стоит между словами в тексте, а $expected — в самом названии */
    private function isGapInsideName(string $gap, string $expected, bool $afterFullWord): bool
    {
        if (! $afterFullWord) {
            return preg_match(self::GAP_AFTER_ABBREVIATION, $gap) === 1;
        }

        // «Вкусно — и точка», «re:Store»: такие знаки подходят, только если они есть в самом названии.
        return preg_match(self::GAP, $gap) === 1 || $this->plainGap($gap) === $this->plainGap($expected);
    }

    /** Тире и пробелы в тексте могут быть не такими, как в названии. */
    private function plainGap(string $gap): string
    {
        return preg_replace(['/[–—]/u', '/\h+/u'], ['-', ''], $gap);
    }

    private function isAbbreviation(Text $text, int $index, Token $word): bool
    {
        $short = $text->tokens[$index];

        return mb_strlen($short->text) >= self::SHORTEST_ABBREVIATION
            && str_starts_with($text->gapAfter($index), '.')
            && str_starts_with(mb_strtolower($word->text), mb_strtolower($short->text))
            // «Сев. Ветер» пишут с заглавной, а «дует на север. Ветер…» — это просто конец предложения.
            && ($short->hasCapital() || ! $word->hasCapital());
    }

    private function style(Text $text, int $first, int $last, Text $name): Style
    {
        $tokens = array_slice($text->tokens, $first, $last - $first + 1);

        if ($this->isJoined($text, $first, $last, $name) || $this->isQuoted($text, $first, $last)) {
            return Style::Certain;
        }

        // Латиница посреди русского текста почти всегда название: «закажите на lamoda».
        if ($text->hasCyrillic && $name->hasLatin && ! $name->hasCyrillic) {
            return Style::Name;
        }

        foreach (array_slice($tokens, 1) as $token) {
            if ($token->hasCapital()) {
                return Style::Name;
            }
        }

        if (! $tokens[0]->hasCapital()) {
            return Style::Ordinary;
        }

        return count($tokens) > 1
            ? $this->styleOfFirstCapital($text, $first, $last)
            : $this->styleOfOneWord($text, $first, $last);
    }

    /** «Северный ветер»: с заглавной только первое слово. */
    private function styleOfFirstCapital(Text $text, int $first, int $last): Style
    {
        return match (true) {
            ! $text->isSentenceStart($first) && ! $text->isAfterDash($first) => Style::Name,
            // «Золотое яблоко — сеть магазинов» может быть брендом, а «Северный ветер продувает куртку» нет.
            $text->endsItem($last) => Style::SentenceStart,
            default => Style::Ordinary,
        };
    }

    private function styleOfOneWord(Text $text, int $first, int $last): Style
    {
        return match (true) {
            ! $text->isSentenceStart($first) => Style::Name,
            $text->startsItem($first) && $text->endsItem($last) => Style::Item,
            default => Style::SentenceStart,
        };
    }

    private function isJoined(Text $text, int $first, int $last, Text $name): bool
    {
        // «северныйветер» — это название из двух слов, а «мегафон» для бренда «МегаФон» — просто слово.
        if ($first === $last) {
            return $name->hasSeparateWords();
        }

        for ($i = $first; $i < $last; $i++) {
            if (! $text->isGluedToNext($i)) {
                return false;
            }
        }

        return true;
    }

    private function isQuoted(Text $text, int $first, int $last): bool
    {
        return preg_match('/[«„“"‹][*_\[]*$/u', $text->gapBefore($first)) === 1
            && preg_match('/^[*_\]]*[»“”"›]/u', $text->gapAfter($last)) === 1;
    }
}

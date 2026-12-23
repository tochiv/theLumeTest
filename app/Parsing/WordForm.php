<?php

namespace App\Parsing;

/**
 * Приводит слово к общей форме, чтобы «Ветер» и «Ветра» или «скидка» и «скидкой» совпали.
 *
 * Это не грамматический разбор: обе стороны сравнения упрощаются одинаково, и нам важно только совпадение.
 */
final class WordForm
{
    private const ENDINGS = 'иями|ыми|ими|ами|ями|ией|иям|иях|ого|его|ому|ему|ый|ий|ой|ая|яя|ое|ее|ые|ие|ия|ии|ию|ью'
        .'|ым|им|ом|ем|ых|их|ую|юю|ей|ам|ям|ах|ях|а|я|о|е|у|ю|ы|и|ь';

    private const CONSONANTS = 'бвгджзклмнпрстфхцчшщ';

    public static function of(string $word): string
    {
        // Окончание отрезаем, только если от слова остаётся хотя бы три буквы.
        return self::withoutFleetingVowel(preg_replace('/^(.{3,}?)(?:'.self::ENDINGS.')$/u', '$1', self::plain($word)));
    }

    /**
     * Все общие формы, с которыми слово может встретиться в тексте. Второй раз не отрезаем окончание: «Газпром» похож на
     * слово с окончанием «-ом», но «Газпрома» — это «Газпром» и «-а».
     *
     * @return list<string>
     */
    public static function allOf(string $word): array
    {
        return [self::of($word), self::withoutFleetingVowel(self::plain($word))];
    }

    /** Может ли $word быть словом $base в каком-нибудь падеже. */
    public static function isFormOf(string $word, string $base): bool
    {
        return in_array(self::of($word), self::allOf($base), true);
    }

    private static function plain(string $word): string
    {
        return str_replace('ё', 'е', mb_strtolower($word));
    }

    /** Ветер — ветра, перекрёсток — перекрёстка. */
    private static function withoutFleetingVowel(string $word): string
    {
        return preg_replace('/^(.{2,}['.self::CONSONANTS.'])[ео](['.self::CONSONANTS.'])$/u', '$1$2', $word);
    }
}

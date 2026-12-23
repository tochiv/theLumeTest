<?php

namespace App\Parsing;

/** Решает, назван ли в тексте бренд или это обычные слова. */
final class BrandDetector
{
    /** На столько слов другого смысла должно быть больше, чем слов о компании, чтобы имя с заглавной не засчитать. */
    private const DOUBT = 2;

    public function __construct(private readonly MentionFinder $finder = new MentionFinder) {}

    public function isMentioned(Text $text, BrandProfile $brand): bool
    {
        foreach ($brand->domains as $domain) {
            if (Domain::appearsIn($domain, $text->raw)) {
                return true;
            }
        }

        foreach ($this->finder->find($text, $brand) as $spot) {
            if ($this->isBrand($spot, $brand)) {
                return true;
            }
        }

        return false;
    }

    private function isBrand(Spot $spot, BrandProfile $brand): bool
    {
        $company = $this->countWords($spot->wordsAround, $brand->companyWords);
        $other = $this->countWords($spot->wordsAround, $brand->otherWords);

        return match ($spot->style) {
            Style::Certain => true,
            // Одного слова мало: «зимой» есть в любом тексте про куртки.
            Style::Name => $other - $company < self::DOUBT,
            Style::Item => $company >= $other,
            Style::SentenceStart => $company > $other,
            // «Куртка защитит от северного ветра»: слово о компании есть, а бренда нет.
            Style::Ordinary => false,
        };
    }

    /** Сколько разных слов из списка встретилось рядом с названием. */
    private function countWords(array $around, array $list): int
    {
        return count(array_intersect(array_unique($around), $list));
    }
}

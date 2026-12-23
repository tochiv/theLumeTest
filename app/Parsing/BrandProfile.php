<?php

namespace App\Parsing;

/** Всё, что нужно для поиска бренда или конкурента в тексте. */
final readonly class BrandProfile
{
    private const SHORTEST_WORD = 3;

    /** @var list<Text> название и другие его написания */
    public array $names;

    /** @var list<string> */
    public array $domains;

    /** @var list<string> общие формы слов о компании */
    public array $companyWords;

    /** @var list<string> общие формы слов другого смысла */
    public array $otherWords;

    public function __construct(
        public string $name,
        public ?string $domain = null,
        BrandWords $words = new BrandWords,
    ) {
        $spellings = [$name, ...$words->spellings];

        // Название само бывает доменом, как Booking.com.
        $this->domains = array_values(array_unique(array_filter(
            array_map(Domain::normalize(...), [$domain, ...$spellings]),
        )));
        $this->names = array_values(array_filter(
            array_map(fn (string $spelling) => new Text($spelling), $spellings),
            fn (Text $name) => $name->tokens !== [],
        ));
        $this->companyWords = $this->usefulForms($words->company);
        $this->otherWords = $this->usefulForms($words->other);
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private function usefulForms(array $words): array
    {
        // Берём отдельные слова. Из фразы попали бы предлоги, а они есть в любом предложении.
        $words = array_filter($words, fn (string $word) => preg_match('~[\s/]~u', trim($word)) !== 1);
        $forms = [];

        foreach ((new Text(implode(' ', $words)))->tokens as $token) {
            if (mb_strlen($token->text) >= self::SHORTEST_WORD) {
                array_push($forms, ...WordForm::allOf($token->text));
            }
        }

        // Слова самого названия ничего не говорят о смысле.
        foreach ($this->names as $name) {
            foreach ($name->tokens as $token) {
                $forms = array_diff($forms, WordForm::allOf($token->text));
            }
        }

        return array_values(array_unique($forms));
    }
}

<?php

namespace App\Parsing;

final readonly class Token
{
    public string $form;

    /** Первая буква формы. По ней быстро отсеиваются слова, которые точно не подходят. */
    public string $letter;

    public function __construct(
        public string $text,
        public int $start,
        public int $end,
    ) {
        $this->form = WordForm::of($text);
        $this->letter = mb_substr($this->form, 0, 1);
    }

    public function hasCapital(): bool
    {
        return preg_match('/\p{Lu}/u', $this->text) === 1;
    }

    /** То же слово в другом падеже: «Ветра» для «Ветер». */
    public function isFormOf(self $word): bool
    {
        return $this->form === $word->form || WordForm::isFormOf($this->text, $word->text);
    }
}

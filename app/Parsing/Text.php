<?php

namespace App\Parsing;

/** Текст, разрезанный на слова. Режем один раз, а ищем в нём бренд и всех конкурентов. */
final readonly class Text
{
    /** Заглавная внутри слова начинает новое слово: «СеверныйВетер» — это «Северный» и «Ветер». */
    private const WORD = '/(?=[\p{L}\p{N}])[\p{Lu}\p{N}]*(?:(?!\p{Lu})[\p{L}\p{N}])*/u';

    /** Адрес без https: «blog.ru», «Лента.ру». */
    private const SITE = '\b[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)*\.(?:[a-z]{2,}|рф|ру)\b';

    /** Продолжение ссылки до пробела. Знаки препинания в конце не берём: они делят предложения. */
    private const LINK_REST = '\S*[^\s.,;:!?)\]}»"\'*]';

    /** Название внутри чужой ссылки упоминанием не считаем, даже без https: «blog.ru/sever-veter-review». */
    private const LINK = '~https?://'.self::LINK_REST.'|'.self::SITE.'(?:/'.self::LINK_REST.')?~iu';

    /** Дефисы, которые выглядят как обычный. Нейросети ставят их и в названиях, и в адресах. */
    private const HYPHENS = ["\u{2010}", "\u{2011}"];

    /** Перед пунктом списка, ячейкой или заголовком стоит разметка. */
    private const ITEM_START = '/[|•*_#]|\n\h*[–—+-]\h/u';

    /** После названия сразу конец пункта, скобка, двоеточие, тире или конец выделения. */
    private const ITEM_END = '/^(?:\*\*|__|[*_\]]*\h*(?:[\n|•(:–—]|-\h))/u';

    /** В таблицах нейросети переносят строки тегом. */
    private const LINE_BREAK = '~<br\s*/?>~i';

    public string $raw;

    public bool $hasCyrillic;

    public bool $hasLatin;

    /** @var list<Token> */
    public array $tokens;

    /** Текст, в котором ищем слова: без ссылок и с обычными переносами строк. */
    private string $clean;

    public function __construct(string $raw)
    {
        $this->raw = str_replace(self::HYPHENS, '-', mb_scrub($raw));
        $this->hasCyrillic = preg_match('/\p{Cyrillic}/u', $this->raw) === 1;
        $this->hasLatin = preg_match('/\p{Latin}/u', $this->raw) === 1;
        $this->clean = preg_replace([self::LINE_BREAK, self::LINK], ["\n", ' '], $this->raw);

        preg_match_all(self::WORD, $this->clean, $matches, PREG_OFFSET_CAPTURE);

        $this->tokens = array_map(
            fn (array $match) => new Token($match[0], $match[1], $match[1] + strlen($match[0])),
            $matches[0],
        );
    }

    /** @return list<string> общие формы всех слов */
    public function forms(): array
    {
        return array_column($this->tokens, 'form');
    }

    /** Что стоит между словом и предыдущим: пробел, кавычка, точка. */
    public function gapBefore(int $index): string
    {
        $from = $index > 0 ? $this->tokens[$index - 1]->end : 0;

        return substr($this->clean, $from, $this->tokens[$index]->start - $from);
    }

    public function gapAfter(int $index): string
    {
        $end = $this->tokens[$index]->end;

        return isset($this->tokens[$index + 1])
            ? substr($this->clean, $end, $this->tokens[$index + 1]->start - $end)
            : substr($this->clean, $end);
    }

    /** Написано ли слово слитно со следующим, как «Северный» в «СеверныйВетер». */
    public function isGluedToNext(int $index): bool
    {
        return isset($this->tokens[$index + 1]) && $this->gapAfter($index) === '';
    }

    /** Есть ли между словами пробел или дефис. В «МегаФон» и «О'КЕЙ» их нет. */
    public function hasSeparateWords(): bool
    {
        foreach (array_keys($this->tokens) as $index) {
            if (isset($this->tokens[$index + 1]) && preg_match('/[\h-]/u', $this->gapAfter($index)) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Может ли заглавная буква объясняться просто началом предложения, пункта списка или ячейки таблицы.
     */
    public function isSentenceStart(int $index): bool
    {
        if ($index === 0) {
            return true;
        }

        return $this->isListNumber($index - 1) || preg_match('/[.!?…:|•\n]/u', $this->gapBefore($index)) === 1;
    }

    /** «Утро – Северный ветер, 5 м/с»: после тире нейросети тоже начинают с заглавной. */
    public function isAfterDash(int $index): bool
    {
        return preg_match('/\h[–—-]\h/u', $this->gapBefore($index)) === 1;
    }

    /** Начинает ли слово пункт списка, ячейку таблицы или заголовок: «1. Магнит», «| Магнит», «## Магнит». */
    public function startsItem(int $index): bool
    {
        // Начало текста — это тоже начало строки.
        $gap = ($index === 0 ? "\n" : '').$this->gapBefore($index);

        return $this->isListNumber($index - 1) || preg_match(self::ITEM_START, $gap) === 1;
    }

    /** Стоит ли слово отдельно от того, что после него: «Магнит |», «Магнит (сеть)», «Магнит – Ленина, 5». */
    public function endsItem(int $index): bool
    {
        // Конец текста — это тоже конец строки.
        $gap = $this->gapAfter($index).(isset($this->tokens[$index + 1]) ? '' : "\n");

        return preg_match(self::ITEM_END, $gap) === 1;
    }

    /**
     * Остальные слова предложения, в котором стоят слова с $first по $last.
     *
     * @return list<string> общие формы слов
     */
    public function wordsAround(int $first, int $last): array
    {
        $forms = [];

        for ($i = $first; $i > 0 && ! $this->endsSentence($this->gapBefore($i)); $i--) {
            $forms[] = $this->tokens[$i - 1]->form;
        }

        for ($i = $last; isset($this->tokens[$i + 1]) && ! $this->endsSentence($this->gapAfter($i)); $i++) {
            $forms[] = $this->tokens[$i + 1]->form;
        }

        return $forms;
    }

    /** Номер пункта в начале строки: «1.», «1)», цифра в рамке. */
    private function isListNumber(int $index): bool
    {
        return isset($this->tokens[$index])
            && ctype_digit($this->tokens[$index]->text)
            && ($index === 0 || preg_match('/[\n|•]/u', $this->gapBefore($index)) === 1)
            && preg_match('/^(?:[.)]|\x{FE0F}?\x{20E3})/u', $this->gapAfter($index)) === 1;
    }

    private function endsSentence(string $gap): bool
    {
        return preg_match('/[.!?…]\S*\s|[•\n]/u', $gap) === 1;
    }
}

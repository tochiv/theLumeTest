<?php

namespace Tests\Unit\Parsing;

use App\Parsing\WordForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WordFormTest extends TestCase
{
    #[DataProvider('sameWord')]
    public function test_forms_of_one_word_are_equal(string ...$forms): void
    {
        $this->assertCount(1, array_unique(array_map(WordForm::of(...), $forms)), implode(', ', $forms));
    }

    public static function sameWord(): array
    {
        return [
            ['Ветер', 'ветра', 'ветру', 'ветром', 'ветре'],
            ['Северный', 'северного', 'северному', 'северным'],
            ['скидка', 'скидки', 'скидкой', 'скидку', 'скидкам', 'скидками'],
            ['акция', 'акции', 'акций', 'акцией', 'акциями'],
            ['сеть', 'сети', 'сетью'],
            ['рейс', 'рейса', 'рейсами'],
            ['Остров', 'острова', 'острове', 'островом'],
            ['Пятёрочка', 'пятерочки', 'Пятёрочек'],
            ['Дом', 'дома', 'доме'],
            ['Lamoda', 'lamoda', 'LAMODA'],
        ];
    }

    #[DataProvider('differentWords')]
    public function test_different_words_stay_different(string $first, string $second): void
    {
        $this->assertNotSame(WordForm::of($first), WordForm::of($second));
    }

    public static function differentWords(): array
    {
        return [
            ['ветер', 'вечер'],
            ['ветер', 'ветеран'],
            ['магнит', 'магнитофон'],
            ['дом', 'домовой'],
            ['ромашка', 'ромашковый'],
        ];
    }
}

<?php

namespace Tests\Unit\Parsing;

use App\Parsing\BrandDetector;
use App\Parsing\BrandProfile;
use App\Parsing\BrandWords;
use App\Parsing\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Настоящие ответы нейросети и настоящие слова, которые она составила. Кто назван в ответе, размечено вручную.
 *
 * missed — упоминания, которые мы осознанно пропускаем: конкурент назван только адресом сайта, а сайт не указан в проекте.
 */
class RealAnswersTest extends TestCase
{
    /** @param list<string> $mentioned */
    #[DataProvider('answers')]
    public function test_finds_exactly_who_is_mentioned(string $text, array $mentioned): void
    {
        $text = new Text($text);
        $found = array_filter(self::brands(), fn (BrandProfile $brand) => (new BrandDetector)->isMentioned($text, $brand));

        $this->assertEqualsCanonicalizing($mentioned, array_column($found, 'name'));
    }

    public static function answers(): array
    {
        $cases = [];

        foreach (self::fixture()['answers'] as $answer) {
            $cases["{$answer['question']} [{$answer['model']}]"] = [$answer['text'], $answer['mentioned']];
        }

        return $cases;
    }

    /** @return list<BrandProfile> */
    private static function brands(): array
    {
        return array_map(
            fn (array $brand) => new BrandProfile($brand['name'], $brand['domain'], new BrandWords(...$brand['words'])),
            self::fixture()['brands'],
        );
    }

    private static function fixture(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../../Fixtures/real_answers.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}

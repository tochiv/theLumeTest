<?php

namespace Tests\Unit\Parsing;

use App\Parsing\SourceExtractor;
use App\Parsing\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SourceExtractorTest extends TestCase
{
    #[DataProvider('texts')]
    public function test_extracts_domains(string $text, array $expected): void
    {
        $this->assertSame($expected, (new SourceExtractor)->domains(new Text($text)));
    }

    public function test_adds_pages_named_by_the_provider(): void
    {
        $domains = (new SourceExtractor)->domains(new Text('Смотрите https://a.ru/1'), ['https://vc.ru/food/1', 'https://www.a.ru/2', 'мусор']);

        $this->assertSame(['vc.ru', 'a.ru'], $domains);
    }

    public static function texts(): array
    {
        return [
            'простая ссылка' => ['Источник: https://example.com/page?id=1', ['example.com']],
            'www и регистр не важны' => ['https://WWW.Example.com', ['example.com']],
            'каждый домен один раз' => ['https://a.ru/1 https://a.ru/2 http://www.a.ru', ['a.ru']],
            'поддомены различаются' => ['https://blog.a.ru https://a.ru', ['blog.a.ru', 'a.ru']],
            'ссылка в разметке' => ['Смотрите [обзор](https://a.ru/x) и <https://b.ru>.', ['a.ru', 'b.ru']],
            'знаки препинания после ссылки' => ['Сайт https://a.ru, https://b.ru. (https://c.ru)', ['a.ru', 'b.ru', 'c.ru']],
            'без протокола, но с www' => ['Подробнее: www.a.ru/page', ['a.ru']],
            'порт и логин отбрасываем' => ['https://user:pass@a.ru:8080/', ['a.ru']],
            'кириллический домен' => ['https://пример.рф/путь', ['пример.рф']],
            'он же в служебной записи' => ['https://xn--e1afmkfd.xn--p1ai/', ['пример.рф']],
            'это не сайты' => ['http://localhost:8000 http://127.0.0.1 https:// http://a', []],
            'неразрывный дефис' => ["https://sever\u{2011}veter.ru/catalog", ['sever-veter.ru']],
            'слишком длинный адрес' => ['https://'.str_repeat('a', 260).'.ru/', []],
            'ссылок нет' => ['Просто текст и т.д.', []],
        ];
    }
}

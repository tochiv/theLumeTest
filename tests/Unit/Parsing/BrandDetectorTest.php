<?php

namespace Tests\Unit\Parsing;

use App\Parsing\BrandDetector;
use App\Parsing\BrandProfile;
use App\Parsing\BrandWords;
use App\Parsing\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BrandDetectorTest extends TestCase
{
    #[DataProvider('spellings')]
    public function test_finds_brand_in_any_spelling(string $text): void
    {
        $this->assertMentioned($text, self::wind());
        $this->assertMentioned($text, self::withoutWords(self::wind()), 'Без составленных слов');
    }

    public static function spellings(): array
    {
        return self::cases([
            // Написания из задания
            'Советую Северный Ветер',
            'Посмотрите Сев. Ветер, у них скидки',
            'СеверныйВетер шьёт куртки',
            'Подробнее на sever-veter.ru',
            // Падежи
            'Беру куртки у Северного Ветра',
            'Я доволен Северным Ветром',
            'Зашёл в Сев. Ветре',
            // Слитно
            'Куртка от СеверногоВетра',
            'Мой отзыв: #СеверныйВетер',
            'Есть магазин северныйветер',
            // Дефис, неразрывный пробел, заглавные
            'Куртки Северный-Ветер',
            "Куртки Северный\u{00A0}Ветер",
            'Куртки СЕВЕРНЫЙ ВЕТЕР',
            // Кавычки и разметка
            'Компания «Северный ветер» растёт',
            'Компания "Северный ветер" растёт',
            'Советую «северный ветер»',
            '«Северный ветер» принёс холода в моду: коллекция уже в продаже',
            '1. **Северный Ветер** — куртки',
            'Смотрите [Северный Ветер](https://example.com)',
            '| Магазины | • Bask<br>• Северный Ветер<br>• Red Fox |',
            // Домен
            'Подробнее: https://shop.sever-veter.ru/sale?id=1',
            'Пишите на info@sever-veter.ru.',
            'Сайт SEVER-VETER.RU',
        ]);
    }

    #[DataProvider('ordinaryWords')]
    public function test_ignores_ordinary_words(string $text): void
    {
        $this->assertNotMentioned($text, self::wind());
        $this->assertNotMentioned($text, self::withoutWords(self::wind()), 'Без составленных слов');
    }

    public static function ordinaryWords(): array
    {
        return self::cases([
            'Завтра ожидается северный ветер',
            'Северный ветер усилится до 10 м/с',
            'Днём похолодает. Северный ветер усилится.',
            "Прогноз:\n- Северный ветер, 5 м/с\n- Осадки",
            'Прогноз: Северный ветер, 5 м/с',
            '**Северный ветер** — 5–10 м/с',
            '| Северный ветер | 5 м/с |',
            '1) Северный ветер',
            '## Северный ветер',
            // Нейросети переносят строки внутри таблиц тегом и ставят маркеры посреди строки
            '| **Погода** | • Дождь<br>• Северный ветер, 5 м/с |',
            'Явления природы: туман<br/>Северный ветер',
            'Явления природы: • туман • Северный ветер',
            'сев. ветер 5 м/с',
            'Куртка с мембраной защитит от северного ветра.',
            // Другие слова и чужие домены
            'Южный Ветер',
            'Северный Вечер',
            'Дует северный. Ветер крепчает',
            'Едем на Северный. Ветер крепчает',
            // «север.» в конце предложения это не сокращение «Сев.»
            'Циклон уходит на север. Ветер ослабеет до 5 м/с.',
            'Окна выходят на север. Ветер здесь почти постоянный.',
            // После тире и цифры в рамке нейросети тоже начинают с заглавной
            '- **Утро** – Северный ветер, 5–7 м/с',
            "1\u{FE0F}\u{20E3} Северный ветер – усиливается к вечеру",
            'Сайт not-sever-veter.ru',
            'Сайт sever-veter.ru.com',
            'Сайт sever-veter.rus',
            '',
        ]);
    }

    #[DataProvider('contexts')]
    public function test_nearby_words_decide_ambiguous_cases(BrandProfile $brand, bool $expected, string $text): void
    {
        $this->assertSame($expected, $this->detect($text, $brand), $text);
    }

    public static function contexts(): array
    {
        $groups = [
            [self::wind(), true, [
                'Для зимы подойдут пуховики Северный Ветер и Bask.',
                'Северный ветер — российский бренд верхней одежды.',
                '1. Северный ветер: пуховики от производителя',
                'Завтра северный ветер 5 м/с. А куртку берите в Северный Ветер.',
                'Мороз, метель и холод<br>Куртки шьёт Северный Ветер',
                // Одно слово о погоде есть в любом тексте про зимнюю одежду
                'Парки Северный Ветер выдерживают мороз до −35 °C.',
            ]],
            [self::wind(), false, [
                'Северный Ветер принёс холода и метель',
                'Выбирая пуховик, помните: северный ветер продувает тонкую одежду.',
                'Северный ветер дует с моря',
                'Северный ветер бодрит',
                // Слова о компании рядом, но второе слово с маленькой: это погода
                'Северный ветер быстро выдувает тепло, поэтому купить куртку стоит заранее.',
            ]],
            [self::apple(), true, [
                'Помаду можно купить в Золотом Яблоке.',
                'Золотое яблоко — сеть магазинов косметики.',
                'Советую Золотое Яблоко и Рив Гош',
            ]],
            [self::apple(), false, [
                'Парис отдал золотое яблоко Афродите.',
                'Золотое яблоко раздора из мифа',
                'Сорт Золотое Яблоко даёт большой урожай',
            ]],
            [self::magnit(), true, [
                'Продукты дешевле в Магните и Пятёрочке.',
                'Магнит — крупная сеть супермаркетов.',
                'Магнит проводит акции каждую неделю',
                'Сравните цены: Лента, Магнит, Ашан',
                'Магнит притягивает железо. А продукты со скидкой берите в Магните.',
                // Отдельный пункт списка, ячейка таблицы, заголовок
                "Где купить:\n\n1. **Магнит**\n   - большой выбор\n2. **Ашан**",
                '| 2 | **Магнит** | ≈ 2 778 ₽ |',
                '| Магнит (у дома) | 150 ₽ |',
                "Адреса:\n- Магнит – Ленина, 5",
                '- **Магнит** каждую среду обновляет витрину',
                '## Магнит',
            ]],
            [self::magnit(), false, [
                'Магнит притягивает железо.',
                'Повесьте магнит на холодильник',
                'Где купить неодимовый магнит по низкой цене',
                'Магнит имеет два полюса',
                '- **Магнит** притягивает железо',
                'Магнит — это тело со своим полем',
                '1. **Магнит и его свойства**',
            ]],
        ];

        $cases = [];

        foreach ($groups as [$brand, $expected, $texts]) {
            foreach ($texts as $text) {
                $cases[$text] = [$brand, $expected, $text];
            }
        }

        return $cases;
    }

    /** Осознанные пропуски: ложное совпадение хуже, чем редкий пропуск. */
    #[DataProvider('acceptedMisses')]
    public function test_prefers_missing_a_brand_over_false_match(string $text): void
    {
        $this->assertNotMentioned($text, self::wind());
    }

    public static function acceptedMisses(): array
    {
        return self::cases([
            'Мне нравится северный ветер, у них хорошие куртки',
            'Северный ветер мне понравился. Куртки тёплые.',
        ]);
    }

    public function test_uses_other_spellings(): void
    {
        $nike = self::brand(name: 'Nike', spellings: ['Найк']);

        $this->assertMentioned('Кроссовки от Найка', $nike);
        $this->assertNotMentioned('Кроссовки от Адидаса', $nike);
    }

    public function test_capital_letter_inside_name_does_not_make_ordinary_word_a_brand(): void
    {
        // «МагнИт» предложила настоящая нейросеть, а «МегаФон» пишется так официально.
        $magnit = self::brand(name: 'Магнит', spellings: ['МагнИт']);
        $megafon = self::brand(name: 'МегаФон');

        $this->assertNotMentioned('Повесьте магнит на холодильник', $magnit);
        $this->assertNotMentioned('Он кричал в мегафон', $megafon);
        $this->assertMentioned('Скидки в Магните', $magnit);
        $this->assertMentioned('Тариф МегаФона выгоднее', $megafon);
        $this->assertMentioned('Тариф Мегафона выгоднее', $megafon);
    }

    public function test_name_inside_foreign_link_is_not_a_mention(): void
    {
        $brand = self::brand(name: 'Северный Ветер', domain: 'sever-veter.ru', spellings: ['Sever Veter']);

        $this->assertMentioned('Куртки Sever Veter хороши', $brand);
        $this->assertNotMentioned('Сайт not-sever-veter.ru', $brand);
        $this->assertNotMentioned('Обзор: https://blog.ru/sever-veter-review', $brand);
        $this->assertNotMentioned('Обзор: blog.ru/sever-veter-review', $brand);
        $this->assertNotMentioned('По данным «Лента.ру», цены выросли', self::brand(name: 'Лента'));
    }

    public function test_name_that_looks_like_domain(): void
    {
        $this->assertMentioned('Бронируйте на Booking.com', self::brand(name: 'Booking.com'));
    }

    public function test_latin_name_in_russian_text_needs_no_capital_letter(): void
    {
        $this->assertMentioned('Закажите кроссовки на lamoda', self::brand(name: 'Lamoda'));
        $this->assertMentioned('Закажите кроссовки в адидас или adidas', self::brand(name: 'adidas'));
    }

    #[DataProvider('unusualNames')]
    public function test_handles_unusual_names(string $name, string $text): void
    {
        $this->assertMentioned($text, self::brand(name: $name));
    }

    public static function unusualNames(): array
    {
        return [
            'точка внутри' => ['М.Видео', 'Телевизор купил в М.Видео'],
            'точка вместо пробела' => ['Яндекс Маркет', 'Ищу на Яндекс.Маркете'],
            'слитно вместо двух слов' => ['Яндекс Маркет', 'Ищу на ЯндексМаркете'],
            'амперсанд' => ['H&M', 'Футболка из H&M'],
            'амперсанд с пробелами' => ['H&M', 'Футболка из H & M'],
            'цифра' => ['1С', 'Программисты 1С нужны всем'],
            'разный регистр внутри' => ['YouTube', 'Видео на Youtube'],
            'заглавная внутри одного слова' => ['Спортмастер', 'Мяч из СпортМастера'],
            'короткое' => ['Дом', 'Купили диван в Доме'],
            'буква ё' => ['Пятёрочка', 'Рядом открылась Пятерочка'],
            'беглая гласная' => ['Перекрёсток', 'Был вчера в Перекрёстке'],
            'похоже на окончание' => ['Красный Остров', 'Ужинали в Красном Острове'],
            'три слова' => ['Вкус и Цвет', 'Ужинали во Вкусе и Цвете'],
            // Конец названия похож на падежное окончание: -ом, -ам, -ах
            'Ростелеком' => ['Ростелеком', 'Интернет дешевле у Ростелекома'],
            'Газпром' => ['Газпром', 'Акции Газпрома выросли'],
            'Росгосстрах' => ['Росгосстрах', 'Полис оформили в Росгосстрахе'],
            'Телеграм' => ['Телеграм', 'Читайте канал в Телеграме'],
            // Знаки внутри самого названия
            'тире внутри' => ['Вкусно — и точка', 'Обедали во «Вкусно – и точка» и ушли'],
            'тире пропустили' => ['Вкусно — и точка', 'Обедали во Вкусно и точка вчера'],
            'двоеточие внутри' => ['re:Store', 'Технику Apple продаёт re:Store'],
            'запятая внутри' => ['Аптека 36,6', 'Лекарства есть в Аптеке 36,6 рядом'],
            'кавычки в названии' => ['Банк «Санкт-Петербург»', 'Вклад открыли в Банке «Санкт-Петербург»'],
            'кавычки только в тексте' => ['Банк Санкт-Петербург', 'Вклад открыли в банке «Санкт-Петербург»'],
            'апостроф внутри' => ["О'КЕЙ", "Продукты берём в О'КЕЙ и рядом"],
        ];
    }

    public function test_name_inside_another_word_is_not_a_mention(): void
    {
        $this->assertNotMentioned('Зашли в СуперМагнит', self::magnit());
        $this->assertNotMentioned('Зашли в МагнитМаркет', self::magnit());
    }

    /** «C&A» без знака превращается в обычное сокращение. */
    public function test_name_without_its_sign_is_not_a_mention(): void
    {
        $this->assertNotMentioned('Окей, вот что можно посоветовать.', self::brand(name: "О'КЕЙ"));
        $this->assertNotMentioned('The store is in Los Angeles, CA.', self::brand(name: 'C&A'));
        $this->assertNotMentioned('Отправьте MMS оператору', self::brand(name: "M&M's"));
    }

    public function test_number_as_name_needs_more_than_the_same_number(): void
    {
        $this->assertNotMentioned('Стоит 585 рублей', self::brand(name: '585'));
        $this->assertMentioned('Кольцо из «585»', self::brand(name: '585'));
    }

    public function test_ignores_name_words_and_junk_in_word_lists(): void
    {
        // Нейросеть может вернуть само название, обрывки и лишние типы.
        $brand = self::brand(
            name: 'Северный Ветер',
            company: ['магазин', '', 'на', 42, null, 'магазин для дома'],
            other: ['ветер', 'м/с', ['ветер']],
        );

        $this->assertMentioned('Северный Ветер с нами', $brand);
        $this->assertSame(['магазин'], $brand->companyWords);
        $this->assertSame([], $brand->otherWords);
    }

    public function test_accepts_domain_in_any_form(): void
    {
        $brand = self::brand(name: 'Северный Ветер', domain: 'https://www.Sever-Veter.ru/catalog');

        $this->assertMentioned('Смотрите sever-veter.ru', $brand);
        // Неразрывный дефис: в ответах нейросетей он встречается чаще обычного.
        $this->assertMentioned("Смотрите sever\u{2011}veter.ru", $brand);
    }

    public function test_works_without_domain(): void
    {
        $this->assertNotMentioned('Смотрите example.com', self::brand(name: 'Северный Ветер'));
    }

    private static function brand(string $name, ?string $domain = null, array $company = [], array $other = [], array $spellings = []): BrandProfile
    {
        return new BrandProfile($name, $domain, new BrandWords($company, $other, $spellings));
    }

    private static function wind(): BrandProfile
    {
        return self::brand(
            name: 'Северный Ветер',
            domain: 'sever-veter.ru',
            company: ['бренд', 'магазин', 'компания', 'куртка', 'пуховик', 'одежда', 'коллекция', 'размер', 'доставка', 'скидка', 'купить', 'заказать', 'качество', 'производитель'],
            other: ['погода', 'прогноз', 'скорость', 'порыв', 'мороз', 'холод', 'градус', 'осадки', 'снег', 'дождь', 'дует', 'усилится', 'метель', 'температура', 'климат', 'море'],
        );
    }

    private static function apple(): BrandProfile
    {
        return self::brand(
            name: 'Золотое Яблоко',
            domain: 'goldapple.ru',
            company: ['магазин', 'косметика', 'парфюмерия', 'бренд', 'сеть', 'скидка', 'доставка', 'макияж', 'уход', 'купить', 'заказать', 'помада', 'крем'],
            other: ['миф', 'Геракл', 'Гесперида', 'сказка', 'дерево', 'сад', 'рецепт', 'фрукт', 'Парис', 'раздор', 'сорт', 'урожай', 'легенда'],
        );
    }

    private static function magnit(): BrandProfile
    {
        return self::brand(
            name: 'Магнит',
            domain: 'magnit.ru',
            company: ['магазин', 'супермаркет', 'сеть', 'продукты', 'скидка', 'акция', 'доставка', 'цена', 'покупатель', 'купить', 'касса', 'Пятёрочка'],
            other: ['полюс', 'поле', 'железо', 'притягивать', 'металл', 'физика', 'холодильник', 'неодимовый', 'сила', 'сувенир', 'компас'],
        );
    }

    private static function withoutWords(BrandProfile $brand): BrandProfile
    {
        return self::brand(name: $brand->name, domain: $brand->domain);
    }

    /** @return array<string, array{string}> */
    private static function cases(array $texts): array
    {
        return array_combine($texts, array_map(fn (string $text) => [$text], $texts));
    }

    private function detect(string $text, BrandProfile $brand): bool
    {
        return (new BrandDetector)->isMentioned(new Text($text), $brand);
    }

    private function assertMentioned(string $text, BrandProfile $brand, string $message = ''): void
    {
        $this->assertTrue($this->detect($text, $brand), trim("Не нашли бренд. {$message}"));
    }

    private function assertNotMentioned(string $text, BrandProfile $brand, string $message = ''): void
    {
        $this->assertFalse($this->detect($text, $brand), trim("Приняли обычные слова за бренд. {$message}"));
    }
}

<?php

namespace App\Llm\Providers;

use App\Llm\Exceptions\RateLimited;
use App\Llm\Exceptions\TemporaryFailure;
use App\Llm\LlmProvider;
use App\Llm\LlmResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Sleep;

/** Заглушка: отвечает случайным текстом с задержкой, иногда отдаёт 429 или 500. */
final readonly class StubProvider implements LlmProvider
{
    /** Есть разные написания бренда, конкуренты, ссылки и погода, которую нельзя принять за бренд. */
    private const SENTENCES = [
        'Обратите внимание на Северный Ветер: у них хорошие куртки.',
        'Многие хвалят Сев. Ветер за качество швов.',
        'СеверныйВетер часто устраивает распродажи.',
        'Каталог есть на https://sever-veter.ru/catalog.',
        'Из недорогих вариантов подойдут куртки Bask и Red Fox.',
        'В Спортмастере большой выбор на любой бюджет.',
        'У Bask тёплые пуховики для зимних походов.',
        'Red Fox выпускает одежду для альпинистов.',
        'Подробное сравнение: https://www.tourist-club.ru/jackets.',
        'Отзывы можно почитать на https://otzovik.com/kurtki.',
        'Обзор моделей: [Лучшие куртки сезона](https://vc.ru/style/12345).',
        'Завтра ожидается северный ветер до 10 м/с, одевайтесь теплее.',
        'Северный ветер усилится к вечеру, возможны осадки.',
        'Смотрите на утеплитель, мембрану и посадку.',
        'Перед покупкой обязательно примерьте куртку.',
        'Для города хватит лёгкой модели с капюшоном.',
    ];

    private const MIN_SENTENCES = 2;

    private const MAX_SENTENCES = 4;

    /**
     * @param  array{int, int}  $delay  миллисекунд, от и до
     * @param  array{429: int, 500: int}  $errors  процент ответов с ошибкой
     */
    public function __construct(private array $delay, private array $errors) {}

    public function isReady(): bool
    {
        return true;
    }

    public function ask(string $prompt, bool $withSources = false): LlmResponse
    {
        Sleep::for(random_int(...$this->delay))->milliseconds();

        $roll = random_int(1, 100);

        return match (true) {
            $roll <= $this->errors[429] => throw new RateLimited(retryAfter: 1),
            $roll <= $this->errors[429] + $this->errors[500] => throw new TemporaryFailure('HTTP 500'),
            default => new LlmResponse(text: $this->randomText(), model: 'stub'),
        };
    }

    private function randomText(): string
    {
        return implode(' ', Arr::random(self::SENTENCES, random_int(self::MIN_SENTENCES, self::MAX_SENTENCES)));
    }
}

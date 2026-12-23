<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateProjectTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'brand' => 'Северный Ветер',
        'domain' => 'sever-veter.ru',
        'description' => 'Магазин зимней одежды',
        'competitors' => [['name' => 'Bask', 'domain' => 'bask.ru'], ['name' => 'Red Fox']],
    ];

    public function test_creates_project_with_competitors(): void
    {
        $this->postJson('/api/projects', self::VALID)
            ->assertCreated()
            ->assertJsonPath('data.id', Project::sole()->id)
            ->assertJsonPath('data.brand', 'Северный Ветер')
            ->assertJsonPath('data.domain', 'sever-veter.ru')
            ->assertJsonPath('data.description', 'Магазин зимней одежды')
            ->assertJsonPath('data.competitors.0.name', 'Bask')
            ->assertJsonPath('data.competitors.0.domain', 'bask.ru')
            ->assertJsonPath('data.competitors.1.domain', null);

        $this->assertSame(2, Project::sole()->competitors()->count());
    }

    public function test_competitors_can_be_just_names(): void
    {
        $this->postJson('/api/projects', [...self::VALID, 'competitors' => ['Bask', 'Red Fox']])->assertCreated();

        $this->assertSame(['Bask', 'Red Fox'], Project::sole()->competitors()->orderBy('id')->pluck('name')->all());
    }

    public function test_only_brand_and_domain_are_required(): void
    {
        $this->postJson('/api/projects', ['brand' => 'Ромашка', 'domain' => 'romashka.ru'])
            ->assertCreated()
            ->assertJsonPath('data.competitors', []);
    }

    public function test_domain_can_be_given_as_a_link(): void
    {
        $this->postJson('/api/projects', [
            ...self::VALID,
            'domain' => 'https://www.Sever-Veter.ru/',
            'competitors' => [['name' => 'Bask', 'domain' => 'http://bask.ru/']],
        ])->assertCreated();

        $this->assertSame('sever-veter.ru', Project::sole()->domain);
        $this->assertSame('bask.ru', Project::sole()->competitors()->sole()->domain);
    }

    public function test_russian_text_is_not_turned_into_codes(): void
    {
        $this->assertStringContainsString('Северный Ветер', $this->postJson('/api/projects', self::VALID)->getContent());
        $this->assertStringContainsString('обязательно', $this->postJson('/api/projects')->getContent());
        $this->assertStringContainsString('Не найдено', $this->getJson('/api/nothing')->getContent());
    }

    #[DataProvider('mistakes')]
    public function test_explains_mistakes_and_creates_nothing(array $changes, string $field): void
    {
        $this->postJson('/api/projects', [...self::VALID, ...$changes])->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertSame(0, Project::count());
    }

    public static function mistakes(): array
    {
        return [
            'нет бренда' => [['brand' => ''], 'brand'],
            'бренд не строка' => [['brand' => ['x']], 'brand'],
            'нет домена' => [['domain' => null], 'domain'],
            'это не домен' => [['domain' => 'северный ветер'], 'domain'],
            'домен без зоны' => [['domain' => 'localhost'], 'domain'],
            'домен не строка' => [['domain' => ['x']], 'domain'],
            // Иначе доменом бренда стала бы вся соцсеть, и брендом считалась бы любая ссылка на неё
            'страница вместо сайта' => [['domain' => 'https://vk.com/severveter'], 'domain'],
            'страница без https' => [['domain' => 't.me/severveter'], 'domain'],
            'страница конкурента' => [['competitors' => [['name' => 'Bask', 'domain' => 'https://ozon.ru/seller/bask']]], 'competitors.0.domain'],
            'конкуренты не списком' => [['competitors' => 'Bask'], 'competitors'],
            'конкурент без имени' => [['competitors' => [['domain' => 'bask.ru']]], 'competitors.0.name'],
            'неверный домен конкурента' => [['competitors' => [['name' => 'Bask', 'domain' => 'bask']]], 'competitors.0.domain'],
            'конкурент дважды' => [['competitors' => ['Bask', 'bask']], 'competitors.0.name'],
            'слишком много конкурентов' => [['competitors' => array_map(fn (int $i) => "Конкурент {$i}", range(1, 21))], 'competitors'],
        ];
    }

    public function test_messages_are_readable(): void
    {
        $this->postJson('/api/projects', ['domain' => 'нет'])
            ->assertJsonPath('message', 'Поле brand обязательно. (и ещё ошибок: 1)')
            ->assertJsonPath('errors.brand.0', 'Поле brand обязательно.')
            ->assertJsonPath('errors.domain.0', 'Поле domain должно быть адресом сайта, например example.ru.');

        $this->postJson('/api/projects', [...self::VALID, 'domain' => 'https://vk.com/severveter'])
            ->assertJsonPath('errors.domain.0', 'В поле domain нужен сайт целиком, а не страница на нём, например example.ru.');
    }
}

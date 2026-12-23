<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** На непонятный запрос отвечаем, что исправить, а не ошибкой сервера. */
class UnreadableRequestTest extends TestCase
{
    use RefreshDatabase;

    /** Больше в тип bigint не помещается, и база ответила бы ошибкой. */
    #[DataProvider('addresses')]
    public function test_number_that_is_too_long_is_not_found(string $method, string $address): void
    {
        $this->json($method, str_replace('{id}', '99999999999999999999', $address))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Не найдено']);
    }

    public static function addresses(): array
    {
        return [
            'импорт промптов' => ['POST', '/api/projects/{id}/prompts/import'],
            'ход импорта' => ['GET', '/api/imports/{id}'],
            'запуск замера' => ['POST', '/api/projects/{id}/measurements'],
            'отчёт' => ['GET', '/api/measurements/{id}/report'],
        ];
    }

    /** PowerShell убирает кавычки, и от {"key": "december"} остаётся {key: december}. Замер получил бы имя по умолчанию. */
    public function test_broken_json_is_not_treated_as_an_empty_request(): void
    {
        $this->call('POST', '/api/projects', server: ['CONTENT_TYPE' => 'application/json'], content: '{brand:Bask,domain:bask.ru}')
            ->assertBadRequest()
            ->assertExactJson(['message' => 'Тело запроса не похоже на JSON. Проверьте кавычки.']);
    }

    public function test_text_in_another_encoding_is_explained(): void
    {
        $brand = mb_convert_encoding('Магнит', 'Windows-1251', 'UTF-8');

        $this->post('/api/projects', ['brand' => $brand, 'domain' => 'magnit.ru'], ['Accept' => 'application/json'])
            ->assertBadRequest()
            ->assertExactJson(['message' => 'Текст должен быть в кодировке UTF-8.']);

        $this->assertSame(0, Project::count());
    }

    public function test_file_that_php_refused_is_explained(): void
    {
        Route::post('/api/too-large', fn () => throw new PostTooLargeException);

        $this->postJson('/api/too-large')
            ->assertStatus(413)
            ->assertExactJson(['message' => 'Файл слишком большой, можно не больше 65536 КБ.']);
    }

    /** Laravel отказывает слишком большим запросам ещё до нашего кода, но текст всё равно должен быть читаемым. */
    public function test_refusal_of_a_huge_request_is_readable(): void
    {
        $response = $this->call('POST', '/api/projects', server: ['CONTENT_LENGTH' => PHP_INT_MAX, 'HTTP_ACCEPT' => 'application/json']);

        $response->assertStatus(413);
        $this->assertStringContainsString('Файл слишком большой', $response->getContent());
    }

    public function test_commands_explain_a_wrong_number(): void
    {
        foreach (['abc', '99999999999999999999', '777'] as $number) {
            $this->artisan("measurement:run {$number}")->expectsOutputToContain("Проекта №{$number} нет")->assertFailed();
            $this->artisan("project:words {$number}")->expectsOutputToContain("Проекта №{$number} нет")->assertFailed();
        }
    }
}

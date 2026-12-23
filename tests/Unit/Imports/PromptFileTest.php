<?php

namespace Tests\Unit\Imports;

use App\Imports\InvalidPromptFile;
use App\Imports\PromptFile;
use Tests\TestCase;

class PromptFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'prompts');
    }

    protected function tearDown(): void
    {
        unlink($this->path);

        parent::tearDown();
    }

    public function test_one_prompt_per_line_without_blank_lines(): void
    {
        $this->assertSame(['Первый', 'Второй', 'Третий'], $this->read("Первый\n\n  Второй\t\r\n   \nТретий"));
    }

    public function test_ignores_invisible_mark_at_the_beginning(): void
    {
        $this->assertSame(['Первый', 'Второй'], $this->read("\u{FEFF}Первый\nВторой"));
    }

    public function test_empty_file(): void
    {
        $this->assertSame([], $this->read(''));
        $this->assertSame([], $this->read("\u{FEFF}\r\n\r\n"));
    }

    public function test_too_long_line_becomes_null_and_does_not_break_the_next_one(): void
    {
        $this->assertSame([str_repeat('я', 10), null, 'Дальше'], $this->read(str_repeat('я', 10)."\n".str_repeat('я', 11)."\nДальше"));
        $this->assertSame([null, 'Дальше'], $this->read(str_repeat('длинно ', 5000)."\nДальше"));
        $this->assertSame([null], $this->read(str_repeat('x', 5000)));
    }

    public function test_file_without_line_breaks_does_not_eat_memory(): void
    {
        $file = fopen($this->path, 'wb');

        for ($i = 0; $i < 30; $i++) {
            fwrite($file, str_repeat('x', 1024 * 1024));
        }

        fclose($file);
        memory_reset_peak_usage();
        $before = memory_get_peak_usage();

        $this->assertSame([null], iterator_to_array((new PromptFile($this->path, 10))->prompts(), false));
        $this->assertLessThan(1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function test_says_which_line_has_wrong_encoding(): void
    {
        $this->expectException(InvalidPromptFile::class);
        $this->expectExceptionMessage('Строка 3');

        $this->read("Первый\n\n".mb_convert_encoding('Второй', 'Windows-1251', 'UTF-8'));
    }

    /** @return list<string|null> */
    private function read(string $content): array
    {
        file_put_contents($this->path, $content);

        return iterator_to_array((new PromptFile($this->path, maxLength: 10))->prompts(), false);
    }
}

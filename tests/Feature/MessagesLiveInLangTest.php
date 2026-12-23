<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use PhpToken;
use Tests\TestCase;

/** Тексты для людей лежат в папке lang, а не в коде. */
class MessagesLiveInLangTest extends TestCase
{
    /** Здесь русский текст не сообщение, а данные: правила языка, вопрос нейросети и ответы заглушки. */
    private const NOT_MESSAGES = ['Parsing', 'Words/WordsPrompt.php', 'Llm/Providers/StubProvider.php'];

    public function test_there_are_no_messages_in_code(): void
    {
        $found = [];

        foreach ($this->sources() as $name => $code) {
            $lines = explode("\n", $code);

            foreach (PhpToken::tokenize($code) as $token) {
                $line = $lines[$token->line - 1];

                // В атрибутах команд и в константах вызвать перевод нельзя.
                if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])
                    && preg_match('/\p{Cyrillic}/u', $token->text)
                    && ! preg_match('/^\s*(#\[|private const)/', $line)
                ) {
                    $found[] = "{$name}:{$token->line} ".trim($line);
                }
            }
        }

        $this->assertSame([], $found, 'Перенесите эти тексты в lang/ru');
    }

    public function test_every_used_message_exists(): void
    {
        $used = [];

        foreach ($this->sources() as $code) {
            preg_match_all("/(?:__|fail)\('([a-z_]+\.[a-z_]+)'/", $code, $matches);
            $used = [...$used, ...$matches[1]];
        }

        $this->assertNotEmpty($used);

        foreach (array_unique($used) as $key) {
            $this->assertTrue(Lang::has($key), "Нет текста {$key}");
        }
    }

    /** @return array<string, string> имя файла => код */
    private function sources(): array
    {
        $sources = ['bootstrap/app.php' => File::get(base_path('bootstrap/app.php'))];

        foreach (File::allFiles(app_path()) as $file) {
            $name = str_replace('\\', '/', $file->getRelativePathname());

            if ($file->getExtension() === 'php' && ! str($name)->startsWith(self::NOT_MESSAGES)) {
                $sources[$name] = $file->getContents();
            }
        }

        return $sources;
    }
}

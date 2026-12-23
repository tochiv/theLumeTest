<?php

namespace App\Imports;

use Generator;
use RuntimeException;

/** Текстовый файл, по одному промпту на строку. Читаем построчно, поэтому память не зависит от размера файла. */
final readonly class PromptFile
{
    /**
     * Невидимый символ (BOM), который Excel и старый Блокнот ставят в начало файла. Если его не убрать, он приклеится
     * к первому промпту, и такой же промпт из другого файла посчитается новым.
     */
    private const BYTE_ORDER_MARK = "\u{FEFF}";

    /** Длину промпта считаем в символах, а файл читаем в байтах. Один символ в UTF-8 занимает до 4 байт. */
    private const MAX_BYTES_PER_CHARACTER = 4;

    /** Запас на пробелы по краям строки. */
    private const SPARE_BYTES = 1024;

    public function __construct(private string $path, private int $maxLength) {}

    /**
     * Проверяет весь файл, ничего не сохраняя.
     *
     * @throws InvalidPromptFile
     */
    public function validate(): void
    {
        iterator_count($this->prompts());
    }

    /**
     * @return Generator<int, string|null> промпты без пустых строк; null вместо слишком длинной строки
     *
     * @throws InvalidPromptFile
     */
    public function prompts(): Generator
    {
        foreach ($this->lines() as $number => $line) {
            // Длину проверяем первой: обрезанная строка может кончаться половиной буквы.
            if (mb_strlen($line) > $this->maxLength) {
                yield null;
            } elseif (! mb_check_encoding($line, 'UTF-8')) {
                throw InvalidPromptFile::wrongEncoding($number);
            } elseif ($line !== '') {
                yield $line;
            }
        }
    }

    /** @return Generator<int, string> номер строки => строка без пробелов по краям */
    private function lines(): Generator
    {
        $file = fopen($this->path, 'rb') ?: throw new RuntimeException(__('import.cannot_open', ['path' => $this->path]));

        try {
            for ($number = 1; ($line = $this->readLine($file)) !== null; $number++) {
                yield $number => trim($number === 1 ? str_replace(self::BYTE_ORDER_MARK, '', $line) : $line);
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * Читает строку. Если она длиннее разрешённой, возвращает только начало, а остаток пропускает: иначе файл
     * на 60 МБ без единого переноса строки занял бы всю память.
     *
     * @param  resource  $file
     */
    private function readLine($file): ?string
    {
        // Столько байт читаем за раз: строка разрешённой длины всегда помещается целиком.
        $portion = $this->maxLength * self::MAX_BYTES_PER_CHARACTER + self::SPARE_BYTES;
        $line = fgets($file, $portion);

        if ($line === false) {
            return null;
        }

        $rest = $line;

        while ($rest !== false && ! str_ends_with($rest, "\n")) {
            $rest = fgets($file, $portion);
        }

        return $line;
    }
}

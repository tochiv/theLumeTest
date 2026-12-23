<?php

namespace App\Imports;

use RuntimeException;

/** Файл надо исправить. Сообщение показываем человеку, повторять загрузку бессмысленно. */
final class InvalidPromptFile extends RuntimeException
{
    public static function wrongEncoding(int $line): self
    {
        return new self(__('import.wrong_encoding', ['line' => $line]));
    }
}

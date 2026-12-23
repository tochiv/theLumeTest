<?php

namespace App\Parsing;

final class Domain
{
    /** Длиннее адресов не бывает, это правило самого DNS. */
    private const MAX_LENGTH = 253;

    /** Приводит «https://www.Site.ru/page» к «site.ru». Возвращает null, если это не домен сайта. */
    public static function normalize(?string $value): ?string
    {
        $host = preg_replace('~^(?:https?://)?(?:[^\s/?#@]+@)?~iu', '', trim((string) $value));
        $host = preg_match('/^[\p{L}\p{N}.-]+/u', $host, $match) ? rtrim($match[0], '.-') : '';
        $host = preg_replace('/^www\./', '', mb_strtolower($host));

        if (str_contains($host, 'xn--')) {
            $host = idn_to_utf8($host) ?: $host;
        }

        // Хотя бы одна точка, а последняя часть начинается с буквы: отсекает localhost и IP-адреса.
        $label = '[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?';

        return mb_strlen($host) <= self::MAX_LENGTH && preg_match("/^(?:{$label}\.)+\p{L}[\p{L}\p{N}-]+$/u", $host) === 1 ? $host : null;
    }

    /** Адрес отдельной страницы, а не сайта целиком: «site.ru/catalog». */
    public static function isPage(string $value): bool
    {
        return preg_match('~^(?:https?://)?+[^\s/?#]+[/?#]+[^\s/?#]~iu', trim($value)) === 1;
    }

    /** Есть ли домен или его поддомен в тексте. «not-site.ru» и «site.ru.com» — это другие сайты. */
    public static function appearsIn(string $domain, string $text): bool
    {
        return preg_match('/(?<![\w-])(?:[\w-]+\.)*'.preg_quote($domain, '/').'(?![\w-]|\.\w)/iu', $text) === 1;
    }
}

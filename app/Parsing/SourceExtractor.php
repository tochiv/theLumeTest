<?php

namespace App\Parsing;

/** Собирает домены сайтов, на которые сослалась нейросеть. */
final class SourceExtractor
{
    /**
     * @param  list<string>  $pages  страницы, которые провайдер назвал отдельно от текста
     * @return list<string> каждый домен один раз, без www
     */
    public function domains(Text $text, array $pages = []): array
    {
        preg_match_all('~(?:https?://|(?<![\w@./-])www\.)[^\s<>()\[\]«»"\'*,]+~iu', $text->raw, $matches);

        return array_values(array_unique(array_filter(array_map(Domain::normalize(...), [...$pages, ...$matches[0]]))));
    }
}

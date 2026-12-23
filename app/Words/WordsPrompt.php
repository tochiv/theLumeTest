<?php

namespace App\Words;

use App\Models\Project;
use Illuminate\Support\Str;

/**
 * Вопрос нейросети: какие слова помогут отличить бренд и конкурентов от обычных слов.
 *
 * Поля industry и meaning мы не читаем. Они заставляют нейросеть сначала разобраться в смысле, и слова выходят точнее.
 */
final class WordsPrompt
{
    /** Символов. Чтобы понять тематику, хватит начала вопроса, а токены не бесконечные. */
    private const LONGEST_EXAMPLE = 200;

    public static function for(Project $project): string
    {
        $competitors = $project->competitors->pluck('name');
        $names = $competitors->prepend($project->brand)->toJson(JSON_UNESCAPED_UNICODE);

        $facts = collect([
            'Главный бренд' => $project->brand,
            'Сайт' => $project->domain,
            'Чем занимается' => $project->description,
            'Конкуренты' => $project->competitors->pluck('name')->implode(', '),
        ])->filter()->map(fn (string $value, string $label) => "{$label}: {$value}")->implode("\n");

        $questions = $project->prompts()
            ->oldest('id')
            ->limit(config('llm.words.prompt_examples'))
            ->pluck('text')
            ->map(fn (string $text) => '- '.Str::limit($text, self::LONGEST_EXAMPLE))
            ->implode("\n");

        return <<<PROMPT
        Мы ищем в текстах упоминания компаний. Многие названия совпадают с обычными словами, и по соседним словам нужно
        понять, о чём речь. Помоги составить такие слова.

        {$facts}
        Вопросы покупателей, по которым понятна отрасль:
        {$questions}

        Верни только JSON:
        {"industry": "...", "company": ["..."], "names": [{"name": "...", "meaning": "...", "other": ["..."], "spellings": ["..."]}]}

        industry: чем торгуют или что делают эти компании, одной фразой.
        company: 25 слов, которые чаще всего стоят в одном предложении с компанией именно из этой отрасли. Товары, действия
        покупателя, свойства. Без слов из других отраслей.
        names: по одному объекту на каждое название из списка {$names}, поле name без изменений.
        meaning: что означает это название как обычное слово или фраза, если забыть о компании. Если ничего, напиши "нет".
        other: 20 слов из предложений, где название употреблено в этом обычном значении. Не однокоренные с названием и не
        его синонимы, а соседи по предложению. Если meaning "нет", пустой список.
        spellings: другие написания, которые встречаются в интернете: латиницей или кириллицей. Не переводи и не сокращай.

        Пример для компании «Рассвет», которая продаёт молоко:
        {"industry": "молочные продукты", "company": ["молоко", "сыр", "творог", "вкус", "цена", "купить", "бренд", "магазин"],
         "names": [{"name": "Рассвет", "meaning": "восход солнца", "other": ["утро", "солнце", "небо", "встретить", "туман",
         "горизонт", "проснуться", "птица", "заря", "ночь"], "spellings": ["Rassvet"]}]}

        Все слова в начальной форме, по одному слову, без повторов. Одно слово не должно попасть и в company, и в other.
        PROMPT;
    }
}

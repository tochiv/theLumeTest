<?php

namespace Tests\Unit;

use App\Models\Prompt;
use App\Parsing\BrandProfile;
use PHPUnit\Framework\TestCase;

class PromptTest extends TestCase
{
    public function test_remembers_whether_the_question_names_the_brand(): void
    {
        $brand = new BrandProfile('Северный Ветер', 'sever-veter.ru');

        $this->assertTrue(Prompt::prepare('Что скажешь о Северном Ветре?', $brand)['names_brand']);
        $this->assertFalse(Prompt::prepare('Чем опасен северный ветер?', $brand)['names_brand']);
    }

    public function test_same_text_has_the_same_hash(): void
    {
        $brand = new BrandProfile('Северный Ветер');

        $this->assertSame(Prompt::prepare('Вопрос', $brand)['text_hash'], Prompt::prepare('Вопрос', $brand)['text_hash']);
        $this->assertNotSame(Prompt::prepare('Вопрос', $brand)['text_hash'], Prompt::prepare('Другой', $brand)['text_hash']);
    }
}

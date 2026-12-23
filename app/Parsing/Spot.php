<?php

namespace App\Parsing;

/** Место в тексте, где встретилось название. */
final readonly class Spot
{
    /** @param list<string> $wordsAround общие формы остальных слов того же предложения */
    public function __construct(
        public Style $style,
        public array $wordsAround,
    ) {}
}

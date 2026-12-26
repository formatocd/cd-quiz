<?php

namespace App\Domain\Quiz\Enums;

enum QuestionType: string
{
    case Choice = 'choice';
    case Text = 'text';
    case Clues = 'clues';
}

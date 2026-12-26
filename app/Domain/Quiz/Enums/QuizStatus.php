<?php

namespace App\Domain\Quiz\Enums;

enum QuizStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}

<?php

namespace App\Domain\Quiz\Enums;

enum QuizVisibility: string
{
    case Private = 'private';
    case Public = 'public';
}

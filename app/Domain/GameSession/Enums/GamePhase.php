<?php

namespace App\Domain\GameSession\Enums;

enum GamePhase: string
{
    case Lobby = 'LOBBY';
    case QuestionIntro = 'QUESTION_INTRO';
    case QuestionActive = 'QUESTION_ACTIVE';
    case ClueActive = 'CLUE_ACTIVE';
    case Evaluating = 'EVALUATING';
    case QuestionResults = 'QUESTION_RESULTS';
    case Leaderboard = 'LEADERBOARD';
    case Podium = 'PODIUM';
    case Finished = 'FINISHED';
}

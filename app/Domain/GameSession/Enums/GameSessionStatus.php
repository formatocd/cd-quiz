<?php

namespace App\Domain\GameSession\Enums;

enum GameSessionStatus: string
{
    case Lobby = 'lobby';
    case Active = 'active';
    case Finished = 'finished';
}

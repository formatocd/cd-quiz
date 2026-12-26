<?php

namespace App\Domain\Quiz\Enums;

enum CluesMode: string
{
    case Locked = 'locked';
    case Editable = 'editable';
}

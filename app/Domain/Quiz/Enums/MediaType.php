<?php

namespace App\Domain\Quiz\Enums;

enum MediaType: string
{
    case None = 'none';
    case Image = 'image';
    case Audio = 'audio';
    case Video = 'video';
    case Youtube = 'youtube';
}

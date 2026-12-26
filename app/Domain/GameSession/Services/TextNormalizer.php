<?php

namespace App\Domain\GameSession\Services;

use Illuminate\Support\Str;

class TextNormalizer
{
    public static function normalize(?string $input): string
    {
        if ($input === null) {
            return '';
        }

        $collapsed = preg_replace('/\s+/u', ' ', trim($input)) ?? '';

        return Str::lower(Str::ascii($collapsed));
    }

    /**
     * @param  array<int, string>|null  $acceptedAnswers
     */
    public static function matchesAccepted(string $input, ?array $acceptedAnswers): bool
    {
        if (empty($acceptedAnswers)) {
            return false;
        }

        $normalized = self::normalize($input);
        if ($normalized === '') {
            return false;
        }

        foreach ($acceptedAnswers as $accepted) {
            if (self::normalize((string) $accepted) === $normalized) {
                return true;
            }
        }

        return false;
    }
}

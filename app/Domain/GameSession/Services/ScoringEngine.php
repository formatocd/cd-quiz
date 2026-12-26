<?php

namespace App\Domain\GameSession\Services;

class ScoringEngine
{
    public const MAX_BASE_POINTS = 1000;

    public const MIN_BASE_POINTS = 500;

    public const STREAK_STEP_POINTS = 50;

    /**
     * RF-18: Standard question (choice / text) proportional score with floor.
     */
    public function calculateStandardBase(int $elapsedMs, int $durationMs, bool $isCorrect): int
    {
        if (! $isCorrect || $durationMs <= 0) {
            return 0;
        }

        $ratio = max(0.0, min(1.0, $elapsedMs / $durationMs));

        return (int) round(self::MIN_BASE_POINTS + (self::MAX_BASE_POINTS - self::MIN_BASE_POINTS) * (1.0 - $ratio));
    }

    /**
     * RF-19: Clues question proportional score across N clues of Tp duration each.
     */
    public function calculateCluesBase(int $clueIndex, int $totalClues, int $elapsedInClueMs, int $clueDurationMs, bool $isCorrect): int
    {
        if (! $isCorrect || $totalClues <= 0 || $clueDurationMs <= 0) {
            return 0;
        }

        $clampedClueIndex = max(0, min($totalClues - 1, $clueIndex));
        $clampedElapsed = max(0, min($clueDurationMs, $elapsedInClueMs));

        $totalElapsed = ($clampedClueIndex * $clueDurationMs) + $clampedElapsed;
        $totalDuration = $totalClues * $clueDurationMs;

        $ratio = max(0.0, min(1.0, $totalElapsed / $totalDuration));

        return (int) round(self::MIN_BASE_POINTS + (self::MAX_BASE_POINTS - self::MIN_BASE_POINTS) * (1.0 - $ratio));
    }

    /**
     * RF-20: Streak bonus = 50 * (r - 1) when streak is active and r >= 1.
     */
    public function calculateStreakBonus(int $newStreak, bool $streakEnabled): int
    {
        if (! $streakEnabled || $newStreak < 2) {
            return 0;
        }

        return self::STREAK_STEP_POINTS * ($newStreak - 1);
    }

    /**
     * RF-14: Choice evaluation is strictly all-or-nothing.
     *
     * @param  array<int, int|string>  $selectedOptionIds
     * @param  array<int, int|string>  $correctOptionIds
     */
    public function evaluateChoice(array $selectedOptionIds, array $correctOptionIds): bool
    {
        $selected = collect($selectedOptionIds)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $correct = collect($correctOptionIds)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        return $selected !== [] && $selected === $correct;
    }
}

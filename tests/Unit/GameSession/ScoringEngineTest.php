<?php

namespace Tests\Unit\GameSession;

use App\Domain\GameSession\Services\ScoringEngine;
use App\Domain\GameSession\Services\TextNormalizer;
use PHPUnit\Framework\TestCase;

class ScoringEngineTest extends TestCase
{
    public function test_standard_proportional_scoring_with_floor(): void
    {
        $engine = new ScoringEngine;

        // T = 20s (20000ms): 1000 at t=0, 750 at t=10s, 500 at t=20s
        $this->assertSame(1000, $engine->calculateStandardBase(0, 20000, true));
        $this->assertSame(750, $engine->calculateStandardBase(10000, 20000, true));
        $this->assertSame(500, $engine->calculateStandardBase(20000, 20000, true));
        $this->assertSame(0, $engine->calculateStandardBase(1000, 20000, false));
    }

    public function test_clues_proportional_scoring_with_floor(): void
    {
        $engine = new ScoringEngine;

        // 4 clues of 10s each: each clue = 125 pts, each sec = 12.5 pts
        $this->assertSame(1000, $engine->calculateCluesBase(0, 4, 0, 10000, true));
        $this->assertSame(875, $engine->calculateCluesBase(1, 4, 0, 10000, true));
        $this->assertSame(750, $engine->calculateCluesBase(2, 4, 0, 10000, true));
        $this->assertSame(500, $engine->calculateCluesBase(3, 4, 10000, 10000, true));
        $this->assertSame(0, $engine->calculateCluesBase(0, 4, 0, 10000, false));
    }

    public function test_streak_bonus_formula(): void
    {
        $engine = new ScoringEngine;

        $this->assertSame(0, $engine->calculateStreakBonus(1, true));
        $this->assertSame(50, $engine->calculateStreakBonus(2, true));
        $this->assertSame(150, $engine->calculateStreakBonus(4, true));
        $this->assertSame(0, $engine->calculateStreakBonus(4, false));
    }

    public function test_choice_evaluation_is_strictly_all_or_nothing(): void
    {
        $engine = new ScoringEngine;

        $this->assertTrue($engine->evaluateChoice([12, 14], [14, 12]));
        $this->assertFalse($engine->evaluateChoice([12], [12, 14]));
        $this->assertFalse($engine->evaluateChoice([12, 13, 14], [12, 14]));
        $this->assertFalse($engine->evaluateChoice([], [12]));
    }

    public function test_text_normalizer_ignores_case_accents_and_extra_spaces(): void
    {
        $this->assertSame('matrix', TextNormalizer::normalize('  MátrÌx  '));
        $this->assertTrue(TextNormalizer::matchesAccepted('  the   mátrix ', ['Matrix', 'The Matrix']));
        $this->assertFalse(TextNormalizer::matchesAccepted('Matris', ['Matrix', 'The Matrix']));
    }
}

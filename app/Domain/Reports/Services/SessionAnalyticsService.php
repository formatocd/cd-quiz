<?php

namespace App\Domain\Reports\Services;

use App\Domain\Quiz\Enums\QuestionType;
use App\Models\GameSession;
use App\Models\GameSessionQuestion;
use App\Models\PlayerAnswer;
use App\Models\SessionPlayer;

class SessionAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function build(GameSession $session): array
    {
        $session->loadMissing(['questions', 'players', 'answers']);

        $activePlayers = $session->players
            ->where('is_banned', false)
            ->sort(function (SessionPlayer $a, SessionPlayer $b): int {
                if ($a->score !== $b->score) {
                    return $b->score <=> $a->score;
                }

                return $b->current_streak <=> $a->current_streak;
            })
            ->values();

        $activePlayerIds = $activePlayers->pluck('id')->all();
        $totalActivePlayers = $activePlayers->count();
        $answersByQuestion = $session->answers->groupBy('session_question_id');
        $answersByPlayer = $session->answers->groupBy('session_player_id');

        $ranking = $activePlayers->map(function (SessionPlayer $p, int $idx) use ($answersByPlayer): array {
            $playerAnswers = $answersByPlayer->get($p->id, collect());

            return [
                'rank' => $idx + 1,
                'player_id' => $p->id,
                'nickname' => $p->nickname,
                'score' => $p->score,
                'streak' => $p->current_streak,
                'correct_count' => $playerAnswers->where('is_correct', true)->count(),
                'answered_count' => $playerAnswers->count(),
            ];
        })->all();

        $questionsStats = $session->questions->sortBy('order')->values()->map(function (GameSessionQuestion $q) use ($answersByQuestion, $activePlayerIds, $totalActivePlayers): array {
            $qAnswers = $answersByQuestion->get($q->id, collect())
                ->whereIn('session_player_id', $activePlayerIds);

            $correctCount = $qAnswers->where('is_correct', true)->count();
            $answeredCount = $qAnswers->count();
            $accuracyPct = $totalActivePlayers > 0 ? round(($correctCount / $totalActivePlayers) * 100, 1) : 0.0;

            $optionDistribution = [];
            $topTextAnswers = [];

            if ($q->type === QuestionType::Choice->value) {
                foreach ($q->options_json ?? [] as $opt) {
                    $count = $qAnswers->filter(
                        fn (PlayerAnswer $a) => in_array((int) $opt['id'], array_map('intval', $a->selected_option_ids ?? []), true)
                    )->count();

                    $optionDistribution[] = [
                        'label' => $opt['label'],
                        'text' => $opt['text'],
                        'is_correct' => (bool) ($opt['is_correct'] ?? false),
                        'count' => $count,
                        'percentage' => $totalActivePlayers > 0 ? round(($count / $totalActivePlayers) * 100, 1) : 0.0,
                    ];
                }
            } else {
                $topTextAnswers = $qAnswers
                    ->groupBy('normalized_text')
                    ->map(fn ($group) => [
                        'text' => (string) ($group->first()->text_answer ?? ''),
                        'count' => $group->count(),
                        'is_correct' => (bool) $group->first()->is_correct,
                    ])
                    ->sortByDesc('count')
                    ->take(10)
                    ->values()
                    ->all();
            }

            return [
                'id' => $q->id,
                'order' => $q->order,
                'type' => $q->type,
                'prompt' => $q->prompt,
                'answered_count' => $answeredCount,
                'correct_count' => $correctCount,
                'accuracy_pct' => $accuracyPct,
                'option_distribution' => $optionDistribution,
                'top_text_answers' => $topTextAnswers,
            ];
        })->all();

        return [
            'session' => [
                'id' => $session->id,
                'pin' => $session->pin,
                'quiz_title' => $session->quiz_title_snapshot,
                'screen_mode' => $session->screen_mode,
                'offline_mode' => $session->offline_mode,
                'players_count' => $totalActivePlayers,
                'questions_count' => $session->questions->count(),
                'started_at' => $session->started_at?->toIso8601String(),
                'finished_at' => $session->finished_at?->toIso8601String(),
            ],
            'ranking' => $ranking,
            'questions' => $questionsStats,
        ];
    }
}

<?php

namespace App\Domain\GameSession\Services;

use App\Domain\GameSession\Enums\GamePhase;
use App\Domain\GameSession\Enums\ScreenMode;
use App\Domain\Quiz\Enums\CluesMode;
use App\Domain\Quiz\Enums\QuestionType;
use App\Domain\Quiz\Services\QuizMediaService;
use App\Models\GameSession;
use App\Models\GameSessionQuestion;
use App\Models\PlayerAnswer;
use App\Models\SessionPlayer;
use Illuminate\Support\Collection;

class SnapshotBuilder
{
    private const OPTION_COLORS = [
        'A' => 'red',
        'B' => 'blue',
        'C' => 'yellow',
        'D' => 'green',
    ];

    public function __construct(
        private readonly QuizMediaService $mediaService,
    ) {}

    /**
     * @return array{
     *     meta: array<string, mixed>,
     *     stage: array<string, mixed>,
     *     host: array<string, mixed>,
     *     single: array<string, mixed>,
     *     player_base: array<string, mixed>
     * }
     */
    public function buildAll(GameSession $session): array
    {
        $session->loadMissing(['questions', 'players']);

        $questions = $session->questions->sortBy('order')->values();
        $totalQuestions = $questions->count();
        $currentQuestion = $questions->get($session->current_question_index);

        $activePlayers = $session->players->where('is_banned', false)->values();
        $currentAnswers = $currentQuestion
            ? $session->answers()->where('session_question_id', $currentQuestion->id)->get()
            : collect();

        $nowIso = now()->toIso8601String();
        $phaseStartedIso = $session->phase_started_at?->toIso8601String();

        $stage = $this->buildStage($session, $currentQuestion, $totalQuestions, $activePlayers, $currentAnswers, $nowIso, $phaseStartedIso);
        $host = $this->buildHost($session, $currentQuestion, $totalQuestions, $currentAnswers, $nowIso, $phaseStartedIso);
        $single = array_merge($stage, [
            'offline_mode' => $session->offline_mode,
            'players' => $host['players'],
            'evaluation' => $host['evaluation'],
            'allowed_actions' => $host['allowed_actions'],
            'host_question_meta' => $host['question'],
        ]);
        $playerBase = $this->buildPlayerBase($session, $currentQuestion, $totalQuestions, $nowIso, $phaseStartedIso);

        $meta = [
            'phase_version' => $session->phase_version,
            'live_version' => $session->live_version,
            'phase' => $session->phase,
            'phase_started_at' => $phaseStartedIso,
            'duration_ms' => $session->phase_duration_ms,
        ];

        return [
            'meta' => $meta,
            'stage' => $stage,
            'host' => $host,
            'single' => $single,
            'player_base' => $playerBase,
        ];
    }

    /**
     * @param  array<string, mixed>  $playerBase
     * @return array<string, mixed>
     */
    public function attachPlayerPersonalBlock(array $playerBase, GameSession $session, SessionPlayer $player): array
    {
        $currentQuestion = $session->currentQuestion();
        $answer = $currentQuestion
            ? PlayerAnswer::query()
                ->where('session_player_id', $player->id)
                ->where('session_question_id', $currentQuestion->id)
                ->first()
            : null;

        $rank = SessionPlayer::query()
            ->where('game_session_id', $session->id)
            ->where('is_banned', false)
            ->where(function ($q) use ($player) {
                $q->where('score', '>', $player->score)
                    ->orWhere(function ($sub) use ($player) {
                        $sub->where('score', '=', $player->score)
                            ->where('current_streak', '>', $player->current_streak);
                    });
            })
            ->count() + 1;

        $isClueEditable = $session->phase === GamePhase::ClueActive->value
            && $currentQuestion?->type === QuestionType::Clues->value
            && $currentQuestion->clues_mode === CluesMode::Editable->value;

        $hasAnswered = $answer !== null;
        $canEdit = $isClueEditable || (! $hasAnswered && in_array($session->phase, [GamePhase::QuestionActive->value, GamePhase::ClueActive->value], true));

        $lastOutcome = null;
        if (in_array($session->phase, [GamePhase::QuestionResults->value, GamePhase::Leaderboard->value], true)) {
            if ($answer) {
                $lastOutcome = [
                    'is_correct' => (bool) $answer->is_correct,
                    'points_base' => $answer->points_base,
                    'points_streak' => $answer->points_streak,
                    'points_total' => $answer->points_base + $answer->points_streak,
                ];
            } else {
                $lastOutcome = [
                    'is_correct' => false,
                    'points_base' => 0,
                    'points_streak' => 0,
                    'points_total' => 0,
                ];
            }
        }

        $playerBase['server_now'] = now()->toIso8601String();
        $playerBase['me'] = [
            'player_id' => $player->id,
            'nickname' => $player->nickname,
            'score' => $player->score,
            'streak' => $player->current_streak,
            'rank' => $rank,
            'is_banned' => $player->is_banned,
            'has_answered' => $hasAnswered,
            'can_edit_answer' => $canEdit,
            'last_submitted_text' => $answer?->text_answer,
            'last_selected_option_ids' => $answer?->selected_option_ids,
            'last_question_outcome' => $lastOutcome,
        ];

        return $playerBase;
    }

    /**
     * @param  Collection<int, SessionPlayer>  $activePlayers
     * @param  Collection<int, PlayerAnswer>  $currentAnswers
     * @return array<string, mixed>
     */
    private function buildStage(
        GameSession $session,
        ?GameSessionQuestion $question,
        int $totalQuestions,
        Collection $activePlayers,
        Collection $currentAnswers,
        string $nowIso,
        ?string $phaseStartedIso,
    ): array {
        $phase = $session->phase;
        $answeredPlayerIds = $currentAnswers->pluck('session_player_id')->unique();
        $answeredCount = $activePlayers->whereIn('id', $answeredPlayerIds)->count();

        $stageQuestion = null;
        if ($question && $phase !== GamePhase::Lobby->value && $phase !== GamePhase::Finished->value) {
            $isIntro = $phase === GamePhase::QuestionIntro->value;
            $clues = null;
            $currentClue = null;
            $totalClues = 0;

            if ($question->type === QuestionType::Clues->value) {
                $allClues = $question->clues_json ?? [];
                $totalClues = count($allClues);
                if (! $isIntro) {
                    $visibleCount = in_array($phase, [GamePhase::Evaluating->value, GamePhase::QuestionResults->value, GamePhase::Leaderboard->value, GamePhase::Podium->value], true)
                        ? $totalClues
                        : min($totalClues, $session->current_clue_index + 1);

                    $clues = array_slice($allClues, 0, $visibleCount);
                    $currentClue = $allClues[$session->current_clue_index] ?? ($clues !== [] ? end($clues) : null);
                }
            }

            $options = null;
            if (! $isIntro && $question->type === QuestionType::Choice->value) {
                $options = collect($question->options_json ?? [])->map(fn (array $opt) => [
                    'id' => $opt['id'],
                    'label' => $opt['label'],
                    'text' => $opt['text'],
                    'color' => self::OPTION_COLORS[$opt['label']] ?? 'blue',
                ])->values()->all();
            }

            $stageMedia = null;
            if ($question->type !== QuestionType::Clues->value) {
                if (! $isIntro || (($question->media_json['type'] ?? null) === 'image')) {
                    $stageMedia = $question->media_json;
                }
            }

            $stageQuestion = [
                'index' => $session->current_question_index,
                'total' => $totalQuestions,
                'type' => $question->type,
                'prompt' => $question->prompt,
                'media' => $stageMedia,
                'options' => $options,
                'clues' => $clues,
                'current_clue' => $currentClue,
                'current_clue_index' => $session->current_clue_index,
                'total_clues' => $totalClues,
            ];
        }

        $solution = null;
        if ($question && in_array($phase, [GamePhase::Evaluating->value, GamePhase::QuestionResults->value], true)) {
            $solution = [
                'answer_text' => $question->answer_text,
                'accepted_answers' => $question->accepted_answers ?? [],
                'answer_image_url' => $question->answer_image_url,
            ];
        }

        $results = null;
        if ($question && $phase === GamePhase::QuestionResults->value) {
            $results = $this->buildQuestionResults($question, $activePlayers, $currentAnswers);
        }

        $leaderboard = null;
        if (in_array($phase, [GamePhase::Leaderboard->value, GamePhase::Podium->value], true)) {
            $leaderboard = $this->buildLeaderboard($activePlayers, $currentAnswers);
        }

        $quizCoverUrl = $session->quiz && filled($session->quiz->cover_image_path)
            ? $this->mediaService->publicUrlFor('image', $session->quiz->cover_image_path, $session->quiz->id)
            : null;

        return [
            'version' => $session->live_version,
            'phase_version' => $session->phase_version,
            'server_now' => $nowIso,
            'pin' => $session->pin,
            'quiz_title' => $session->quiz_title_snapshot,
            'quiz_cover_url' => $quizCoverUrl,
            'phase' => $phase,
            'phase_started_at' => $phaseStartedIso,
            'duration_ms' => $session->phase_duration_ms,
            'screen_mode' => $session->screen_mode,
            'players_count' => $activePlayers->count(),
            'answered_count' => $answeredCount,
            'lobby' => [
                'join_url' => url("/join?pin={$session->pin}"),
                'players' => $activePlayers->map(fn (SessionPlayer $p) => [
                    'id' => $p->id,
                    'nickname' => $p->nickname,
                ])->values()->all(),
            ],
            'question' => $stageQuestion,
            'solution' => $solution,
            'results' => $results,
            'leaderboard' => $leaderboard,
        ];
    }

    /**
     * @param  Collection<int, PlayerAnswer>  $currentAnswers
     * @return array<string, mixed>
     */
    private function buildHost(
        GameSession $session,
        ?GameSessionQuestion $question,
        int $totalQuestions,
        Collection $currentAnswers,
        string $nowIso,
        ?string $phaseStartedIso,
    ): array {
        $answeredIds = $currentAnswers->pluck('session_player_id')->flip();
        $recentThreshold = now()->subSeconds(10);

        $players = $session->players->sortByDesc('score')->values()->map(fn (SessionPlayer $p) => [
            'id' => $p->id,
            'nickname' => $p->nickname,
            'score' => $p->score,
            'streak' => $p->current_streak,
            'connected' => $p->last_seen_at !== null && $p->last_seen_at->greaterThanOrEqualTo($recentThreshold),
            'has_answered' => $answeredIds->has($p->id),
            'is_banned' => $p->is_banned,
        ])->all();

        $evaluation = $this->buildEvaluationBlock($session, $question, $currentAnswers);

        $hostQuestion = null;
        if ($question) {
            $hostQuestion = [
                'id' => $question->id,
                'index' => $session->current_question_index,
                'total' => $totalQuestions,
                'type' => $question->type,
                'clues_mode' => $question->clues_mode,
                'current_clue_index' => $session->current_clue_index,
                'total_clues' => count($question->clues_json ?? []),
                'prompt' => $question->prompt,
                'accepted_answers' => $question->accepted_answers ?? [],
            ];
        }

        return [
            'session_id' => $session->id,
            'version' => $session->live_version,
            'phase_version' => $session->phase_version,
            'server_now' => $nowIso,
            'pin' => $session->pin,
            'quiz_title' => $session->quiz_title_snapshot,
            'quiz_cover_url' => $session->quiz && filled($session->quiz->cover_image_path)
                ? $this->mediaService->publicUrlFor('image', $session->quiz->cover_image_path, $session->quiz->id)
                : null,
            'phase' => $session->phase,
            'phase_started_at' => $phaseStartedIso,
            'duration_ms' => $session->phase_duration_ms,
            'screen_mode' => $session->screen_mode,
            'offline_mode' => $session->offline_mode,
            'question' => $hostQuestion,
            'players' => $players,
            'evaluation' => $evaluation,
            'allowed_actions' => $this->allowedHostActions($session, $question, $totalQuestions, $evaluation['pending_count']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPlayerBase(
        GameSession $session,
        ?GameSessionQuestion $question,
        int $totalQuestions,
        string $nowIso,
        ?string $phaseStartedIso,
    ): array {
        $playerQuestion = null;

        if ($question && $session->phase !== GamePhase::Lobby->value && $session->phase !== GamePhase::Finished->value) {
            $choiceConfig = null;
            if ($question->type === QuestionType::Choice->value) {
                $options = $question->options_json ?? [];
                $correctCount = collect($options)->where('is_correct', true)->count();

                // Mobile receives ONLY id, label, color (never option text!)
                $choiceConfig = [
                    'options' => collect($options)->map(fn (array $opt) => [
                        'id' => $opt['id'],
                        'label' => $opt['label'],
                        'color' => self::OPTION_COLORS[$opt['label']] ?? 'blue',
                    ])->values()->all(),
                    'requires_submit' => $correctCount > 1,
                ];
            }

            $playerQuestion = [
                'index' => $session->current_question_index,
                'total' => $totalQuestions,
                'type' => $question->type,
                'prompt' => $session->show_question_on_mobile ? $question->prompt : null,
                'clue_index' => $question->type === QuestionType::Clues->value ? $session->current_clue_index : null,
                'total_clues' => $question->type === QuestionType::Clues->value ? count($question->clues_json ?? []) : null,
                'choice_config' => $choiceConfig,
            ];
        }

        return [
            'version' => $session->phase_version,
            'server_now' => $nowIso,
            'pin' => $session->pin,
            'quiz_title' => $session->quiz_title_snapshot,
            'quiz_cover_url' => $session->quiz && filled($session->quiz->cover_image_path)
                ? $this->mediaService->publicUrlFor('image', $session->quiz->cover_image_path, $session->quiz->id)
                : null,
            'phase' => $session->phase,
            'phase_started_at' => $phaseStartedIso,
            'duration_ms' => $session->phase_duration_ms,
            'question' => $playerQuestion,
        ];
    }

    /**
     * @param  Collection<int, SessionPlayer>  $activePlayers
     * @param  Collection<int, PlayerAnswer>  $currentAnswers
     * @return array<string, mixed>
     */
    private function buildQuestionResults(GameSessionQuestion $question, Collection $activePlayers, Collection $currentAnswers): array
    {
        $activeIds = $activePlayers->pluck('id')->all();
        $validAnswers = $currentAnswers->whereIn('session_player_id', $activeIds);

        $correctOptionIds = [];
        $distribution = [];

        if ($question->type === QuestionType::Choice->value) {
            foreach ($question->options_json ?? [] as $opt) {
                if (! empty($opt['is_correct'])) {
                    $correctOptionIds[] = (int) $opt['id'];
                }

                $count = $validAnswers->filter(
                    fn (PlayerAnswer $a) => in_array((int) $opt['id'], array_map('intval', $a->selected_option_ids ?? []), true)
                )->count();

                $distribution[] = [
                    'id' => $opt['id'],
                    'label' => $opt['label'],
                    'text' => $opt['text'],
                    'count' => $count,
                    'is_correct' => (bool) ($opt['is_correct'] ?? false),
                ];
            }
        }

        $correctCount = $validAnswers->where('is_correct', true)->count();
        $incorrectCount = max(0, $activePlayers->count() - $correctCount);

        return [
            'correct_option_ids' => $correctOptionIds,
            'accepted_answers' => $question->accepted_answers ?? [],
            'distribution' => $distribution,
            'correct_count' => $correctCount,
            'incorrect_count' => $incorrectCount,
        ];
    }

    /**
     * @param  Collection<int, SessionPlayer>  $activePlayers
     * @param  Collection<int, PlayerAnswer>  $currentAnswers
     * @return list<array<string, mixed>>
     */
    private function buildLeaderboard(Collection $activePlayers, Collection $currentAnswers): array
    {
        $answersByPlayer = $currentAnswers->keyBy('session_player_id');

        return $activePlayers
            ->sort(function (SessionPlayer $a, SessionPlayer $b): int {
                if ($a->score !== $b->score) {
                    return $b->score <=> $a->score;
                }

                return $b->current_streak <=> $a->current_streak;
            })
            ->values()
            ->map(function (SessionPlayer $p, int $idx) use ($answersByPlayer): array {
                $ans = $answersByPlayer->get($p->id);
                $delta = $ans ? ($ans->points_base + $ans->points_streak) : 0;

                return [
                    'rank' => $idx + 1,
                    'player_id' => $p->id,
                    'nickname' => $p->nickname,
                    'score' => $p->score,
                    'streak' => $p->current_streak,
                    'delta' => $delta,
                ];
            })
            ->all();
    }

    /**
     * @param  Collection<int, PlayerAnswer>  $currentAnswers
     * @return array{visible: bool, pending_count: int, groups: list<array<string, mixed>>}
     */
    private function buildEvaluationBlock(GameSession $session, ?GameSessionQuestion $question, Collection $currentAnswers): array
    {
        if (! $question || $question->type === QuestionType::Choice->value) {
            return ['visible' => false, 'pending_count' => 0, 'groups' => []];
        }

        $phase = $session->phase;

        // Anti-spoiler rule for single-screen mode
        if ($session->screen_mode === ScreenMode::Single->value && in_array($phase, [GamePhase::QuestionActive->value, GamePhase::ClueActive->value], true)) {
            return ['visible' => false, 'pending_count' => 0, 'groups' => []];
        }

        $isLiveClueLocked = $session->screen_mode === ScreenMode::Dual->value
            && $phase === GamePhase::ClueActive->value
            && $question->type === QuestionType::Clues->value
            && $question->clues_mode === CluesMode::Locked->value;

        $isLiveTextDual = $session->screen_mode === ScreenMode::Dual->value
            && $phase === GamePhase::QuestionActive->value
            && $question->type === QuestionType::Text->value;

        $visible = $phase === GamePhase::Evaluating->value || $isLiveClueLocked || $isLiveTextDual;

        if (! $visible) {
            return ['visible' => false, 'pending_count' => 0, 'groups' => []];
        }

        $groups = [];
        $pendingCount = 0;

        foreach ($currentAnswers->groupBy('normalized_text') as $normalized => $items) {
            $statuses = $items->pluck('is_correct')->unique();
            $status = 'pending';
            if ($statuses->count() === 1) {
                $only = $statuses->first();
                if ($only === true) {
                    $status = 'approved';
                } elseif ($only === false) {
                    $status = 'rejected';
                }
            }

            if ($status === 'pending') {
                $pendingCount += $items->whereNull('is_correct')->count();
            }

            $groups[] = [
                'normalized_text' => (string) $normalized,
                'display_samples' => $items->pluck('text_answer')->filter()->unique()->take(3)->values()->all(),
                'answer_ids' => $items->pluck('id')->values()->all(),
                'count' => $items->count(),
                'status' => $status,
                'evaluated_by' => $items->pluck('evaluated_by')->filter()->first(),
            ];
        }

        return [
            'visible' => true,
            'pending_count' => $pendingCount,
            'groups' => $groups,
        ];
    }

    /**
     * @return list<string>
     */
    private function allowedHostActions(GameSession $session, ?GameSessionQuestion $question, int $totalQuestions, int $pendingEvalCount): array
    {
        $actions = [];
        $phase = $session->phase;
        $hasMoreQuestions = ($session->current_question_index + 1) < $totalQuestions;

        switch ($phase) {
            case GamePhase::Lobby->value:
                if ($session->players->where('is_banned', false)->count() >= 1) {
                    $actions[] = 'start';
                }
                $actions[] = 'ban_player';
                $actions[] = 'finish';
                break;

            case GamePhase::QuestionIntro->value:
                $actions[] = 'activate_question';
                $actions[] = 'ban_player';
                $actions[] = 'finish';
                break;

            case GamePhase::QuestionActive->value:
                $actions[] = 'close_question';
                $actions[] = 'ban_player';
                $actions[] = 'finish';
                break;

            case GamePhase::ClueActive->value:
                $totalClues = count($question?->clues_json ?? []);
                if (($session->current_clue_index + 1) < $totalClues) {
                    $actions[] = 'next_clue';
                }
                $actions[] = 'close_question';
                $actions[] = 'ban_player';
                $actions[] = 'finish';
                break;

            case GamePhase::Evaluating->value:
                if ($pendingEvalCount === 0) {
                    $actions[] = 'confirm_evaluation';
                }
                $actions[] = 'ban_player';
                $actions[] = 'finish';
                break;

            case GamePhase::QuestionResults->value:
                if ($hasMoreQuestions) {
                    $actions[] = 'show_leaderboard';
                } else {
                    $actions[] = 'show_leaderboard';
                    $actions[] = 'show_podium';
                }
                $actions[] = 'finish';
                break;

            case GamePhase::Leaderboard->value:
                $actions[] = $hasMoreQuestions ? 'next_question' : 'show_podium';
                $actions[] = 'finish';
                break;

            case GamePhase::Podium->value:
                $actions[] = 'restart_to_lobby';
                $actions[] = 'finish';
                break;
        }

        return $actions;
    }
}

<?php

namespace App\Domain\GameSession\Services;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Domain\GameSession\Enums\GamePhase;
use App\Domain\GameSession\Enums\GameSessionStatus;
use App\Domain\Quiz\Enums\QuestionType;
use App\Domain\Realtime\RealtimeManager;
use App\Models\GameSession;
use App\Models\GameSessionQuestion;
use App\Models\PlayerAnswer;
use App\Models\SessionPlayer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GameStateMachine
{
    public function __construct(
        private readonly ScoringEngine $scoringEngine,
        private readonly RealtimeManager $realtime,
        private readonly SystemSettingsService $settings,
    ) {}

    public function transition(GameSession $session, string $action, ?int $expectedPhaseVersion = null): GameSession
    {
        $updated = DB::transaction(function () use ($session, $action, $expectedPhaseVersion): GameSession {
            /** @var GameSession $locked */
            $locked = GameSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($expectedPhaseVersion !== null && $locked->phase_version !== $expectedPhaseVersion) {
                throw ValidationException::withMessages([
                    'version' => 'El estado de la partida cambió antes de procesar la acción.',
                ]);
            }

            match ($action) {
                'start' => $this->handleStart($locked),
                'activate_question' => $this->handleActivateQuestion($locked),
                'next_clue' => $this->handleNextClue($locked),
                'close_question' => $this->handleCloseQuestion($locked),
                'confirm_evaluation' => $this->handleConfirmEvaluation($locked),
                'show_leaderboard' => $this->handleShowLeaderboard($locked),
                'next_question' => $this->handleNextQuestion($locked),
                'show_podium' => $this->handleShowPodium($locked),
                'finish' => $this->handleFinish($locked),
                default => throw ValidationException::withMessages(['action' => "Acción no válida: {$action}"]),
            };

            $locked->phase_version++;
            $locked->live_version++;
            $locked->save();

            return $locked->fresh(['questions', 'players']);
        });

        if ($updated->phase === GamePhase::Finished->value) {
            $this->realtime->driver()->purge($updated->pin);
        } else {
            $this->realtime->driver()->publish($updated, phaseChanged: true);
        }

        return $updated;
    }

    /**
     * Lazy server-side timer expiration for daemonless shared hosting.
     */
    public function closeExpiredPhaseIfNeeded(GameSession $session): GameSession
    {
        if (! in_array($session->phase, [GamePhase::QuestionIntro->value, GamePhase::QuestionActive->value, GamePhase::ClueActive->value], true)) {
            return $session;
        }

        if (! $session->phase_started_at || ! $session->phase_duration_ms) {
            return $session;
        }

        $graceMs = $session->phase === GamePhase::QuestionIntro->value
            ? 0
            : $this->settings->getInt('grace_margin_ms', (int) config('cdquiz.grace_margin_ms', 500));
        $deadline = $session->phase_started_at->copy()->addMilliseconds($session->phase_duration_ms + $graceMs);

        if (now()->lessThanOrEqualTo($deadline)) {
            return $session;
        }

        $action = 'close_question';
        if ($session->phase === GamePhase::QuestionIntro->value) {
            $action = 'activate_question';
        } elseif ($session->phase === GamePhase::ClueActive->value) {
            $question = $session->currentQuestion();
            $totalClues = count($question?->clues_json ?? []);
            if (($session->current_clue_index + 1) < $totalClues) {
                $action = 'next_clue';
            }
        }

        try {
            return $this->transition($session, $action, $session->phase_version);
        } catch (ValidationException) {
            // Another concurrent request already transitioned this phase
            return $session->fresh(['questions', 'players']);
        }
    }

    private function handleStart(GameSession $session): void
    {
        if ($session->phase !== GamePhase::Lobby->value) {
            throw ValidationException::withMessages(['action' => 'La partida solo puede iniciarse desde el Lobby.']);
        }

        $activePlayersCount = $session->players()->where('is_banned', false)->count();
        if ($activePlayersCount < 1) {
            throw ValidationException::withMessages(['action' => 'Se necesita al menos 1 jugador conectado para iniciar la partida.']);
        }

        $firstQuestion = $session->questions()->where('order', 0)->first();
        if (! $firstQuestion) {
            throw ValidationException::withMessages(['action' => 'La sesión no tiene preguntas válidas.']);
        }

        $session->status = GameSessionStatus::Active->value;
        $session->started_at = now();
        $session->current_question_index = 0;
        $session->current_clue_index = 0;

        $this->enterQuestionIntro($session);
    }

    private function handleActivateQuestion(GameSession $session): void
    {
        if ($session->phase !== GamePhase::QuestionIntro->value) {
            throw ValidationException::withMessages(['action' => 'La pregunta solo se puede activar desde la pantalla de introducción.']);
        }

        $question = $session->currentQuestion();
        if (! $question) {
            throw ValidationException::withMessages(['action' => 'Pregunta actual no encontrada.']);
        }

        $this->activateQuestionPhase($session, $question);
    }

    private function handleNextClue(GameSession $session): void
    {
        if ($session->phase !== GamePhase::ClueActive->value) {
            throw ValidationException::withMessages(['action' => 'No hay una prueba de pistas activa.']);
        }

        $question = $session->currentQuestion();
        $totalClues = count($question?->clues_json ?? []);

        if (($session->current_clue_index + 1) >= $totalClues) {
            $this->handleCloseQuestion($session);

            return;
        }

        $session->current_clue_index++;
        $session->phase_started_at = now();
        $session->phase_duration_ms = max(5, (int) $question->time_limit) * 1000;
    }

    private function handleCloseQuestion(GameSession $session): void
    {
        if (! in_array($session->phase, [GamePhase::QuestionActive->value, GamePhase::ClueActive->value], true)) {
            throw ValidationException::withMessages(['action' => 'No hay ninguna pregunta abierta para cerrar.']);
        }

        $question = $session->currentQuestion();
        if (! $question) {
            throw ValidationException::withMessages(['action' => 'Pregunta actual no encontrada.']);
        }

        $session->phase_started_at = now();
        $session->phase_duration_ms = null;

        if ($question->type === QuestionType::Choice->value) {
            $this->scoreChoiceQuestion($session, $question);
            $session->phase = GamePhase::QuestionResults->value;

            return;
        }

        // For text & clues, run pre-auto-evaluation (if enabled) and enter EVALUATING
        if ($question->auto_eval_enabled && ! empty($question->accepted_answers)) {
            $pendingAnswers = PlayerAnswer::query()
                ->where('session_question_id', $question->id)
                ->whereNull('is_correct')
                ->get();

            foreach ($pendingAnswers as $answer) {
                if (TextNormalizer::matchesAccepted((string) $answer->text_answer, $question->accepted_answers)) {
                    $answer->forceFill([
                        'is_correct' => true,
                        'evaluated_by' => 'auto',
                    ])->save();
                }
            }
        }

        $session->phase = GamePhase::Evaluating->value;
    }

    private function handleConfirmEvaluation(GameSession $session): void
    {
        if ($session->phase !== GamePhase::Evaluating->value) {
            throw ValidationException::withMessages(['action' => 'La partida no está en fase de evaluación.']);
        }

        $question = $session->currentQuestion();
        if (! $question) {
            throw ValidationException::withMessages(['action' => 'Pregunta actual no encontrada.']);
        }

        $pendingCount = PlayerAnswer::query()
            ->where('session_question_id', $question->id)
            ->whereNull('is_correct')
            ->count();

        if ($pendingCount > 0) {
            throw ValidationException::withMessages([
                'action' => "Quedan {$pendingCount} respuesta(s) sin evaluar antes de publicar resultados.",
            ]);
        }

        $this->scoreTextOrCluesQuestion($session, $question);

        // Once evaluated & confirmed, move directly to the provisional ranking (Top 5 + round delta)
        $session->phase = GamePhase::Leaderboard->value;
        $session->phase_started_at = now();
        $session->phase_duration_ms = null;
    }

    private function handleShowLeaderboard(GameSession $session): void
    {
        if ($session->phase !== GamePhase::QuestionResults->value) {
            throw ValidationException::withMessages(['action' => 'Solo se puede mostrar el ranking tras los resultados de la pregunta.']);
        }

        $session->phase = GamePhase::Leaderboard->value;
        $session->phase_started_at = now();
        $session->phase_duration_ms = null;
    }

    private function handleNextQuestion(GameSession $session): void
    {
        if ($session->phase !== GamePhase::Leaderboard->value) {
            throw ValidationException::withMessages(['action' => 'Avanza a la siguiente pregunta desde el ranking.']);
        }

        $nextIndex = $session->current_question_index + 1;
        $nextQuestion = $session->questions()->where('order', $nextIndex)->first();

        if (! $nextQuestion) {
            $this->handleShowPodium($session);

            return;
        }

        $session->current_question_index = $nextIndex;
        $session->current_clue_index = 0;

        $this->enterQuestionIntro($session);
    }

    private function handleShowPodium(GameSession $session): void
    {
        if (! in_array($session->phase, [GamePhase::Leaderboard->value, GamePhase::QuestionResults->value], true)) {
            throw ValidationException::withMessages(['action' => 'No se puede mostrar el podio en la fase actual.']);
        }

        $totalQuestions = $session->questions()->count();
        if (($session->current_question_index + 1) < $totalQuestions) {
            throw ValidationException::withMessages(['action' => 'Aún quedan preguntas pendientes antes del podio final.']);
        }

        $session->phase = GamePhase::Podium->value;
        $session->phase_started_at = now();
        $session->phase_duration_ms = null;
    }

    private function handleFinish(GameSession $session): void
    {
        $session->status = GameSessionStatus::Finished->value;
        $session->phase = GamePhase::Finished->value;
        $session->finished_at = now();
        $session->phase_started_at = now();
        $session->phase_duration_ms = null;
    }

    private function enterQuestionIntro(GameSession $session): void
    {
        $session->phase = GamePhase::QuestionIntro->value;
        $session->phase_started_at = now();
        $session->phase_duration_ms = 3000;
    }

    private function activateQuestionPhase(GameSession $session, GameSessionQuestion $question): void
    {
        $session->phase = $question->type === QuestionType::Clues->value
            ? GamePhase::ClueActive->value
            : GamePhase::QuestionActive->value;
        $session->phase_started_at = now();
        $session->phase_duration_ms = max(5, (int) $question->time_limit) * 1000;
    }

    private function scoreChoiceQuestion(GameSession $session, GameSessionQuestion $question): void
    {
        $correctOptionIds = collect($question->options_json ?? [])
            ->where('is_correct', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $durationMs = max(5, (int) $question->time_limit) * 1000;
        $answersByPlayer = PlayerAnswer::query()
            ->where('session_question_id', $question->id)
            ->get()
            ->keyBy('session_player_id');

        $activePlayers = $session->players()->where('is_banned', false)->get();

        foreach ($activePlayers as $player) {
            /** @var PlayerAnswer|null $answer */
            $answer = $answersByPlayer->get($player->id);

            if (! $answer) {
                $this->resetPlayerStreak($player);
                continue;
            }

            $isCorrect = $this->scoringEngine->evaluateChoice($answer->selected_option_ids ?? [], $correctOptionIds);
            $base = $this->scoringEngine->calculateStandardBase($answer->elapsed_ms, $durationMs, $isCorrect);

            $this->applyOutcomeToPlayerAndAnswer($session, $player, $answer, $isCorrect, $base, 'auto');
        }
    }

    private function scoreTextOrCluesQuestion(GameSession $session, GameSessionQuestion $question): void
    {
        $durationMs = max(5, (int) $question->time_limit) * 1000;
        $totalClues = count($question->clues_json ?? []);
        $answersByPlayer = PlayerAnswer::query()
            ->where('session_question_id', $question->id)
            ->get()
            ->keyBy('session_player_id');

        $activePlayers = $session->players()->where('is_banned', false)->get();

        foreach ($activePlayers as $player) {
            /** @var PlayerAnswer|null $answer */
            $answer = $answersByPlayer->get($player->id);

            if (! $answer) {
                $this->resetPlayerStreak($player);
                continue;
            }

            $isCorrect = (bool) $answer->is_correct;
            $base = $question->type === QuestionType::Clues->value
                ? $this->scoringEngine->calculateCluesBase(
                    (int) ($answer->clue_index_at_submit ?? 0),
                    max(1, $totalClues),
                    $answer->elapsed_ms,
                    $durationMs,
                    $isCorrect,
                )
                : $this->scoringEngine->calculateStandardBase($answer->elapsed_ms, $durationMs, $isCorrect);

            $this->applyOutcomeToPlayerAndAnswer($session, $player, $answer, $isCorrect, $base, $answer->evaluated_by ?? 'host');
        }
    }

    private function applyOutcomeToPlayerAndAnswer(
        GameSession $session,
        SessionPlayer $player,
        PlayerAnswer $answer,
        bool $isCorrect,
        int $pointsBase,
        string $evaluatedBy,
    ): void {
        if ($isCorrect) {
            $newStreak = $player->current_streak + 1;
            $pointsStreak = $this->scoringEngine->calculateStreakBonus($newStreak, $session->streak_enabled);

            $player->forceFill([
                'score' => $player->score + $pointsBase + $pointsStreak,
                'current_streak' => $newStreak,
            ])->save();

            $answer->forceFill([
                'is_correct' => true,
                'evaluated_by' => $evaluatedBy,
                'points_base' => $pointsBase,
                'points_streak' => $pointsStreak,
            ])->save();
        } else {
            $this->resetPlayerStreak($player);

            $answer->forceFill([
                'is_correct' => false,
                'evaluated_by' => $evaluatedBy,
                'points_base' => 0,
                'points_streak' => 0,
            ])->save();
        }
    }

    private function resetPlayerStreak(SessionPlayer $player): void
    {
        if ($player->current_streak !== 0) {
            $player->forceFill(['current_streak' => 0])->save();
        }
    }
}

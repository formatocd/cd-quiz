<?php

namespace App\Domain\GameSession\Services;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Domain\GameSession\Enums\GamePhase;
use App\Domain\GameSession\Enums\GameSessionStatus;
use App\Domain\GameSession\Enums\ScreenMode;
use App\Domain\Quiz\Enums\CluesMode;
use App\Domain\Quiz\Enums\MediaType;
use App\Domain\Quiz\Enums\QuestionType;
use App\Domain\Quiz\Services\QuizMediaService;
use App\Domain\Realtime\RealtimeManager;
use App\Models\GameSession;
use App\Models\PlayerAnswer;
use App\Models\Quiz;
use App\Models\SessionPlayer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GameSessionService
{
    public function __construct(
        private readonly SystemSettingsService $settings,
        private readonly QuizMediaService $mediaService,
        private readonly SnapshotBuilder $snapshotBuilder,
        private readonly GameStateMachine $stateMachine,
        private readonly RealtimeManager $realtime,
    ) {}

    /**
     * @return array{session: GameSession, stage_token: string}
     */
    public function createSession(
        User $host,
        Quiz $quiz,
        ScreenMode $screenMode,
        bool $offlineMode,
        ?int $questionCount = null,
        bool $randomizeQuestions = false,
    ): array {
        if (! $quiz->isPublished()) {
            throw ValidationException::withMessages([
                'quiz' => 'Solo se pueden lanzar partidas de quizzes publicados.',
            ]);
        }

        $quiz->load(['questions.options', 'questions.clues']);

        $validQuestions = $quiz->questions->filter(function ($q) use ($offlineMode): bool {
            if ($offlineMode && $q->usesYoutube()) {
                return false;
            }

            return true;
        })->values();

        if ($validQuestions->isEmpty()) {
            $message = $offlineMode
                ? 'No se puede iniciar en modo Sin conexión porque el 100% de las preguntas dependen de YouTube.'
                : 'El quiz no contiene preguntas.';

            throw ValidationException::withMessages(['offline_mode' => $message]);
        }

        $requestedCount = $questionCount ?? $quiz->default_question_count;
        $effectiveCount = $requestedCount !== null
            ? max(1, min($requestedCount, $validQuestions->count()))
            : $validQuestions->count();
        $shouldRandomize = $randomizeQuestions || ($effectiveCount < $validQuestions->count());

        $selectedQuestions = $shouldRandomize
            ? $validQuestions->shuffle()->take($effectiveCount)->values()
            : $validQuestions->take($effectiveCount)->values();

        $stageToken = bin2hex(random_bytes(24));

        $session = DB::transaction(function () use ($host, $quiz, $screenMode, $offlineMode, $effectiveCount, $shouldRandomize, $selectedQuestions, $stageToken): GameSession {
            $pin = $this->generateUniquePin();

            $session = GameSession::query()->create([
                'quiz_id' => $quiz->id,
                'quiz_title_snapshot' => $quiz->title,
                'host_user_id' => $host->id,
                'pin' => $pin,
                'stage_token_hash' => hash('sha256', $stageToken),
                'status' => GameSessionStatus::Lobby->value,
                'screen_mode' => $screenMode->value,
                'offline_mode' => $offlineMode,
                'question_count' => $effectiveCount,
                'randomize_questions' => $shouldRandomize,
                'show_question_on_mobile' => $quiz->show_question_on_mobile,
                'streak_enabled' => $quiz->streak_enabled,
                'phase' => GamePhase::Lobby->value,
                'current_question_index' => 0,
                'current_clue_index' => 0,
                'phase_version' => 1,
                'live_version' => 1,
            ]);

            $this->snapshotQuestionsIntoSession($session, $quiz, $selectedQuestions);

            return $session->load(['questions', 'players']);
        });

        $this->realtime->driver()->publish($session, phaseChanged: true);

        return ['session' => $session, 'stage_token' => $stageToken];
    }

    /**
     * Archive the finished podium session (preserving full history) and create a new LOBBY session
     * with the exact same PIN, stage_token, and non-banned players (score reset to 0) + fresh random questions.
     */
    public function restartToLobby(GameSession $previousSession): GameSession
    {
        if ($previousSession->phase !== GamePhase::Podium->value) {
            throw ValidationException::withMessages([
                'action' => 'Solo se puede volver al Lobby para reiniciar desde el podio final.',
            ]);
        }

        $quiz = $previousSession->quiz()->with(['questions.options', 'questions.clues'])->first();
        if (! $quiz) {
            throw ValidationException::withMessages([
                'quiz' => 'El quiz original ya no existe y no se puede reiniciar.',
            ]);
        }

        $validQuestions = $quiz->questions->filter(function ($q) use ($previousSession): bool {
            if ($previousSession->offline_mode && $q->usesYoutube()) {
                return false;
            }

            return true;
        })->values();

        if ($validQuestions->isEmpty()) {
            throw ValidationException::withMessages(['quiz' => 'No quedan preguntas válidas en el quiz.']);
        }

        $effectiveCount = $previousSession->question_count
            ? max(1, min($previousSession->question_count, $validQuestions->count()))
            : $validQuestions->count();
        $shouldRandomize = $previousSession->randomize_questions || ($effectiveCount < $validQuestions->count());

        // Prefer questions that were NOT played in the immediately preceding round
        $playedIds = $previousSession->questions()->pluck('original_question_id')->filter()->all();
        if ($shouldRandomize) {
            $unplayed = $validQuestions->reject(fn ($q) => in_array($q->id, $playedIds, true))->shuffle()->values();
            if ($unplayed->count() >= $effectiveCount) {
                $selectedQuestions = $unplayed->take($effectiveCount)->values();
            } else {
                $played = $validQuestions->filter(fn ($q) => in_array($q->id, $playedIds, true))->shuffle()->values();
                $selectedQuestions = $unplayed->concat($played)->take($effectiveCount)->values();
            }
        } else {
            $selectedQuestions = $validQuestions->take($effectiveCount)->values();
        }

        $newSession = DB::transaction(function () use ($previousSession, $quiz, $effectiveCount, $shouldRandomize, $selectedQuestions): GameSession {
            /** @var GameSession $lockedPrev */
            $lockedPrev = GameSession::query()->whereKey($previousSession->id)->lockForUpdate()->firstOrFail();

            // 1. Archive previous session cleanly in history
            $lockedPrev->forceFill([
                'status' => GameSessionStatus::Finished->value,
                'phase' => GamePhase::Finished->value,
                'finished_at' => now(),
                'phase_started_at' => now(),
                'phase_duration_ms' => null,
            ])->save();

            // 2. Create fresh LOBBY session with same PIN & higher monotonic versions so all clients auto-update
            $nextSession = GameSession::query()->create([
                'quiz_id' => $quiz->id,
                'quiz_title_snapshot' => $quiz->title,
                'host_user_id' => $lockedPrev->host_user_id,
                'pin' => $lockedPrev->pin,
                'stage_token_hash' => $lockedPrev->stage_token_hash,
                'status' => GameSessionStatus::Lobby->value,
                'screen_mode' => $lockedPrev->screen_mode,
                'offline_mode' => $lockedPrev->offline_mode,
                'question_count' => $effectiveCount,
                'randomize_questions' => $shouldRandomize,
                'show_question_on_mobile' => $quiz->show_question_on_mobile,
                'streak_enabled' => $quiz->streak_enabled,
                'phase' => GamePhase::Lobby->value,
                'current_question_index' => 0,
                'current_clue_index' => 0,
                'phase_version' => $lockedPrev->phase_version + 1,
                'live_version' => $lockedPrev->live_version + 1,
            ]);

            $this->snapshotQuestionsIntoSession($nextSession, $quiz, $selectedQuestions);

            // 3. Carry over all non-banned players seamlessly with their existing reconnect_token_hash
            $previousPlayers = $lockedPrev->players()->where('is_banned', false)->get();
            foreach ($previousPlayers as $prevPlayer) {
                $nextSession->players()->create([
                    'nickname' => $prevPlayer->nickname,
                    'nickname_normalized' => $prevPlayer->nickname_normalized,
                    'reconnect_token_hash' => $prevPlayer->reconnect_token_hash,
                    'score' => 0,
                    'current_streak' => 0,
                    'is_banned' => false,
                    'last_seen_at' => now(),
                ]);
            }

            return $nextSession->load(['questions', 'players']);
        });

        $this->realtime->driver()->publish($newSession, phaseChanged: true);

        return $newSession;
    }

    /**
     * Rename a player (allowed for player in LOBBY, or for Host at any time).
     */
    public function renamePlayer(GameSession $session, SessionPlayer $player, string $newNickname, bool $byHost = false): SessionPlayer
    {
        if ($player->game_session_id !== $session->id) {
            abort(404);
        }

        if ($player->is_banned) {
            abort(403, 'Jugador expulsado.');
        }

        if (! $byHost && $session->phase !== GamePhase::Lobby->value) {
            abort(409, 'Solo puedes cambiar tu apodo en la sala de espera antes de empezar.');
        }

        $clean = trim($newNickname);
        $normalized = TextNormalizer::normalize($clean);

        if ($clean === '' || $normalized === '') {
            throw ValidationException::withMessages(['nickname' => 'Introduce un apodo válido.']);
        }

        DB::transaction(function () use ($session, $player, $clean, $normalized): void {
            $duplicate = SessionPlayer::query()
                ->where('game_session_id', $session->id)
                ->where('nickname_normalized', $normalized)
                ->where('id', '!=', $player->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['nickname' => 'Ese apodo ya está en uso en esta sala.']);
            }

            $player->forceFill([
                'nickname' => $clean,
                'nickname_normalized' => $normalized,
                'last_seen_at' => now(),
            ])->save();

            GameSession::query()->whereKey($session->id)->update([
                'phase_version' => DB::raw('phase_version + 1'),
                'live_version' => DB::raw('live_version + 1'),
            ]);
        });

        $fresh = $session->fresh(['questions', 'players']);
        $this->realtime->driver()->publish($fresh, phaseChanged: true);

        return $player->fresh();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Question>  $selectedQuestions
     */
    private function snapshotQuestionsIntoSession(GameSession $session, Quiz $quiz, $selectedQuestions): void
    {
        foreach ($selectedQuestions as $order => $q) {
            $effectiveTime = $q->time_limit
                ?? ($q->type === QuestionType::Clues->value ? $quiz->default_clue_time : $quiz->default_time);

            $mediaJson = null;
            if ($q->type !== QuestionType::Clues->value && $q->media_type !== MediaType::None->value && filled($q->media_path)) {
                $mediaJson = [
                    'type' => $q->media_type,
                    'url' => $this->mediaService->publicUrlFor($q->media_type, $q->media_path, $quiz->id),
                    'start_sec' => $q->media_start,
                    'end_sec' => $q->media_end,
                ];
            }

            $optionsJson = $q->type === QuestionType::Choice->value
                ? $q->options->map(fn ($opt) => [
                    'id' => $opt->id,
                    'label' => $opt->label,
                    'text' => $opt->text,
                    'is_correct' => $opt->is_correct,
                ])->values()->all()
                : null;

            $cluesJson = $q->type === QuestionType::Clues->value
                ? $q->clues->values()->map(fn ($clue, $idx) => [
                    'index' => $idx,
                    'text' => $clue->text,
                    'media' => ($clue->media_type !== MediaType::None->value && filled($clue->media_path))
                        ? [
                            'type' => $clue->media_type,
                            'url' => $this->mediaService->publicUrlFor($clue->media_type, $clue->media_path, $quiz->id),
                            'start_sec' => $clue->media_start,
                            'end_sec' => $clue->media_end,
                        ]
                        : null,
                ])->all()
                : null;

            $session->questions()->create([
                'original_question_id' => $q->id,
                'order' => $order,
                'type' => $q->type,
                'prompt' => $q->prompt,
                'time_limit' => max(5, (int) $effectiveTime),
                'clues_mode' => $q->clues_mode,
                'auto_eval_enabled' => $q->auto_eval_enabled,
                'accepted_answers' => $q->accepted_answers,
                'answer_text' => $q->answer_text,
                'answer_image_url' => $this->mediaService->publicUrlFor('image', $q->answer_image_path, $quiz->id),
                'media_json' => $mediaJson,
                'options_json' => $optionsJson,
                'clues_json' => $cluesJson,
            ]);
        }
    }

    /**
     * @return array{player: SessionPlayer, reconnect_token: string, session: GameSession}
     */
    public function join(string $pin, string $nickname): array
    {
        $cleanNickname = trim($nickname);
        $normalized = TextNormalizer::normalize($cleanNickname);

        if ($cleanNickname === '' || $normalized === '') {
            throw ValidationException::withMessages(['nickname' => 'Introduce un apodo válido.']);
        }

        $session = GameSession::query()
            ->where('pin', $pin)
            ->where('status', '!=', GameSessionStatus::Finished->value)
            ->first();

        if (! $session) {
            throw ValidationException::withMessages(['pin' => 'No existe ninguna sala activa con ese PIN.']);
        }

        if ($session->phase !== GamePhase::Lobby->value || $session->status !== GameSessionStatus::Lobby->value) {
            throw ValidationException::withMessages(['pin' => 'La partida ya ha comenzado y no admite nuevos jugadores.']);
        }

        $maxPlayers = $this->settings->getInt('max_players_per_session', 50);
        $token = bin2hex(random_bytes(32));

        $player = DB::transaction(function () use ($session, $cleanNickname, $normalized, $maxPlayers, $token): SessionPlayer {
            /** @var GameSession $locked */
            $locked = GameSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->phase !== GamePhase::Lobby->value) {
                throw ValidationException::withMessages(['pin' => 'La partida ya ha comenzado.']);
            }

            $activeCount = $locked->players()->where('is_banned', false)->count();
            if ($activeCount >= $maxPlayers) {
                throw ValidationException::withMessages(['pin' => "La sala está llena (máximo {$maxPlayers} jugadores)."]);
            }

            $exists = $locked->players()->where('nickname_normalized', $normalized)->exists();
            if ($exists) {
                throw ValidationException::withMessages(['nickname' => 'Ese apodo ya está en uso en esta sala. Elige otro.']);
            }

            $player = $locked->players()->create([
                'nickname' => $cleanNickname,
                'nickname_normalized' => $normalized,
                'reconnect_token_hash' => hash('sha256', $token),
                'score' => 0,
                'current_streak' => 0,
                'is_banned' => false,
                'last_seen_at' => now(),
            ]);

            // Only live_version increments (players in lobby don't need to re-fetch)
            $locked->increment('live_version');

            return $player;
        });

        $freshSession = $session->fresh(['questions', 'players']);
        $this->realtime->driver()->publish($freshSession, phaseChanged: false);

        return [
            'player' => $player,
            'reconnect_token' => $token,
            'session' => $freshSession,
        ];
    }

    public function resolvePlayerByToken(GameSession $session, ?string $token): ?SessionPlayer
    {
        if (blank($token)) {
            return null;
        }

        return SessionPlayer::query()
            ->where('game_session_id', $session->id)
            ->where('reconnect_token_hash', hash('sha256', $token))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function submitAnswer(GameSession $session, SessionPlayer $player, array $payload): array
    {
        if ($player->is_banned) {
            abort(403, 'Has sido expulsado de esta sala.');
        }

        if (! in_array($session->phase, [GamePhase::QuestionActive->value, GamePhase::ClueActive->value], true)) {
            abort(409, 'La pregunta no acepta respuestas en este momento.');
        }

        $question = $session->currentQuestion();
        if (! $question || ! $session->phase_started_at || ! $session->phase_duration_ms) {
            abort(409, 'No hay ninguna pregunta activa.');
        }

        $graceMs = $this->settings->getInt('grace_margin_ms', (int) config('cdquiz.grace_margin_ms', 500));
        $rawElapsedMs = (int) $session->phase_started_at->diffInMilliseconds(now(), false);

        if ($rawElapsedMs > ($session->phase_duration_ms + $graceMs)) {
            $this->stateMachine->closeExpiredPhaseIfNeeded($session);
            abort(409, 'El tiempo para responder ha finalizado.');
        }

        $elapsedMs = max(0, $rawElapsedMs - $graceMs);

        $existing = PlayerAnswer::query()
            ->where('session_player_id', $player->id)
            ->where('session_question_id', $question->id)
            ->first();

        $canOverwrite = $question->type === QuestionType::Clues->value
            && $question->clues_mode === CluesMode::Editable->value;

        if ($existing && ! $canOverwrite) {
            abort(409, 'Ya has enviado tu respuesta para esta pregunta.');
        }

        $maxAnswerLen = $this->settings->getInt('max_answer_length', 150);

        DB::transaction(function () use ($session, $player, $question, $payload, $elapsedMs, $maxAnswerLen): void {
            $attributes = [
                'game_session_id' => $session->id,
                'elapsed_ms' => $elapsedMs,
                'clue_index_at_submit' => $question->type === QuestionType::Clues->value ? $session->current_clue_index : null,
            ];

            if ($question->type === QuestionType::Choice->value) {
                $selected = collect($payload['selected_option_ids'] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $validOptionIds = collect($question->options_json ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();
                if ($selected === [] || array_diff($selected, $validOptionIds) !== []) {
                    throw ValidationException::withMessages(['selected_option_ids' => 'Selección de opciones no válida.']);
                }

                $attributes['selected_option_ids'] = $selected;
                $attributes['text_answer'] = null;
                $attributes['normalized_text'] = null;
            } else {
                $text = trim((string) ($payload['text_answer'] ?? ''));
                if ($text === '' || mb_strlen($text) > $maxAnswerLen) {
                    throw ValidationException::withMessages(['text_answer' => "La respuesta debe tener entre 1 y {$maxAnswerLen} caracteres."]);
                }

                $attributes['selected_option_ids'] = null;
                $attributes['text_answer'] = $text;
                $attributes['normalized_text'] = TextNormalizer::normalize($text);

                // Pre-auto-evaluation in live Modo 1 or text
                if ($question->auto_eval_enabled && TextNormalizer::matchesAccepted($text, $question->accepted_answers)) {
                    $attributes['is_correct'] = true;
                    $attributes['evaluated_by'] = 'auto';
                } else {
                    $attributes['is_correct'] = null;
                    $attributes['evaluated_by'] = null;
                }
            }

            PlayerAnswer::query()->updateOrCreate(
                [
                    'session_player_id' => $player->id,
                    'session_question_id' => $question->id,
                ],
                $attributes,
            );

            $player->forceFill(['last_seen_at' => now()])->save();

            // Increment live_version ONLY (avoids invalidating other players' polling cache)
            GameSession::query()->whereKey($session->id)->increment('live_version');
        });

        $freshSession = $session->fresh(['questions', 'players']);
        $this->realtime->driver()->publish($freshSession, phaseChanged: false);

        // Auto-close when ALL active players have answered (choice, text, or clues Modo 1 locked)
        $shouldAutoClose = $question->type !== QuestionType::Clues->value
            || $question->clues_mode === CluesMode::Locked->value;

        if ($shouldAutoClose) {
            $activePlayersCount = $freshSession->players->where('is_banned', false)->count();
            $answeredCount = PlayerAnswer::query()
                ->where('session_question_id', $question->id)
                ->whereIn('session_player_id', $freshSession->players->where('is_banned', false)->pluck('id'))
                ->count();

            if ($activePlayersCount > 0 && $answeredCount >= $activePlayersCount) {
                $freshSession = $this->stateMachine->transition($freshSession, 'close_question', $freshSession->phase_version);
            }
        }

        $playerBase = $this->realtime->driver()->getSnapshot($freshSession->pin, 'player')
            ?? $this->snapshotBuilder->buildAll($freshSession)['player_base'];

        return $this->snapshotBuilder->attachPlayerPersonalBlock($playerBase, $freshSession, $player->fresh());
    }

    /**
     * @param  array<int, int>  $answerIds
     */
    public function evaluateAnswers(GameSession $session, array $answerIds, bool $isCorrect): GameSession
    {
        DB::transaction(function () use ($session, $answerIds, $isCorrect): void {
            PlayerAnswer::query()
                ->where('game_session_id', $session->id)
                ->whereIn('id', $answerIds)
                ->update([
                    'is_correct' => $isCorrect,
                    'evaluated_by' => 'host',
                ]);

            GameSession::query()->whereKey($session->id)->increment('live_version');
        });

        $fresh = $session->fresh(['questions', 'players']);
        $this->realtime->driver()->publish($fresh, phaseChanged: false);

        return $fresh;
    }

    public function banPlayer(GameSession $session, SessionPlayer $player): GameSession
    {
        if ($player->game_session_id !== $session->id) {
            abort(404);
        }

        DB::transaction(function () use ($session, $player): void {
            $player->forceFill([
                'is_banned' => true,
            ])->save();

            // Increment both phase_version and live_version so banned player sees kick immediately
            GameSession::query()->whereKey($session->id)->update([
                'phase_version' => DB::raw('phase_version + 1'),
                'live_version' => DB::raw('live_version + 1'),
            ]);
        });

        $fresh = $session->fresh(['questions', 'players']);
        $this->realtime->driver()->publish($fresh, phaseChanged: true);

        return $fresh;
    }

    private function generateUniquePin(): string
    {
        for ($i = 0; $i < 30; $i++) {
            $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $exists = GameSession::query()
                ->where('pin', $pin)
                ->where('status', '!=', GameSessionStatus::Finished->value)
                ->exists();

            if (! $exists) {
                return $pin;
            }
        }

        throw new \RuntimeException('No se pudo generar un PIN único de 6 dígitos.');
    }
}

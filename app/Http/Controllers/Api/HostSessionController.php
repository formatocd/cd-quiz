<?php

namespace App\Http\Controllers\Api;

use App\Domain\GameSession\Enums\GameSessionStatus;
use App\Domain\GameSession\Enums\ScreenMode;
use App\Domain\GameSession\Services\GameSessionService;
use App\Domain\GameSession\Services\GameStateMachine;
use App\Domain\Realtime\RealtimeManager;
use App\Http\Controllers\Controller;
use App\Models\GameSession;
use App\Models\Quiz;
use App\Models\SessionPlayer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class HostSessionController extends Controller
{
    public function __construct(
        private readonly GameSessionService $sessionService,
        private readonly GameStateMachine $stateMachine,
        private readonly RealtimeManager $realtime,
        private readonly \App\Domain\GameSession\Services\SnapshotBuilder $snapshotBuilder,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'quiz_id' => ['required', 'integer', 'exists:quizzes,id'],
            'screen_mode' => ['required', 'string', Rule::in(array_column(ScreenMode::cases(), 'value'))],
            'offline_mode' => ['boolean'],
            'question_count' => ['nullable', 'integer', 'min:1'],
            'randomize_questions' => ['boolean'],
        ]);

        $quiz = Quiz::query()->findOrFail($validated['quiz_id']);
        Gate::authorize('host', $quiz);

        $created = $this->sessionService->createSession(
            $request->user(),
            $quiz,
            ScreenMode::from($validated['screen_mode']),
            (bool) ($validated['offline_mode'] ?? false),
            isset($validated['question_count']) ? (int) $validated['question_count'] : null,
            array_key_exists('randomize_questions', $validated) ? (bool) $validated['randomize_questions'] : (bool) $quiz->randomize_questions,
        );

        $session = $created['session'];

        return response()->json([
            'pin' => $session->pin,
            'screen_mode' => $session->screen_mode,
            'stage_token' => $created['stage_token'],
            'host_url' => $session->screen_mode === ScreenMode::Single->value
                ? "/host/{$session->pin}/single"
                : "/host/{$session->pin}",
            'stage_url' => "/stage/{$session->pin}?stage_token={$created['stage_token']}",
        ], 201);
    }

    public function transition(Request $request, string $pin): JsonResponse
    {
        $session = $this->findHostSession($request, $pin);

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['start', 'activate_question', 'next_clue', 'close_question', 'confirm_evaluation', 'show_leaderboard', 'next_question', 'show_podium', 'restart_to_lobby', 'finish'])],
            'expected_phase_version' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($validated['action'] === 'restart_to_lobby') {
            $nextSession = $this->sessionService->restartToLobby($session);
            $role = $nextSession->screen_mode === ScreenMode::Single->value ? 'single' : 'host';

            return response()->json($this->realtime->driver()->getSnapshot($nextSession->pin, $role));
        }

        $updated = $this->stateMachine->transition(
            $session,
            $validated['action'],
            $validated['expected_phase_version'] ?? null,
        );

        $role = $updated->screen_mode === ScreenMode::Single->value ? 'single' : 'host';
        $snapshot = $this->realtime->driver()->getSnapshot($updated->pin, $role)
            ?? $this->snapshotBuilder->buildAll($updated)[$role];

        return response()->json($snapshot);
    }

    public function renamePlayer(Request $request, string $pin, SessionPlayer $player): JsonResponse
    {
        $session = $this->findHostSession($request, $pin);

        $validated = $request->validate([
            'nickname' => ['required', 'string', 'min:1', 'max:60'],
        ]);

        $this->sessionService->renamePlayer($session, $player, $validated['nickname'], byHost: true);
        $role = $session->screen_mode === ScreenMode::Single->value ? 'single' : 'host';

        return response()->json($this->realtime->driver()->getSnapshot($session->pin, $role));
    }

    public function evaluate(Request $request, string $pin): JsonResponse
    {
        $session = $this->findHostSession($request, $pin);

        $validated = $request->validate([
            'answer_ids' => ['required', 'array', 'min:1'],
            'answer_ids.*' => ['required', 'integer'],
            'is_correct' => ['required', 'boolean'],
        ]);

        $updated = $this->sessionService->evaluateAnswers($session, $validated['answer_ids'], (bool) $validated['is_correct']);
        $role = $updated->screen_mode === ScreenMode::Single->value ? 'single' : 'host';

        return response()->json($this->realtime->driver()->getSnapshot($updated->pin, $role));
    }

    public function ban(Request $request, string $pin, SessionPlayer $player): JsonResponse
    {
        $session = $this->findHostSession($request, $pin);
        $updated = $this->sessionService->banPlayer($session, $player);
        $role = $updated->screen_mode === ScreenMode::Single->value ? 'single' : 'host';

        return response()->json($this->realtime->driver()->getSnapshot($updated->pin, $role));
    }

    private function findHostSession(Request $request, string $pin): GameSession
    {
        $session = GameSession::query()
            ->where('pin', $pin)
            ->where('status', '!=', GameSessionStatus::Finished->value)
            ->orderByDesc('id')
            ->firstOrFail();

        if ($session->host_user_id !== $request->user()->id) {
            abort(403, 'Solo el Host propietario de la sesión puede ejecutar esta acción.');
        }

        return $session;
    }
}

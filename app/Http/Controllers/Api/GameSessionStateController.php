<?php

namespace App\Http\Controllers\Api;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Domain\GameSession\Enums\GamePhase;
use App\Domain\GameSession\Enums\GameSessionStatus;
use App\Domain\GameSession\Services\GameSessionService;
use App\Domain\GameSession\Services\GameStateMachine;
use App\Domain\GameSession\Services\SnapshotBuilder;
use App\Domain\Realtime\RealtimeManager;
use App\Http\Controllers\Controller;
use App\Models\GameSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class GameSessionStateController extends Controller
{
    public function __construct(
        private readonly RealtimeManager $realtime,
        private readonly GameSessionService $sessionService,
        private readonly GameStateMachine $stateMachine,
        private readonly SnapshotBuilder $snapshotBuilder,
        private readonly SystemSettingsService $settings,
    ) {}

    public function show(Request $request, string $pin): JsonResponse|Response
    {
        $role = (string) $request->query('role', 'player');
        if (! in_array($role, ['player', 'stage', 'host', 'single'], true)) {
            abort(400, 'Rol inválido.');
        }

        $lastVersion = $request->query('v') !== null ? (int) $request->query('v') : null;
        $driver = $this->realtime->driver();
        $meta = $driver->getMeta($pin);

        // Fast-path check for lazy timer expiration before returning 204
        $needsLazyExpire = false;
        if ($meta && in_array($meta['phase'] ?? null, [GamePhase::QuestionIntro->value, GamePhase::QuestionActive->value, GamePhase::ClueActive->value], true)) {
            if (! empty($meta['phase_started_at']) && ! empty($meta['duration_ms'])) {
                $graceMs = ($meta['phase'] ?? null) === GamePhase::QuestionIntro->value
                    ? 0
                    : $this->settings->getInt('grace_margin_ms', (int) config('cdquiz.grace_margin_ms', 500));
                $deadline = Carbon::parse($meta['phase_started_at'])->addMilliseconds((int) $meta['duration_ms'] + $graceMs);
                if (now()->greaterThan($deadline)) {
                    $needsLazyExpire = true;
                }
            }
        }

        if ($needsLazyExpire) {
            $session = $this->findActiveSession($pin);
            if ($session) {
                $session = $this->stateMachine->closeExpiredPhaseIfNeeded($session);
                $meta = $driver->getMeta($pin);
            }
        }

        // Fast-path 204 No Content without DB hit when version matches
        if ($meta !== null && $lastVersion !== null) {
            $currentVersion = $role === 'player'
                ? (int) ($meta['phase_version'] ?? 0)
                : (int) ($meta['live_version'] ?? 0);

            if ($currentVersion === $lastVersion && $role === 'player') {
                // Still require token presence on player role
                if (blank($request->header('X-Player-Token'))) {
                    abort(401, 'Token de jugador requerido.');
                }

                return response()->noContent();
            }

            if ($currentVersion === $lastVersion && in_array($role, ['host', 'single'], true)) {
                if (! $request->user()) {
                    abort(401);
                }

                return response()->noContent();
            }

            if ($currentVersion === $lastVersion && $role === 'stage') {
                return response()->noContent();
            }
        }

        $session = $this->findActiveSession($pin);
        if (! $session) {
            // Check if recently finished — return full safe snapshot for the role so UI never crashes
            $finished = GameSession::query()->where('pin', $pin)->orderByDesc('id')->first();
            if ($finished && $finished->phase === GamePhase::Finished->value) {
                $built = $this->snapshotBuilder->buildAll($finished);

                if ($role === 'player') {
                    $player = $this->sessionService->resolvePlayerByToken($finished, $request->header('X-Player-Token'));
                    if ($player) {
                        return response()->json(
                            $this->snapshotBuilder->attachPlayerPersonalBlock($built['player_base'], $finished, $player),
                        );
                    }
                }

                return response()->json($built[$role] ?? $built['stage']);
            }

            abort(404, 'Sala no encontrada.');
        }

        $session = $this->stateMachine->closeExpiredPhaseIfNeeded($session);

        // Role authorization
        if (in_array($role, ['host', 'single'], true)) {
            $user = $request->user();
            if (! $user || $user->id !== $session->host_user_id) {
                abort(403, 'Solo el Host puede acceder a este panel.');
            }
        } elseif ($role === 'stage') {
            $user = $request->user();
            $stageToken = (string) ($request->header('X-Stage-Token') ?: $request->query('stage_token', ''));
            $validHost = $user && $user->id === $session->host_user_id;
            $validToken = $stageToken !== '' && hash_equals((string) $session->stage_token_hash, hash('sha256', $stageToken));

            if (! $validHost && ! $validToken) {
                abort(403, 'Acceso no autorizado a la pantalla de proyección.');
            }
        }

        $snapshot = $driver->getSnapshot($pin, $role);
        if ($snapshot === null) {
            $driver->publish($session, phaseChanged: true);
            $snapshot = $driver->getSnapshot($pin, $role);
        }

        if ($role === 'player') {
            $player = $this->sessionService->resolvePlayerByToken($session, $request->header('X-Player-Token'));
            if (! $player) {
                abort(401, 'Sesión de jugador no válida.');
            }

            $player->forceFill(['last_seen_at' => now()])->save();

            return response()->json(
                $this->snapshotBuilder->attachPlayerPersonalBlock($snapshot ?? [], $session, $player),
            );
        }

        if (is_array($snapshot)) {
            $snapshot['server_now'] = now()->toIso8601String();
        }

        return response()->json($snapshot);
    }

    private function findActiveSession(string $pin): ?GameSession
    {
        return GameSession::query()
            ->where('pin', $pin)
            ->where('status', '!=', GameSessionStatus::Finished->value)
            ->orderByDesc('id')
            ->first();
    }
}

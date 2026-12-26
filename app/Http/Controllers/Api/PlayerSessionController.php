<?php

namespace App\Http\Controllers\Api;

use App\Domain\GameSession\Enums\GameSessionStatus;
use App\Domain\GameSession\Services\GameSessionService;
use App\Domain\GameSession\Services\SnapshotBuilder;
use App\Domain\Realtime\RealtimeManager;
use App\Http\Controllers\Controller;
use App\Models\GameSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlayerSessionController extends Controller
{
    public function __construct(
        private readonly GameSessionService $sessionService,
        private readonly SnapshotBuilder $snapshotBuilder,
        private readonly RealtimeManager $realtime,
    ) {}

    public function join(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{6}$/'],
            'nickname' => ['required', 'string', 'min:1', 'max:60'],
        ]);

        $joined = $this->sessionService->join($validated['pin'], $validated['nickname']);
        $session = $joined['session'];
        $player = $joined['player'];

        $playerBase = $this->realtime->driver()->getSnapshot($session->pin, 'player')
            ?? $this->snapshotBuilder->buildAll($session)['player_base'];

        return response()->json([
            'reconnect_token' => $joined['reconnect_token'],
            'pin' => $session->pin,
            'state' => $this->snapshotBuilder->attachPlayerPersonalBlock($playerBase, $session, $player),
        ], 201);
    }

    public function reconnect(Request $request, string $pin): JsonResponse
    {
        $session = GameSession::query()
            ->where('pin', $pin)
            ->where('status', '!=', GameSessionStatus::Finished->value)
            ->orderByDesc('id')
            ->first();

        if (! $session) {
            return response()->json(['message' => 'La partida ha finalizado o no existe.'], 404);
        }

        $player = $this->sessionService->resolvePlayerByToken($session, $request->header('X-Player-Token'));
        if (! $player) {
            return response()->json(['message' => 'Token de reconexión inválido.'], 401);
        }

        if ($player->is_banned) {
            return response()->json(['message' => 'Has sido expulsado de esta partida.', 'is_banned' => true], 403);
        }

        $player->forceFill(['last_seen_at' => now()])->save();

        $playerBase = $this->realtime->driver()->getSnapshot($session->pin, 'player')
            ?? $this->snapshotBuilder->buildAll($session)['player_base'];

        return response()->json([
            'pin' => $session->pin,
            'state' => $this->snapshotBuilder->attachPlayerPersonalBlock($playerBase, $session, $player),
        ]);
    }

    public function answer(Request $request, string $pin): JsonResponse
    {
        $session = GameSession::query()
            ->where('pin', $pin)
            ->where('status', '!=', GameSessionStatus::Finished->value)
            ->orderByDesc('id')
            ->firstOrFail();

        $player = $this->sessionService->resolvePlayerByToken($session, $request->header('X-Player-Token'));
        if (! $player) {
            abort(401, 'Token de jugador inválido.');
        }

        $state = $this->sessionService->submitAnswer($session, $player, $request->only(['selected_option_ids', 'text_answer']));

        return response()->json($state);
    }

    public function updateNickname(Request $request, string $pin): JsonResponse
    {
        $session = GameSession::query()
            ->where('pin', $pin)
            ->where('status', '!=', GameSessionStatus::Finished->value)
            ->orderByDesc('id')
            ->firstOrFail();

        $player = $this->sessionService->resolvePlayerByToken($session, $request->header('X-Player-Token'));
        if (! $player) {
            abort(401, 'Token de jugador inválido.');
        }

        $validated = $request->validate([
            'nickname' => ['required', 'string', 'min:1', 'max:60'],
        ]);

        $updatedPlayer = $this->sessionService->renamePlayer($session, $player, $validated['nickname'], byHost: false);
        $freshSession = $session->fresh(['questions', 'players']);
        $playerBase = $this->realtime->driver()->getSnapshot($freshSession->pin, 'player')
            ?? $this->snapshotBuilder->buildAll($freshSession)['player_base'];

        return response()->json(
            $this->snapshotBuilder->attachPlayerPersonalBlock($playerBase, $freshSession, $updatedPlayer),
        );
    }
}

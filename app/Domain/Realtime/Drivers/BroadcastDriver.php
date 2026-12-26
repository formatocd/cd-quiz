<?php

namespace App\Domain\Realtime\Drivers;

use App\Domain\Realtime\Contracts\RealtimeDriver;
use App\Models\GameSession;
use Illuminate\Support\Facades\Broadcast;

/**
 * Supports Laravel Reverb and Pusher/Ably by keeping cache snapshots warm
 * for reconnects while emitting role-scoped broadcast events.
 */
class BroadcastDriver implements RealtimeDriver
{
    public function __construct(
        private readonly PollingDriver $pollingDriver,
    ) {}

    public function publish(GameSession $session, bool $phaseChanged): void
    {
        $this->pollingDriver->publish($session, $phaseChanged);

        // Emit role-scoped events only when a real broadcast connection is configured
        $connection = config('broadcasting.default');
        if (! in_array($connection, ['reverb', 'pusher', 'ably'], true)) {
            return;
        }

        $pin = $session->pin;
        foreach (['stage', 'host', 'single'] as $role) {
            $payload = $this->pollingDriver->getSnapshot($pin, $role);
            if ($payload !== null) {
                Broadcast::connection($connection)->broadcast(
                    ["session.{$pin}.{$role}"],
                    'game.state.updated',
                    $payload,
                );
            }
        }

        if ($phaseChanged) {
            $playerPayload = $this->pollingDriver->getSnapshot($pin, 'player');
            if ($playerPayload !== null) {
                Broadcast::connection($connection)->broadcast(
                    ["session.{$pin}.player"],
                    'game.state.updated',
                    $playerPayload,
                );
            }
        }
    }

    public function getMeta(string $pin): ?array
    {
        return $this->pollingDriver->getMeta($pin);
    }

    public function getSnapshot(string $pin, string $role): ?array
    {
        return $this->pollingDriver->getSnapshot($pin, $role);
    }

    public function purge(string $pin): void
    {
        $this->pollingDriver->purge($pin);
    }
}

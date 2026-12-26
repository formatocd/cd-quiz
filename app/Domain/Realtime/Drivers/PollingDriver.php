<?php

namespace App\Domain\Realtime\Drivers;

use App\Domain\GameSession\Services\SnapshotBuilder;
use App\Domain\Realtime\Contracts\RealtimeDriver;
use App\Models\GameSession;
use Illuminate\Support\Facades\Cache;

class PollingDriver implements RealtimeDriver
{
    private const TTL_SECONDS = 14400; // 4 hours

    public function __construct(
        private readonly SnapshotBuilder $snapshotBuilder,
    ) {}

    public function publish(GameSession $session, bool $phaseChanged): void
    {
        $snapshots = $this->snapshotBuilder->buildAll($session);
        $pin = $session->pin;

        Cache::put($this->key($pin, 'meta'), $snapshots['meta'], self::TTL_SECONDS);
        Cache::put($this->key($pin, 'stage'), $snapshots['stage'], self::TTL_SECONDS);
        Cache::put($this->key($pin, 'host'), $snapshots['host'], self::TTL_SECONDS);
        Cache::put($this->key($pin, 'single'), $snapshots['single'], self::TTL_SECONDS);

        if ($phaseChanged || ! Cache::has($this->key($pin, 'player_base'))) {
            Cache::put($this->key($pin, 'player_base'), $snapshots['player_base'], self::TTL_SECONDS);
        }
    }

    public function getMeta(string $pin): ?array
    {
        $meta = Cache::get($this->key($pin, 'meta'));

        return is_array($meta) ? $meta : null;
    }

    public function getSnapshot(string $pin, string $role): ?array
    {
        $key = $role === 'player' ? 'player_base' : $role;
        $data = Cache::get($this->key($pin, $key));

        return is_array($data) ? $data : null;
    }

    public function purge(string $pin): void
    {
        foreach (['meta', 'stage', 'host', 'single', 'player_base'] as $suffix) {
            Cache::forget($this->key($pin, $suffix));
        }
    }

    private function key(string $pin, string $suffix): string
    {
        return "cdquiz:session:{$pin}:{$suffix}";
    }
}

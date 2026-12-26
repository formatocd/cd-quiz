<?php

namespace App\Domain\Realtime\Contracts;

use App\Models\GameSession;

interface RealtimeDriver
{
    public function publish(GameSession $session, bool $phaseChanged): void;

    /**
     * @return array<string, mixed>|null
     */
    public function getMeta(string $pin): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function getSnapshot(string $pin, string $role): ?array;

    public function purge(string $pin): void;
}

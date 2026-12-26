<?php

namespace App\Domain\Realtime;

use App\Domain\Realtime\Contracts\RealtimeDriver;
use App\Domain\Realtime\Drivers\BroadcastDriver;
use App\Domain\Realtime\Drivers\PollingDriver;

class RealtimeManager
{
    public function __construct(
        private readonly PollingDriver $pollingDriver,
        private readonly BroadcastDriver $broadcastDriver,
    ) {}

    public function driver(): RealtimeDriver
    {
        $configured = config('cdquiz.realtime_driver', 'polling');

        return match ($configured) {
            'reverb', 'pusher', 'ably' => $this->broadcastDriver,
            default => $this->pollingDriver,
        };
    }
}

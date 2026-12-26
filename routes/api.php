<?php

use App\Http\Controllers\Api\PlayerSessionController;
use Illuminate\Support\Facades\Route;

// Stateless player endpoints (rate-limited join + X-Player-Token auth)
Route::post('/sessions/join', [PlayerSessionController::class, 'join'])
    ->middleware('throttle:15,1')
    ->name('api.sessions.join');

Route::post('/sessions/{pin}/reconnect', [PlayerSessionController::class, 'reconnect'])
    ->middleware('throttle:30,1')
    ->name('api.sessions.reconnect');

Route::post('/sessions/{pin}/answer', [PlayerSessionController::class, 'answer'])
    ->name('api.sessions.answer');

Route::patch('/sessions/{pin}/nickname', [PlayerSessionController::class, 'updateNickname'])
    ->name('api.sessions.nickname');

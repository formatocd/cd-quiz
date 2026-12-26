<?php

use App\Http\Controllers\Api\GameSessionStateController;
use App\Http\Controllers\Api\HostSessionController;
use App\Http\Controllers\Game\GamePageController;
use App\Http\Controllers\Reports\HistoryController;
use Illuminate\Support\Facades\Route;

// Public Player & Stage views
Route::get('/join', [GamePageController::class, 'join'])->name('player.join');
Route::get('/play/{pin}', [GamePageController::class, 'play'])->name('player.play');
Route::get('/stage/{pin}', [GamePageController::class, 'stage'])->name('stage.view');

// Authenticated Host & History views
Route::middleware('auth')->group(function () {
    Route::get('/host/launch/{quiz}', [GamePageController::class, 'launch'])->name('host.launch');
    Route::get('/host/{pin}', [GamePageController::class, 'hostControl'])->name('host.control');
    Route::get('/host/{pin}/single', [GamePageController::class, 'hostSingle'])->name('host.single');

    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
    Route::get('/history/{session}', [HistoryController::class, 'show'])->name('history.show');
    Route::get('/history/{session}/export', [HistoryController::class, 'export'])->name('history.export');
});

// Shared state polling endpoint (reads host session cookie OR X-Stage-Token OR X-Player-Token)
Route::get('/api/sessions/{pin}/state', [GameSessionStateController::class, 'show'])
    ->name('api.sessions.state');

// Host control endpoints (authenticated via Laravel session cookie + CSRF)
Route::middleware('auth')->prefix('api/host')->name('api.host.')->group(function () {
    Route::post('/sessions', [HostSessionController::class, 'store'])->name('sessions.store');
    Route::post('/sessions/{pin}/transition', [HostSessionController::class, 'transition'])->name('sessions.transition');
    Route::patch('/sessions/{pin}/evaluate', [HostSessionController::class, 'evaluate'])->name('sessions.evaluate');
    Route::patch('/sessions/{pin}/players/{player}/nickname', [HostSessionController::class, 'renamePlayer'])->name('sessions.players.rename');
    Route::post('/sessions/{pin}/players/{player}/ban', [HostSessionController::class, 'ban'])->name('sessions.players.ban');
});

<?php

use App\Http\Controllers\Admin\QuizModerationController;
use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\Admin\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'superadmin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
    Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
    Route::patch('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('users.reset-password');
    Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');

    Route::get('/settings', [SystemSettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SystemSettingsController::class, 'update'])->name('settings.update');

    Route::get('/moderation', [QuizModerationController::class, 'index'])->name('moderation.index');
    Route::post('/moderation/{quiz}/unpublish', [QuizModerationController::class, 'unpublish'])->name('moderation.unpublish');
    Route::delete('/moderation/{quiz}', [QuizModerationController::class, 'destroy'])->name('moderation.destroy');
});

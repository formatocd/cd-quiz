<?php

use App\Http\Controllers\Media\QuizMediaController;
use App\Http\Controllers\Quiz\PublicQuizController;
use App\Http\Controllers\Quiz\QuizController;
use App\Http\Controllers\Quiz\QuizTransferController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/quizzes', [QuizController::class, 'index'])->name('quizzes.index');
    Route::get('/quizzes/create', [QuizController::class, 'create'])->name('quizzes.create');
    Route::post('/quizzes', [QuizController::class, 'store'])->name('quizzes.store');
    Route::post('/quizzes/import', [QuizTransferController::class, 'import'])->name('quizzes.import');
    Route::post('/quizzes/media/upload', [QuizController::class, 'uploadTempMedia'])->name('quizzes.media.upload-temp');
    Route::get('/quizzes/{quiz}/edit', [QuizController::class, 'edit'])->name('quizzes.edit');
    Route::put('/quizzes/{quiz}', [QuizController::class, 'update'])->name('quizzes.update');
    Route::delete('/quizzes/{quiz}', [QuizController::class, 'destroy'])->name('quizzes.destroy');
    Route::post('/quizzes/{quiz}/duplicate', [QuizController::class, 'duplicate'])->name('quizzes.duplicate');
    Route::get('/quizzes/{quiz}/export', [QuizTransferController::class, 'export'])->name('quizzes.export');
    Route::post('/quizzes/{quiz}/media', [QuizController::class, 'uploadMedia'])->name('quizzes.media.upload');

    Route::get('/explore', [PublicQuizController::class, 'index'])->name('quizzes.explore');
    Route::get('/media/upload/{filename}', [QuizMediaController::class, 'showTempUpload'])->name('media.upload');
    Route::get('/media/quiz/{quiz}/{filename}', [QuizMediaController::class, 'show'])->name('media.quiz');
});

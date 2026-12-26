<?php

namespace App\Http\Controllers\Media;

use App\Domain\Quiz\Services\QuizMediaService;
use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class QuizMediaController extends Controller
{
    public function __construct(
        private readonly QuizMediaService $mediaService,
    ) {}

    public function show(Quiz $quiz, string $filename): BinaryFileResponse
    {
        Gate::authorize('view', $quiz);

        if (basename($filename) !== $filename || preg_match('/^[A-Za-z0-9._-]+$/', $filename) !== 1) {
            abort(404);
        }

        $relativePath = "quiz-media/{$quiz->id}/{$filename}";

        if (! $this->mediaService->exists($relativePath)) {
            abort(404);
        }

        return response()->file($this->mediaService->absolutePath($relativePath));
    }

    public function showTempUpload(Request $request, string $filename): BinaryFileResponse
    {
        if (basename($filename) !== $filename || preg_match('/^[A-Za-z0-9._-]+$/', $filename) !== 1) {
            abort(404);
        }

        $relativePath = "quiz-media/uploads/{$request->user()->id}/{$filename}";

        if (! $this->mediaService->exists($relativePath)) {
            abort(404);
        }

        return response()->file($this->mediaService->absolutePath($relativePath));
    }
}

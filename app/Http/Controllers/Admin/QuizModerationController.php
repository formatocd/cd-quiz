<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Quiz\Enums\QuizStatus;
use App\Domain\Quiz\Enums\QuizVisibility;
use App\Domain\Quiz\Services\QuizMediaService;
use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QuizModerationController extends Controller
{
    public function __construct(
        private readonly QuizMediaService $mediaService,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $quizzes = Quiz::query()
            ->where('visibility', QuizVisibility::Public->value)
            ->with(['user:id,name,email'])
            ->withCount('questions')
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Quiz $quiz) => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'status' => $quiz->status,
                'visibility' => $quiz->visibility,
                'questions_count' => $quiz->questions_count,
                'author_name' => $quiz->user?->name ?? 'Desconocido',
                'author_email' => $quiz->user?->email ?? '',
                'updated_at' => $quiz->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/moderation', [
            'quizzes' => $quizzes,
            'filters' => ['search' => $search],
        ]);
    }

    public function unpublish(Quiz $quiz): RedirectResponse
    {
        $quiz->update([
            'status' => QuizStatus::Draft->value,
            'visibility' => QuizVisibility::Private->value,
        ]);

        return back()->with('success', "Quiz '{$quiz->title}' despublicado y marcado como privado.");
    }

    public function destroy(Quiz $quiz): RedirectResponse
    {
        $title = $quiz->title;
        $this->mediaService->deleteQuizMediaDirectory($quiz);
        $quiz->delete();

        return back()->with('success', "Quiz '{$title}' eliminado por moderación.");
    }
}

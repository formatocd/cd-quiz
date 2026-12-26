<?php

namespace App\Http\Controllers\Quiz;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Domain\Quiz\Services\QuizDuplicator;
use App\Domain\Quiz\Services\QuizMediaService;
use App\Domain\Quiz\Services\QuizSyncService;
use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QuizController extends Controller
{
    public function __construct(
        private readonly QuizSyncService $syncService,
        private readonly QuizDuplicator $duplicator,
        private readonly QuizMediaService $mediaService,
        private readonly SystemSettingsService $settings,
    ) {}

    public function index(Request $request): Response
    {
        $quizzes = $request->user()
            ->quizzes()
            ->with(['tags'])
            ->withCount('questions')
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->through(fn (Quiz $quiz) => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'cover_image_url' => $this->mediaService->publicUrlFor('image', $quiz->cover_image_path, $quiz->id),
                'status' => $quiz->status,
                'visibility' => $quiz->visibility,
                'questions_count' => $quiz->questions_count,
                'tags' => $quiz->tags->pluck('name')->values()->all(),
                'updated_at' => $quiz->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('quizzes/index', [
            'quizzes' => $quizzes,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('quizzes/editor', [
            'quiz' => null,
            'limits' => $this->editorLimits(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $quiz = $this->syncService->create($request->user(), $request->all());

        return redirect()->route('quizzes.edit', $quiz)->with('success', 'Quiz creado correctamente.');
    }

    public function edit(Quiz $quiz): Response
    {
        Gate::authorize('update', $quiz);

        $quiz->load(['tags', 'questions.options', 'questions.clues']);

        return Inertia::render('quizzes/editor', [
            'quiz' => $this->serializeQuizForEditor($quiz),
            'limits' => $this->editorLimits(),
        ]);
    }

    public function update(Request $request, Quiz $quiz): RedirectResponse
    {
        Gate::authorize('update', $quiz);

        $this->syncService->update($quiz, $request->all());

        return back()->with('success', 'Quiz guardado correctamente.');
    }

    public function destroy(Quiz $quiz): RedirectResponse
    {
        Gate::authorize('delete', $quiz);

        $this->mediaService->deleteQuizMediaDirectory($quiz);
        $quiz->delete();

        return redirect()->route('quizzes.index')->with('success', 'Quiz eliminado.');
    }

    public function duplicate(Request $request, Quiz $quiz): RedirectResponse
    {
        Gate::authorize('duplicate', $quiz);

        $copy = $this->duplicator->duplicate($quiz, $request->user());

        return redirect()->route('quizzes.edit', $copy)->with('success', 'Quiz duplicado correctamente.');
    }

    public function uploadTempMedia(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file'],
            'images_only' => ['nullable', 'boolean'],
        ]);

        $stored = $this->mediaService->storeTempUpload(
            $request->user(),
            $request->file('file'),
            $request->boolean('images_only'),
        );

        return response()->json($stored);
    }

    public function uploadMedia(Request $request, Quiz $quiz): JsonResponse
    {
        Gate::authorize('update', $quiz);

        $request->validate([
            'file' => ['required', 'file'],
            'images_only' => ['nullable', 'boolean'],
        ]);

        $stored = $this->mediaService->storeUpload($quiz, $request->file('file'), $request->boolean('images_only'));

        return response()->json($stored);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeQuizForEditor(Quiz $quiz): array
    {
        return [
            'id' => $quiz->id,
            'title' => $quiz->title,
            'description' => $quiz->description ?? '',
            'cover_image_path' => $quiz->cover_image_path,
            'cover_image_url' => $this->mediaService->publicUrlFor('image', $quiz->cover_image_path, $quiz->id),
            'status' => $quiz->status,
            'visibility' => $quiz->visibility,
            'default_time' => $quiz->default_time,
            'default_clue_time' => $quiz->default_clue_time,
            'default_question_count' => $quiz->default_question_count,
            'randomize_questions' => $quiz->randomize_questions,
            'show_question_on_mobile' => $quiz->show_question_on_mobile,
            'streak_enabled' => $quiz->streak_enabled,
            'tags' => $quiz->tags->pluck('name')->values()->all(),
            'questions' => $quiz->questions->map(fn ($q) => [
                'id' => $q->id,
                'type' => $q->type,
                'prompt' => $q->prompt,
                'time_limit' => $q->time_limit,
                'clues_mode' => $q->clues_mode ?? 'locked',
                'auto_eval_enabled' => $q->auto_eval_enabled,
                'accepted_answers' => $q->accepted_answers ?? [],
                'answer_text' => $q->answer_text ?? '',
                'answer_image_path' => $q->answer_image_path,
                'answer_image_url' => $this->mediaService->publicUrlFor('image', $q->answer_image_path, $quiz->id),
                'media_type' => $q->media_type,
                'media_path' => $q->media_path,
                'media_url' => $this->mediaService->publicUrlFor($q->media_type, $q->media_path, $quiz->id),
                'media_start' => $q->media_start,
                'media_end' => $q->media_end,
                'options' => $q->options->map(fn ($opt) => [
                    'label' => $opt->label,
                    'text' => $opt->text,
                    'is_correct' => $opt->is_correct,
                ])->values()->all(),
                'clues' => $q->clues->map(fn ($clue) => [
                    'text' => $clue->text ?? '',
                    'media_type' => $clue->media_type,
                    'media_path' => $clue->media_path,
                    'media_url' => $this->mediaService->publicUrlFor($clue->media_type, $clue->media_path, $quiz->id),
                    'media_start' => $clue->media_start,
                    'media_end' => $clue->media_end,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function editorLimits(): array
    {
        return [
            'max_questions_per_quiz' => $this->settings->getInt('max_questions_per_quiz', 50),
            'max_clues_per_question' => $this->settings->getInt('max_clues_per_question', 10),
            'max_prompt_length' => $this->settings->getInt('max_prompt_length', 500),
            'max_option_length' => $this->settings->getInt('max_option_length', 200),
            'max_answer_length' => $this->settings->getInt('max_answer_length', 150),
            'max_media_size_kb' => $this->settings->getInt('max_media_size_kb', 10240),
        ];
    }
}

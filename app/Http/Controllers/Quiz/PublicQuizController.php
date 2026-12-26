<?php

namespace App\Http\Controllers\Quiz;

use App\Domain\Quiz\Enums\QuizStatus;
use App\Domain\Quiz\Enums\QuizVisibility;
use App\Domain\Quiz\Services\QuizMediaService;
use App\Http\Controllers\Controller;
use App\Models\Quiz;
use App\Models\Tag;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicQuizController extends Controller
{
    public function __construct(
        private readonly QuizMediaService $mediaService,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $tagSlug = trim((string) $request->query('tag', ''));

        $quizzes = Quiz::query()
            ->where('status', QuizStatus::Published->value)
            ->where('visibility', QuizVisibility::Public->value)
            ->with(['user:id,name', 'tags'])
            ->withCount('questions')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($tagSlug !== '', function ($query) use ($tagSlug) {
                $query->whereHas('tags', fn ($tq) => $tq->where('slug', $tagSlug));
            })
            ->orderByDesc('updated_at')
            ->paginate(18)
            ->withQueryString()
            ->through(fn (Quiz $quiz) => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'cover_image_url' => $this->mediaService->publicUrlFor('image', $quiz->cover_image_path, $quiz->id),
                'author' => $quiz->user?->name ?? 'Anónimo',
                'questions_count' => $quiz->questions_count,
                'tags' => $quiz->tags->map(fn ($t) => ['name' => $t->name, 'slug' => $t->slug])->values()->all(),
                'updated_at' => $quiz->updated_at?->toIso8601String(),
            ]);

        $popularTags = Tag::query()
            ->whereHas('quizzes', fn ($q) => $q->where('status', QuizStatus::Published->value)->where('visibility', QuizVisibility::Public->value))
            ->orderBy('name')
            ->limit(30)
            ->get(['name', 'slug']);

        return Inertia::render('quizzes/explore', [
            'quizzes' => $quizzes,
            'tags' => $popularTags,
            'filters' => [
                'search' => $search,
                'tag' => $tagSlug,
            ],
        ]);
    }
}

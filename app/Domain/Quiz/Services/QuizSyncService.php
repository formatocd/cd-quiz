<?php

namespace App\Domain\Quiz\Services;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Domain\Quiz\Enums\CluesMode;
use App\Domain\Quiz\Enums\MediaType;
use App\Domain\Quiz\Enums\QuestionType;
use App\Domain\Quiz\Enums\QuizStatus;
use App\Domain\Quiz\Enums\QuizVisibility;
use App\Models\Quiz;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuizSyncService
{
    private const OPTION_LABELS = ['A', 'B', 'C', 'D'];

    public function __construct(
        private readonly SystemSettingsService $settings,
        private readonly QuizMediaService $mediaService,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(User $user, array $payload): Quiz
    {
        $validated = $this->validatePayload($payload);

        return DB::transaction(function () use ($user, $validated): Quiz {
            $quiz = Quiz::query()->create([
                'user_id' => $user->id,
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'cover_image_path' => null,
                'status' => $validated['status'],
                'visibility' => $validated['visibility'],
                'default_time' => $validated['default_time'],
                'default_clue_time' => $validated['default_clue_time'],
                'default_question_count' => $validated['default_question_count'] ?? null,
                'randomize_questions' => (bool) ($validated['randomize_questions'] ?? true),
                'show_question_on_mobile' => (bool) ($validated['show_question_on_mobile'] ?? false),
                'streak_enabled' => (bool) ($validated['streak_enabled'] ?? true),
            ]);

            if (filled($validated['cover_image_path'] ?? null)) {
                $quiz->forceFill([
                    'cover_image_path' => $this->mediaService->adoptIfTemp($validated['cover_image_path'], $user, $quiz),
                ])->save();
            }

            $this->syncTags($quiz, $validated['tags'] ?? []);
            $this->syncQuestions($quiz, $user, $validated['questions'] ?? []);

            return $quiz->load(['tags', 'questions.options', 'questions.clues']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(Quiz $quiz, array $payload): Quiz
    {
        $validated = $this->validatePayload($payload);
        $owner = $quiz->user;

        return DB::transaction(function () use ($quiz, $owner, $validated): Quiz {
            $coverPath = array_key_exists('cover_image_path', $validated)
                ? ($owner ? $this->mediaService->adoptIfTemp($validated['cover_image_path'], $owner, $quiz) : $validated['cover_image_path'])
                : $quiz->cover_image_path;

            $quiz->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'cover_image_path' => $coverPath,
                'status' => $validated['status'],
                'visibility' => $validated['visibility'],
                'default_time' => $validated['default_time'],
                'default_clue_time' => $validated['default_clue_time'],
                'default_question_count' => $validated['default_question_count'] ?? null,
                'randomize_questions' => (bool) ($validated['randomize_questions'] ?? true),
                'show_question_on_mobile' => (bool) ($validated['show_question_on_mobile'] ?? false),
                'streak_enabled' => (bool) ($validated['streak_enabled'] ?? true),
            ]);

            $this->syncTags($quiz, $validated['tags'] ?? []);
            $this->syncQuestions($quiz, $owner, $validated['questions'] ?? []);

            return $quiz->load(['tags', 'questions.options', 'questions.clues']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function validatePayload(array $payload): array
    {
        $maxQuestions = $this->settings->getInt('max_questions_per_quiz', 50);
        $maxClues = $this->settings->getInt('max_clues_per_question', 10);
        $maxPrompt = $this->settings->getInt('max_prompt_length', 500);
        $maxOption = $this->settings->getInt('max_option_length', 200);
        $maxAnswer = $this->settings->getInt('max_answer_length', 150);

        $validator = Validator::make($payload, [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'cover_image_path' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'string', Rule::in(array_column(QuizStatus::cases(), 'value'))],
            'visibility' => ['required', 'string', Rule::in(array_column(QuizVisibility::cases(), 'value'))],
            'default_time' => ['required', 'integer', 'min:5', 'max:600'],
            'default_clue_time' => ['required', 'integer', 'min:5', 'max:300'],
            'default_question_count' => ['nullable', 'integer', 'min:1', "max:{$maxQuestions}"],
            'randomize_questions' => ['boolean'],
            'show_question_on_mobile' => ['boolean'],
            'streak_enabled' => ['boolean'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:60'],
            'questions' => ['nullable', 'array', "max:{$maxQuestions}"],
            'questions.*.type' => ['required', 'string', Rule::in(array_column(QuestionType::cases(), 'value'))],
            'questions.*.prompt' => ['required', 'string', "max:{$maxPrompt}"],
            'questions.*.time_limit' => ['nullable', 'integer', 'min:5', 'max:600'],
            'questions.*.clues_mode' => ['nullable', 'string', Rule::in(array_column(CluesMode::cases(), 'value'))],
            'questions.*.auto_eval_enabled' => ['boolean'],
            'questions.*.accepted_answers' => ['nullable', 'array', 'max:50'],
            'questions.*.accepted_answers.*' => ['string', "max:{$maxAnswer}"],
            'questions.*.answer_text' => ['nullable', 'string', 'max:500'],
            'questions.*.answer_image_path' => ['nullable', 'string', 'max:500'],
            'questions.*.media_type' => ['nullable', 'string', Rule::in(array_column(MediaType::cases(), 'value'))],
            'questions.*.media_path' => ['nullable', 'string', 'max:500'],
            'questions.*.media_start' => ['nullable', 'integer', 'min:0'],
            'questions.*.media_end' => ['nullable', 'integer', 'min:0'],
            'questions.*.options' => ['nullable', 'array', 'max:4'],
            'questions.*.options.*.text' => ['required_with:questions.*.options', 'string', "max:{$maxOption}"],
            'questions.*.options.*.is_correct' => ['boolean'],
            'questions.*.clues' => ['nullable', 'array', "max:{$maxClues}"],
            'questions.*.clues.*.text' => ['nullable', 'string', "max:{$maxPrompt}"],
            'questions.*.clues.*.media_type' => ['nullable', 'string', Rule::in(array_column(MediaType::cases(), 'value'))],
            'questions.*.clues.*.media_path' => ['nullable', 'string', 'max:500'],
            'questions.*.clues.*.media_start' => ['nullable', 'integer', 'min:0'],
            'questions.*.clues.*.media_end' => ['nullable', 'integer', 'min:0'],
        ]);

        $validator->after(function ($v) use ($payload): void {
            $questions = $payload['questions'] ?? [];
            $status = $payload['status'] ?? QuizStatus::Draft->value;

            if ($status === QuizStatus::Published->value && count($questions) === 0) {
                $v->errors()->add('questions', 'Un quiz publicado debe tener al menos una pregunta.');
            }

            foreach ($questions as $index => $q) {
                $type = $q['type'] ?? '';

                if ($type === QuestionType::Choice->value) {
                    $options = $q['options'] ?? [];
                    if (count($options) < 2 || count($options) > 4) {
                        $v->errors()->add("questions.{$index}.options", 'Las preguntas de opciones deben tener entre 2 y 4 opciones.');
                    } elseif (! collect($options)->contains(fn ($opt) => ! empty($opt['is_correct']))) {
                        $v->errors()->add("questions.{$index}.options", 'Debe marcarse al menos una opción como correcta.');
                    }
                }

                if ($type === QuestionType::Clues->value) {
                    $clues = $q['clues'] ?? [];
                    if (count($clues) < 1) {
                        $v->errors()->add("questions.{$index}.clues", 'Adivina en pasos requiere al menos 1 pista.');
                    }
                    foreach ($clues as $cIdx => $clue) {
                        $hasText = filled($clue['text'] ?? null);
                        $hasMedia = ($clue['media_type'] ?? 'none') !== 'none' && filled($clue['media_path'] ?? null);
                        if (! $hasText && ! $hasMedia) {
                            $v->errors()->add("questions.{$index}.clues.{$cIdx}", 'Cada pista debe incluir texto o un elemento multimedia.');
                        }
                    }
                }
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * @param  array<int, string>  $tagNames
     */
    private function syncTags(Quiz $quiz, array $tagNames): void
    {
        $tagIds = [];

        foreach ($tagNames as $rawName) {
            $name = trim($rawName);
            if ($name === '') {
                continue;
            }

            $slug = Str::slug($name);
            if ($slug === '') {
                continue;
            }

            $tag = Tag::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name],
            );

            $tagIds[] = $tag->id;
        }

        $quiz->tags()->sync(array_values(array_unique($tagIds)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $questionsData
     */
    private function syncQuestions(Quiz $quiz, ?User $owner, array $questionsData): void
    {
        $quiz->questions()->delete();

        foreach (array_values($questionsData) as $order => $q) {
            $type = $q['type'];
            $isClues = $type === QuestionType::Clues->value;

            $accepted = collect($q['accepted_answers'] ?? [])
                ->map(fn ($item) => trim((string) $item))
                ->filter(fn ($item) => $item !== '')
                ->values()
                ->all();

            $qMediaType = $isClues ? MediaType::None->value : ($q['media_type'] ?? MediaType::None->value);
            $qMediaPath = $isClues ? null : ($q['media_path'] ?? null);
            if ($owner && $qMediaType !== MediaType::None->value && $qMediaType !== MediaType::Youtube->value) {
                $qMediaPath = $this->mediaService->adoptIfTemp($qMediaPath, $owner, $quiz);
            }

            $answerImagePath = $q['answer_image_path'] ?? null;
            if ($owner && filled($answerImagePath)) {
                $answerImagePath = $this->mediaService->adoptIfTemp($answerImagePath, $owner, $quiz);
            }

            $question = $quiz->questions()->create([
                'order' => $order,
                'type' => $type,
                'prompt' => trim((string) $q['prompt']),
                'time_limit' => isset($q['time_limit']) && $q['time_limit'] !== '' ? (int) $q['time_limit'] : null,
                'clues_mode' => $isClues ? ($q['clues_mode'] ?? CluesMode::Locked->value) : null,
                'auto_eval_enabled' => $type !== QuestionType::Choice->value && (bool) ($q['auto_eval_enabled'] ?? false),
                'accepted_answers' => $type !== QuestionType::Choice->value ? $accepted : null,
                'answer_text' => $type !== QuestionType::Choice->value && filled($q['answer_text'] ?? null) ? trim((string) $q['answer_text']) : null,
                'answer_image_path' => $answerImagePath,
                // For clues, root question has no media (media belongs to each clue, max 1 per clue)
                'media_type' => $qMediaType,
                'media_path' => $qMediaPath,
                'media_start' => $isClues ? null : ($q['media_start'] ?? null),
                'media_end' => $isClues ? null : ($q['media_end'] ?? null),
            ]);

            if ($type === QuestionType::Choice->value) {
                foreach (array_values($q['options'] ?? []) as $optIndex => $opt) {
                    $question->options()->create([
                        'label' => self::OPTION_LABELS[$optIndex] ?? 'D',
                        'text' => trim((string) $opt['text']),
                        'is_correct' => (bool) ($opt['is_correct'] ?? false),
                    ]);
                }
            }

            if ($isClues) {
                foreach (array_values($q['clues'] ?? []) as $clueOrder => $clue) {
                    $clueMediaType = $clue['media_type'] ?? MediaType::None->value;
                    $clueMediaPath = $clueMediaType !== MediaType::None->value ? ($clue['media_path'] ?? null) : null;
                    if ($owner && $clueMediaType !== MediaType::None->value && $clueMediaType !== MediaType::Youtube->value) {
                        $clueMediaPath = $this->mediaService->adoptIfTemp($clueMediaPath, $owner, $quiz);
                    }

                    $question->clues()->create([
                        'order' => $clueOrder,
                        'text' => filled($clue['text'] ?? null) ? trim((string) $clue['text']) : null,
                        'media_type' => $clueMediaType,
                        'media_path' => $clueMediaPath,
                        'media_start' => $clueMediaType !== MediaType::None->value ? ($clue['media_start'] ?? null) : null,
                        'media_end' => $clueMediaType !== MediaType::None->value ? ($clue['media_end'] ?? null) : null,
                    ]);
                }
            }
        }
    }
}

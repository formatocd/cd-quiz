<?php

namespace App\Domain\Quiz\Services;

use App\Domain\Quiz\Enums\QuizStatus;
use App\Domain\Quiz\Enums\QuizVisibility;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class QuizDuplicator
{
    public function __construct(
        private readonly QuizMediaService $mediaService,
    ) {}

    public function duplicate(Quiz $source, User $targetUser): Quiz
    {
        $source->load(['tags', 'questions.options', 'questions.clues']);

        return DB::transaction(function () use ($source, $targetUser): Quiz {
            $copy = Quiz::query()->create([
                'user_id' => $targetUser->id,
                'title' => "{$source->title} (Copia)",
                'description' => $source->description,
                'cover_image_path' => null,
                'status' => QuizStatus::Draft->value,
                'visibility' => QuizVisibility::Private->value,
                'default_time' => $source->default_time,
                'default_clue_time' => $source->default_clue_time,
                'default_question_count' => $source->default_question_count,
                'randomize_questions' => $source->randomize_questions,
                'show_question_on_mobile' => $source->show_question_on_mobile,
                'streak_enabled' => $source->streak_enabled,
            ]);

            if (filled($source->cover_image_path)) {
                $copy->forceFill([
                    'cover_image_path' => $this->mediaService->copyFileForQuiz((string) $source->cover_image_path, $copy),
                ])->save();
            }

            $copy->tags()->sync($source->tags->pluck('id')->all());

            foreach ($source->questions as $question) {
                $copiedMediaPath = $question->hasLocalMedia()
                    ? $this->mediaService->copyFileForQuiz((string) $question->media_path, $copy)
                    : $question->media_path;

                $copiedAnswerImg = filled($question->answer_image_path)
                    ? $this->mediaService->copyFileForQuiz((string) $question->answer_image_path, $copy)
                    : null;

                $newQuestion = $copy->questions()->create([
                    'order' => $question->order,
                    'type' => $question->type,
                    'prompt' => $question->prompt,
                    'time_limit' => $question->time_limit,
                    'clues_mode' => $question->clues_mode,
                    'auto_eval_enabled' => $question->auto_eval_enabled,
                    'accepted_answers' => $question->accepted_answers,
                    'answer_text' => $question->answer_text,
                    'answer_image_path' => $copiedAnswerImg,
                    'media_type' => $question->media_type,
                    'media_path' => $copiedMediaPath,
                    'media_start' => $question->media_start,
                    'media_end' => $question->media_end,
                ]);

                foreach ($question->options as $option) {
                    $newQuestion->options()->create([
                        'label' => $option->label,
                        'text' => $option->text,
                        'is_correct' => $option->is_correct,
                    ]);
                }

                foreach ($question->clues as $clue) {
                    $copiedCluePath = $clue->hasLocalMedia()
                        ? $this->mediaService->copyFileForQuiz((string) $clue->media_path, $copy)
                        : $clue->media_path;

                    $newQuestion->clues()->create([
                        'order' => $clue->order,
                        'text' => $clue->text,
                        'media_type' => $clue->media_type,
                        'media_path' => $copiedCluePath,
                        'media_start' => $clue->media_start,
                        'media_end' => $clue->media_end,
                    ]);
                }
            }

            return $copy->load(['tags', 'questions.options', 'questions.clues']);
        });
    }
}

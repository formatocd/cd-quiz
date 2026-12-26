<?php

namespace App\Domain\Quiz\Services;

use App\Models\Quiz;
use RuntimeException;
use ZipArchive;

class QuizExporter
{
    public function __construct(
        private readonly QuizMediaService $mediaService,
    ) {}

    /**
     * @return array{payload: array<string, mixed>, media_files: array<string, string>}
     */
    public function buildPayload(Quiz $quiz): array
    {
        $quiz->load(['tags', 'questions.options', 'questions.clues']);

        $mediaFiles = [];

        $coverRef = null;
        if (filled($quiz->cover_image_path) && $this->mediaService->exists((string) $quiz->cover_image_path)) {
            $coverRef = 'media/'.basename((string) $quiz->cover_image_path);
            $mediaFiles[$coverRef] = $this->mediaService->absolutePath((string) $quiz->cover_image_path);
        }

        $questions = $quiz->questions->map(function ($q) use (&$mediaFiles) {
            $mediaRef = $q->media_path;
            if ($q->hasLocalMedia() && $this->mediaService->exists((string) $q->media_path)) {
                $archiveName = 'media/'.basename((string) $q->media_path);
                $mediaFiles[$archiveName] = $this->mediaService->absolutePath((string) $q->media_path);
                $mediaRef = $archiveName;
            }

            $answerImgRef = null;
            if (filled($q->answer_image_path) && $this->mediaService->exists((string) $q->answer_image_path)) {
                $archiveName = 'media/'.basename((string) $q->answer_image_path);
                $mediaFiles[$archiveName] = $this->mediaService->absolutePath((string) $q->answer_image_path);
                $answerImgRef = $archiveName;
            }

            return [
                'order' => $q->order,
                'type' => $q->type,
                'prompt' => $q->prompt,
                'time_limit' => $q->time_limit,
                'clues_mode' => $q->clues_mode,
                'auto_eval_enabled' => $q->auto_eval_enabled,
                'accepted_answers' => $q->accepted_answers ?? [],
                'answer_text' => $q->answer_text,
                'answer_image_path' => $answerImgRef,
                'media_type' => $q->media_type,
                'media_path' => $mediaRef,
                'media_start' => $q->media_start,
                'media_end' => $q->media_end,
                'options' => $q->options->map(fn ($opt) => [
                    'label' => $opt->label,
                    'text' => $opt->text,
                    'is_correct' => $opt->is_correct,
                ])->values()->all(),
                'clues' => $q->clues->map(function ($clue) use (&$mediaFiles) {
                    $clueRef = $clue->media_path;
                    if ($clue->hasLocalMedia() && $this->mediaService->exists((string) $clue->media_path)) {
                        $archiveName = 'media/'.basename((string) $clue->media_path);
                        $mediaFiles[$archiveName] = $this->mediaService->absolutePath((string) $clue->media_path);
                        $clueRef = $archiveName;
                    }

                    return [
                        'order' => $clue->order,
                        'text' => $clue->text,
                        'media_type' => $clue->media_type,
                        'media_path' => $clueRef,
                        'media_start' => $clue->media_start,
                        'media_end' => $clue->media_end,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        $payload = [
            'schema_version' => 1,
            'exported_at' => now()->toIso8601String(),
            'quiz' => [
                'title' => $quiz->title,
                'description' => $quiz->description,
                'cover_image_path' => $coverRef,
                'default_time' => $quiz->default_time,
                'default_clue_time' => $quiz->default_clue_time,
                'default_question_count' => $quiz->default_question_count,
                'randomize_questions' => $quiz->randomize_questions,
                'show_question_on_mobile' => $quiz->show_question_on_mobile,
                'streak_enabled' => $quiz->streak_enabled,
                'tags' => $quiz->tags->pluck('name')->values()->all(),
                'questions' => $questions,
            ],
        ];

        return [
            'payload' => $payload,
            'media_files' => $mediaFiles,
        ];
    }

    public function createZipArchive(Quiz $quiz): string
    {
        $built = $this->buildPayload($quiz);

        $tmpFile = tempnam(sys_get_temp_dir(), 'cdquiz_export_');
        if ($tmpFile === false) {
            throw new RuntimeException('No se pudo crear archivo temporal para exportación.');
        }

        $zipPath = $tmpFile.'.zip';
        @unlink($tmpFile);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo inicializar el paquete ZIP.');
        }

        $zip->addFromString('quiz.json', (string) json_encode($built['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        foreach ($built['media_files'] as $archiveName => $absolutePath) {
            if (is_file($absolutePath)) {
                $zip->addFile($absolutePath, $archiveName);
            }
        }

        $zip->close();

        return $zipPath;
    }
}

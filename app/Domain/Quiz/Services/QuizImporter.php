<?php

namespace App\Domain\Quiz\Services;

use App\Domain\Quiz\Enums\MediaType;
use App\Domain\Quiz\Enums\QuizStatus;
use App\Domain\Quiz\Enums\QuizVisibility;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

class QuizImporter
{
    public function __construct(
        private readonly QuizSyncService $syncService,
        private readonly QuizMediaService $mediaService,
    ) {}

    public function import(User $user, UploadedFile $file): Quiz
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if ($ext === 'json') {
            return $this->importJson($user, (string) file_get_contents((string) $file->getRealPath()));
        }

        if ($ext === 'zip') {
            return $this->importZip($user, (string) $file->getRealPath());
        }

        throw ValidationException::withMessages([
            'file' => 'Formato no soportado. Sube un archivo .zip o .json exportado por CD Quiz.',
        ]);
    }

    private function importJson(User $user, string $rawJson): Quiz
    {
        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded) || ! isset($decoded['quiz']) || ! is_array($decoded['quiz'])) {
            throw ValidationException::withMessages([
                'file' => 'El archivo JSON no tiene una estructura válida de CD Quiz.',
            ]);
        }

        $quizData = $this->normalizeImportedQuizData($decoded['quiz'], []);

        return $this->syncService->create($user, $quizData);
    }

    private function importZip(User $user, string $zipPath): Quiz
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw ValidationException::withMessages([
                'file' => 'No se pudo abrir el archivo ZIP.',
            ]);
        }

        try {
            $jsonRaw = null;
            $mediaBuffers = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (! is_string($entryName) || str_ends_with($entryName, '/')) {
                    continue;
                }

                // Strict anti-Zip Slip validation
                if (
                    str_contains($entryName, '..')
                    || str_starts_with($entryName, '/')
                    || str_contains($entryName, '\\')
                    || preg_match('/^[A-Za-z]:/', $entryName) === 1
                ) {
                    throw ValidationException::withMessages([
                        'file' => 'El paquete ZIP contiene rutas inseguras y fue rechazado.',
                    ]);
                }

                if ($entryName === 'quiz.json') {
                    $jsonRaw = $zip->getFromIndex($i);
                    continue;
                }

                if (preg_match('/^media\/[A-Za-z0-9._-]+$/', $entryName) === 1) {
                    $contents = $zip->getFromIndex($i);
                    if ($contents !== false) {
                        $mediaBuffers[$entryName] = $contents;
                    }
                    continue;
                }

                throw ValidationException::withMessages([
                    'file' => "Entrada no permitida dentro del paquete ZIP: {$entryName}",
                ]);
            }

            if (! is_string($jsonRaw)) {
                throw ValidationException::withMessages([
                    'file' => 'El paquete ZIP no contiene el archivo quiz.json.',
                ]);
            }

            $decoded = json_decode($jsonRaw, true);
            if (! is_array($decoded) || ! isset($decoded['quiz']) || ! is_array($decoded['quiz'])) {
                throw ValidationException::withMessages([
                    'file' => 'El archivo quiz.json del paquete ZIP no es válido.',
                ]);
            }

            return DB::transaction(function () use ($user, $decoded, $mediaBuffers): Quiz {
                // Create placeholder quiz to obtain ID for isolated media folder
                $baseData = $this->normalizeImportedQuizData($decoded['quiz'], []);
                $quiz = $this->syncService->create($user, [
                    ...$baseData,
                    'questions' => [],
                ]);

                try {
                    $storedMap = [];
                    foreach ($mediaBuffers as $archivePath => $contents) {
                        $stored = $this->mediaService->storeRawContents($quiz, $contents, basename($archivePath));
                        $storedMap[$archivePath] = $stored;
                    }

                    $finalData = $this->normalizeImportedQuizData($decoded['quiz'], $storedMap);

                    return $this->syncService->update($quiz, $finalData);
                } catch (Throwable $e) {
                    $this->mediaService->deleteQuizMediaDirectory($quiz);
                    throw $e;
                }
            });
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<string, mixed>  $rawQuiz
     * @param  array<string, array{media_type: string, media_path: string}>  $storedMediaMap
     * @return array<string, mixed>
     */
    private function normalizeImportedQuizData(array $rawQuiz, array $storedMediaMap): array
    {
        $questions = [];

        foreach ($rawQuiz['questions'] ?? [] as $q) {
            if (! is_array($q)) {
                continue;
            }

            [$qMediaType, $qMediaPath] = $this->resolveImportedMedia(
                $q['media_type'] ?? MediaType::None->value,
                $q['media_path'] ?? null,
                $storedMediaMap,
            );

            $clues = [];
            foreach ($q['clues'] ?? [] as $clue) {
                if (! is_array($clue)) {
                    continue;
                }

                [$cMediaType, $cMediaPath] = $this->resolveImportedMedia(
                    $clue['media_type'] ?? MediaType::None->value,
                    $clue['media_path'] ?? null,
                    $storedMediaMap,
                );

                $clues[] = [
                    'text' => $clue['text'] ?? null,
                    'media_type' => $cMediaType,
                    'media_path' => $cMediaPath,
                    'media_start' => $clue['media_start'] ?? null,
                    'media_end' => $clue['media_end'] ?? null,
                ];
            }

            $ansImgRef = $q['answer_image_path'] ?? null;
            $ansImgPath = ($ansImgRef && isset($storedMediaMap[$ansImgRef])) ? $storedMediaMap[$ansImgRef]['media_path'] : null;

            $questions[] = [
                'type' => $q['type'] ?? 'choice',
                'prompt' => $q['prompt'] ?? '',
                'time_limit' => $q['time_limit'] ?? null,
                'clues_mode' => $q['clues_mode'] ?? null,
                'auto_eval_enabled' => (bool) ($q['auto_eval_enabled'] ?? false),
                'accepted_answers' => $q['accepted_answers'] ?? [],
                'answer_text' => $q['answer_text'] ?? null,
                'answer_image_path' => $ansImgPath,
                'media_type' => $qMediaType,
                'media_path' => $qMediaPath,
                'media_start' => $q['media_start'] ?? null,
                'media_end' => $q['media_end'] ?? null,
                'options' => $q['options'] ?? [],
                'clues' => $clues,
            ];
        }

        $coverRef = $rawQuiz['cover_image_path'] ?? null;
        $coverPath = ($coverRef && isset($storedMediaMap[$coverRef])) ? $storedMediaMap[$coverRef]['media_path'] : null;

        return [
            'title' => (string) ($rawQuiz['title'] ?? 'Quiz importado'),
            'description' => $rawQuiz['description'] ?? null,
            'cover_image_path' => $coverPath,
            'status' => QuizStatus::Draft->value,
            'visibility' => QuizVisibility::Private->value,
            'default_time' => (int) ($rawQuiz['default_time'] ?? 20),
            'default_clue_time' => (int) ($rawQuiz['default_clue_time'] ?? 10),
            'default_question_count' => isset($rawQuiz['default_question_count']) ? (int) $rawQuiz['default_question_count'] : null,
            'randomize_questions' => (bool) ($rawQuiz['randomize_questions'] ?? true),
            'show_question_on_mobile' => (bool) ($rawQuiz['show_question_on_mobile'] ?? false),
            'streak_enabled' => (bool) ($rawQuiz['streak_enabled'] ?? true),
            'tags' => $rawQuiz['tags'] ?? [],
            'questions' => $questions,
        ];
    }

    /**
     * @param  array<string, array{media_type: string, media_path: string}>  $storedMediaMap
     * @return array{0: string, 1: string|null}
     */
    private function resolveImportedMedia(string $type, ?string $path, array $storedMediaMap): array
    {
        if ($type === MediaType::Youtube->value && filled($path)) {
            return [MediaType::Youtube->value, $path];
        }

        if ($path && isset($storedMediaMap[$path])) {
            return [$storedMediaMap[$path]['media_type'], $storedMediaMap[$path]['media_path']];
        }

        return [MediaType::None->value, null];
    }
}

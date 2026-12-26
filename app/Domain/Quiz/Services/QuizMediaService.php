<?php

namespace App\Domain\Quiz\Services;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Domain\Quiz\Enums\MediaType;
use App\Models\Quiz;
use App\Models\User;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuizMediaService
{
    private const DISK = 'local';

    public function __construct(
        private readonly SystemSettingsService $settings,
        private readonly ImageOptimizerService $imageOptimizer,
    ) {}

    /**
     * Store media before a quiz exists (draft/create flow) or for cover image.
     *
     * @return array{media_type: string, media_path: string, filename: string, url: string}
     */
    public function storeTempUpload(User $user, UploadedFile $file, bool $imagesOnly = false): array
    {
        $maxKb = $this->settings->getInt('max_media_size_kb', 10240);
        if (($file->getSize() ?? 0) > $maxKb * 1024) {
            throw ValidationException::withMessages([
                'file' => "El archivo supera el tamaño máximo permitido ({$maxKb} KB).",
            ]);
        }

        $realMime = $this->detectRealMime($file->getRealPath());
        $mediaType = $this->validateMimeAndResolveType($realMime);

        if ($imagesOnly && $mediaType !== MediaType::Image) {
            throw ValidationException::withMessages([
                'file' => 'La portada debe ser una imagen válida (JPG, PNG, WEBP o GIF).',
            ]);
        }

        $optimized = $mediaType === MediaType::Image
            ? $this->imageOptimizer->optimize((string) file_get_contents((string) $file->getRealPath()), $realMime)
            : null;

        if ($optimized !== null) {
            $filename = Str::uuid()->toString().'.'.$optimized['extension'];
            $relativePath = "quiz-media/uploads/{$user->id}/{$filename}";
            Storage::disk(self::DISK)->put($relativePath, $optimized['contents']);
        } else {
            $ext = $this->extensionForMime($realMime, $file->getClientOriginalExtension());
            $filename = Str::uuid()->toString().'.'.$ext;
            $relativePath = "quiz-media/uploads/{$user->id}/{$filename}";
            Storage::disk(self::DISK)->putFileAs("quiz-media/uploads/{$user->id}", $file, $filename);
        }

        return [
            'media_type' => $mediaType->value,
            'media_path' => $relativePath,
            'filename' => $filename,
            'url' => route('media.upload', ['filename' => $filename]),
        ];
    }

    /**
     * Move a user's temporary upload into the quiz's dedicated private folder (idempotent).
     */
    public function adoptIfTemp(?string $path, User $user, Quiz $quiz): ?string
    {
        if (blank($path)) {
            return null;
        }

        $prefix = "quiz-media/uploads/{$user->id}/";
        if (! str_starts_with($path, $prefix)) {
            return $path;
        }

        $filename = basename($path);
        $targetPath = "quiz-media/{$quiz->id}/{$filename}";

        if (Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->move($path, $targetPath);

            return $targetPath;
        }

        // Idempotency: if already adopted on a previous save, keep the permanent quiz path
        if (Storage::disk(self::DISK)->exists($targetPath)) {
            return $targetPath;
        }

        return null;
    }

    /**
     * @return array{media_type: string, media_path: string, filename: string, url: string}
     */
    public function storeUpload(Quiz $quiz, UploadedFile $file, bool $imagesOnly = false): array
    {
        $maxKb = $this->settings->getInt('max_media_size_kb', 10240);
        if (($file->getSize() ?? 0) > $maxKb * 1024) {
            throw ValidationException::withMessages([
                'file' => "El archivo supera el tamaño máximo permitido ({$maxKb} KB).",
            ]);
        }

        $realMime = $this->detectRealMime($file->getRealPath());
        $mediaType = $this->validateMimeAndResolveType($realMime);

        if ($imagesOnly && $mediaType !== MediaType::Image) {
            throw ValidationException::withMessages([
                'file' => 'La portada debe ser una imagen válida (JPG, PNG, WEBP o GIF).',
            ]);
        }

        $optimized = $mediaType === MediaType::Image
            ? $this->imageOptimizer->optimize((string) file_get_contents((string) $file->getRealPath()), $realMime)
            : null;

        if ($optimized !== null) {
            $filename = Str::uuid()->toString().'.'.$optimized['extension'];
            $relativePath = "quiz-media/{$quiz->id}/{$filename}";
            Storage::disk(self::DISK)->put($relativePath, $optimized['contents']);
        } else {
            $ext = $this->extensionForMime($realMime, $file->getClientOriginalExtension());
            $filename = Str::uuid()->toString().'.'.$ext;
            $relativePath = "quiz-media/{$quiz->id}/{$filename}";
            Storage::disk(self::DISK)->putFileAs("quiz-media/{$quiz->id}", $file, $filename);
        }

        return [
            'media_type' => $mediaType->value,
            'media_path' => $relativePath,
            'filename' => $filename,
            'url' => route('media.quiz', ['quiz' => $quiz->id, 'filename' => $filename]),
        ];
    }

    public function storeRawContents(Quiz $quiz, string $contents, string $originalFilename): array
    {
        $maxKb = $this->settings->getInt('max_media_size_kb', 10240);
        if (strlen($contents) > $maxKb * 1024) {
            throw ValidationException::withMessages([
                'file' => "El archivo '{$originalFilename}' supera el tamaño máximo permitido ({$maxKb} KB).",
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $realMime = (string) $finfo->buffer($contents);
        $mediaType = $this->validateMimeAndResolveType($realMime);
        $ext = $this->extensionForMime($realMime, pathinfo($originalFilename, PATHINFO_EXTENSION));

        $filename = Str::uuid()->toString().'.'.$ext;
        $relativePath = "quiz-media/{$quiz->id}/{$filename}";

        Storage::disk(self::DISK)->put($relativePath, $contents);

        return [
            'media_type' => $mediaType->value,
            'media_path' => $relativePath,
            'filename' => $filename,
        ];
    }

    public function copyFileForQuiz(string $sourceRelativePath, Quiz $targetQuiz): ?string
    {
        if (! Storage::disk(self::DISK)->exists($sourceRelativePath)) {
            return null;
        }

        $ext = pathinfo($sourceRelativePath, PATHINFO_EXTENSION);
        $newFilename = Str::uuid()->toString().($ext ? ".{$ext}" : '');
        $targetPath = "quiz-media/{$targetQuiz->id}/{$newFilename}";

        Storage::disk(self::DISK)->copy($sourceRelativePath, $targetPath);

        return $targetPath;
    }

    public function deleteQuizMediaDirectory(Quiz $quiz): void
    {
        Storage::disk(self::DISK)->deleteDirectory("quiz-media/{$quiz->id}");
    }

    public function absolutePath(string $relativePath): string
    {
        return Storage::disk(self::DISK)->path($relativePath);
    }

    public function exists(string $relativePath): bool
    {
        return Storage::disk(self::DISK)->exists($relativePath);
    }

    public function publicUrlFor(?string $mediaType, ?string $mediaPath, int $quizId): ?string
    {
        if (! $mediaType || $mediaType === MediaType::None->value || blank($mediaPath)) {
            return null;
        }

        if ($mediaType === MediaType::Youtube->value) {
            return $mediaPath;
        }

        return route('media.quiz', [
            'quiz' => $quizId,
            'filename' => basename($mediaPath),
        ]);
    }

    private function detectRealMime(string|false $realPath): string
    {
        if (! $realPath || ! is_file($realPath)) {
            return 'application/octet-stream';
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        return (string) ($finfo->file($realPath) ?: 'application/octet-stream');
    }

    private function validateMimeAndResolveType(string $mime): MediaType
    {
        $allowed = (array) $this->settings->get('allowed_media_mimes', []);

        if (! in_array($mime, $allowed, true)) {
            throw ValidationException::withMessages([
                'file' => "Tipo de archivo no permitido ({$mime}).",
            ]);
        }

        if (str_starts_with($mime, 'image/')) {
            return MediaType::Image;
        }
        if (str_starts_with($mime, 'audio/')) {
            return MediaType::Audio;
        }
        if (str_starts_with($mime, 'video/')) {
            return MediaType::Video;
        }

        throw ValidationException::withMessages([
            'file' => "Tipo multimedia no soportado ({$mime}).",
        ]);
    }

    private function extensionForMime(string $mime, string $fallbackExt): string
    {
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'audio/mpeg' => 'mp3',
            'audio/ogg' => 'ogg',
            'audio/wav' => 'wav',
            'audio/x-wav' => 'wav',
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
        ];

        $ext = $map[$mime] ?? strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $fallbackExt) ?: 'bin');

        return $ext;
    }
}

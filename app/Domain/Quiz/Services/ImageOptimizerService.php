<?php

namespace App\Domain\Quiz\Services;

use Imagick;
use Throwable;

class ImageOptimizerService
{
    private const MAX_DIMENSION = 1920;

    private const WEBP_QUALITY = 82;

    /**
     * Optimize JPEG/PNG/WebP images (resize down to max 1920px keeping aspect ratio and convert to WebP).
     * Animated GIFs are left untouched to preserve animation.
     *
     * @return array{contents: string, mime: string, extension: string}|null
     */
    public function optimize(string $rawBytes, string $mime): ?array
    {
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        $result = $this->optimizeWithImagick($rawBytes) ?? $this->optimizeWithGd($rawBytes);

        if ($result === null) {
            return null;
        }

        // If already WebP and the re-encoded version is somehow larger, keep original
        if ($mime === 'image/webp' && strlen($result['contents']) >= strlen($rawBytes)) {
            return null;
        }

        return $result;
    }

    /**
     * @return array{contents: string, mime: string, extension: string}|null
     */
    private function optimizeWithImagick(string $rawBytes): ?array
    {
        if (! class_exists(Imagick::class)) {
            return null;
        }

        try {
            $imagick = new Imagick;
            $imagick->readImageBlob($rawBytes);

            if (! in_array('WEBP', $imagick->queryFormats('WEBP'), true)) {
                $imagick->clear();

                return null;
            }

            $imagick->autoOrient();
            $width = $imagick->getImageWidth();
            $height = $imagick->getImageHeight();

            if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
                $imagick->thumbnailImage(self::MAX_DIMENSION, self::MAX_DIMENSION, true);
            }

            $imagick->stripImage();
            $imagick->setImageFormat('webp');
            $imagick->setImageCompressionQuality(self::WEBP_QUALITY);

            $blob = $imagick->getImagesBlob();
            $imagick->clear();

            if ($blob === '') {
                return null;
            }

            return [
                'contents' => $blob,
                'mime' => 'image/webp',
                'extension' => 'webp',
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{contents: string, mime: string, extension: string}|null
     */
    private function optimizeWithGd(string $rawBytes): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return null;
        }

        $source = @imagecreatefromstring($rawBytes);
        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);

        if ($width <= 0 || $height <= 0) {
            return null;
        }

        // Ensure truecolor + alpha preservation (required by imagewebp for palette PNGs)
        if (! imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }
        imagealphablending($source, true);
        imagesavealpha($source, true);

        $target = $source;

        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            $scale = min(self::MAX_DIMENSION / $width, self::MAX_DIMENSION / $height);
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            if ($resized !== false) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
                imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                $target = $resized;
            }
        }

        ob_start();
        $ok = imagewebp($target, null, self::WEBP_QUALITY);
        $webpBytes = ob_get_clean();

        if (! $ok || ! is_string($webpBytes) || $webpBytes === '') {
            return null;
        }

        return [
            'contents' => $webpBytes,
            'mime' => 'image/webp',
            'extension' => 'webp',
        ];
    }
}

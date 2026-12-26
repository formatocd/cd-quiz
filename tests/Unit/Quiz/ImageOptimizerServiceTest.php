<?php

namespace Tests\Unit\Quiz;

use App\Domain\Quiz\Services\ImageOptimizerService;
use PHPUnit\Framework\TestCase;

class ImageOptimizerServiceTest extends TestCase
{
    public function test_large_png_is_resized_and_converted_to_webp(): void
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD con soporte WebP no está disponible en este entorno.');
        }

        $img = imagecreatetruecolor(2400, 1200);
        $bg = imagecolorallocate($img, 40, 90, 200);
        imagefilledrectangle($img, 0, 0, 2400, 1200, $bg);

        ob_start();
        imagepng($img);
        $pngBytes = (string) ob_get_clean();

        $optimizer = new ImageOptimizerService;
        $result = $optimizer->optimize($pngBytes, 'image/png');

        $this->assertNotNull($result);
        $this->assertSame('image/webp', $result['mime']);
        $this->assertSame('webp', $result['extension']);

        $outImg = imagecreatefromstring($result['contents']);
        $this->assertNotFalse($outImg);
        $this->assertSame(1920, imagesx($outImg));
        $this->assertSame(960, imagesy($outImg));
    }

    public function test_gif_is_left_untouched_to_preserve_animation(): void
    {
        $optimizer = new ImageOptimizerService;

        $this->assertNull($optimizer->optimize('GIF89a...', 'image/gif'));
    }
}

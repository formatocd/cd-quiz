<?php

namespace Tests\Feature\Quiz;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class QuizImportExportTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function test_json_export_and_reimport_roundtrip(): void
    {
        $user = User::factory()->create();

        $quiz = Quiz::query()->create([
            'user_id' => $user->id,
            'title' => 'Exportable JSON',
            'status' => 'published',
            'visibility' => 'private',
            'default_time' => 25,
            'default_clue_time' => 12,
        ]);

        $quiz->questions()->create([
            'order' => 0,
            'type' => 'text',
            'prompt' => '¿Color del cielo?',
            'auto_eval_enabled' => true,
            'accepted_answers' => ['Azul'],
        ]);

        $exportResponse = $this->actingAs($user)->get("/quizzes/{$quiz->id}/export?format=json");
        $exportResponse->assertOk();
        $jsonContent = $exportResponse->getContent();

        $tmpJson = UploadedFile::fake()->createWithContent('quiz.json', $jsonContent);

        $importResponse = $this->actingAs($user)->post('/quizzes/import', ['file' => $tmpJson]);
        $imported = Quiz::query()->orderByDesc('id')->firstOrFail();

        $importResponse->assertRedirect(route('quizzes.edit', $imported));
        $this->assertNotSame($quiz->id, $imported->id);
        $this->assertSame('Exportable JSON', $imported->title);
        $this->assertSame('draft', $imported->status);
        $this->assertCount(1, $imported->questions);
    }

    public function test_zip_import_with_valid_media_succeeds_and_zip_slip_is_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        // 1. Valid ZIP with quiz.json + media/pixel.png
        $validZipPath = tempnam(sys_get_temp_dir(), 'cdquiz_valid_').'.zip';
        $zip = new ZipArchive;
        $zip->open($validZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('quiz.json', json_encode([
            'schema_version' => 1,
            'quiz' => [
                'title' => 'Quiz ZIP',
                'default_time' => 20,
                'default_clue_time' => 10,
                'questions' => [
                    [
                        'type' => 'text',
                        'prompt' => 'Mira la imagen',
                        'media_type' => 'image',
                        'media_path' => 'media/pixel.png',
                    ],
                ],
            ],
        ]));
        $zip->addFromString('media/pixel.png', base64_decode(self::TINY_PNG_BASE64));
        $zip->close();

        try {
            $upload = new UploadedFile($validZipPath, 'quiz.zip', 'application/zip', null, true);
            $response = $this->actingAs($user)->post('/quizzes/import', ['file' => $upload]);
            $imported = Quiz::query()->where('title', 'Quiz ZIP')->firstOrFail();

            $response->assertRedirect(route('quizzes.edit', $imported));
            $storedPath = $imported->questions()->firstOrFail()->media_path;
            $this->assertNotNull($storedPath);
            Storage::disk('local')->assertExists($storedPath);
        } finally {
            @unlink($validZipPath);
        }

        // 2. Malicious ZIP with Zip Slip path traversal
        $evilZipPath = tempnam(sys_get_temp_dir(), 'cdquiz_evil_').'.zip';
        $evilZip = new ZipArchive;
        $evilZip->open($evilZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $evilZip->addFromString('quiz.json', json_encode(['schema_version' => 1, 'quiz' => ['title' => 'Evil', 'questions' => []]]));
        $evilZip->addFromString('../evil.php', '<?php echo "pwned";');
        $evilZip->close();

        try {
            $evilUpload = new UploadedFile($evilZipPath, 'evil.zip', 'application/zip', null, true);
            $evilResponse = $this->actingAs($user)->post('/quizzes/import', ['file' => $evilUpload]);
            $evilResponse->assertSessionHasErrors('file');
        } finally {
            @unlink($evilZipPath);
        }
    }
}

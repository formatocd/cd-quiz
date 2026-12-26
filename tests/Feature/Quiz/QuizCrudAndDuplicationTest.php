<?php

namespace Tests\Feature\Quiz;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuizCrudAndDuplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_can_create_quiz_with_all_three_question_types_and_tags(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/quizzes', [
            'title' => 'Cine y Ciencia',
            'description' => 'Mix de pruebas',
            'status' => 'published',
            'visibility' => 'public',
            'default_time' => 20,
            'default_clue_time' => 10,
            'show_question_on_mobile' => false,
            'streak_enabled' => true,
            'tags' => ['cine', 'ciencia'],
            'questions' => [
                [
                    'type' => 'choice',
                    'prompt' => '¿Planeta rojo?',
                    'time_limit' => 15,
                    'options' => [
                        ['text' => 'Marte', 'is_correct' => true],
                        ['text' => 'Venus', 'is_correct' => false],
                    ],
                ],
                [
                    'type' => 'text',
                    'prompt' => 'Capital de Japón',
                    'auto_eval_enabled' => true,
                    'accepted_answers' => ['Tokio', 'Tokyo'],
                ],
                [
                    'type' => 'clues',
                    'prompt' => 'Adivina la película',
                    'clues_mode' => 'locked',
                    'auto_eval_enabled' => true,
                    'accepted_answers' => ['Matrix'],
                    'clues' => [
                        ['text' => 'Estrenada en 1999', 'media_type' => 'none'],
                        ['text' => 'Pastilla roja o azul', 'media_type' => 'youtube', 'media_path' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'media_start' => 5, 'media_end' => 20],
                    ],
                ],
            ],
        ]);

        $quiz = Quiz::query()->firstOrFail();
        $response->assertRedirect(route('quizzes.edit', $quiz));

        $this->assertCount(2, $quiz->tags);
        $this->assertCount(3, $quiz->questions);
        $this->assertCount(2, $quiz->questions[0]->options);
        $this->assertCount(2, $quiz->questions[2]->clues);
    }

    public function test_dynamic_limit_from_system_settings_is_enforced(): void
    {
        app(SystemSettingsService::class)->updateMany(['max_questions_per_quiz' => 1]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/quizzes', [
            'title' => 'Demasiadas preguntas',
            'status' => 'draft',
            'visibility' => 'private',
            'default_time' => 20,
            'default_clue_time' => 10,
            'questions' => [
                ['type' => 'text', 'prompt' => 'P1'],
                ['type' => 'text', 'prompt' => 'P2'],
            ],
        ]);

        $response->assertSessionHasErrors('questions');
    }

    public function test_duplicating_public_quiz_copies_local_media_physically(): void
    {
        Storage::fake('local');

        $author = User::factory()->create();
        $otherUser = User::factory()->create();

        $quiz = Quiz::query()->create([
            'user_id' => $author->id,
            'title' => 'Quiz Público',
            'status' => 'published',
            'visibility' => 'public',
            'default_time' => 20,
            'default_clue_time' => 10,
        ]);

        $sourcePath = "quiz-media/{$quiz->id}/sample.png";
        Storage::disk('local')->put($sourcePath, 'fake-png-content');

        $quiz->questions()->create([
            'order' => 0,
            'type' => 'text',
            'prompt' => '¿Qué es?',
            'media_type' => 'image',
            'media_path' => $sourcePath,
        ]);

        $response = $this->actingAs($otherUser)->post("/quizzes/{$quiz->id}/duplicate");
        $copy = Quiz::query()->where('user_id', $otherUser->id)->firstOrFail();

        $response->assertRedirect(route('quizzes.edit', $copy));
        $this->assertSame('draft', $copy->status);
        $this->assertSame('private', $copy->visibility);

        $copiedPath = $copy->questions()->firstOrFail()->media_path;
        $this->assertNotSame($sourcePath, $copiedPath);
        Storage::disk('local')->assertExists($copiedPath);
    }

    public function test_user_can_upload_cover_and_clue_media_before_saving_new_quiz(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $coverUpload = UploadedFile::fake()->createWithContent('cover.png', $tinyPng);
        $clueUpload = UploadedFile::fake()->createWithContent('clue.png', $tinyPng);

        $coverRes = $this->actingAs($user)
            ->postJson('/quizzes/media/upload', ['file' => $coverUpload, 'images_only' => true])
            ->assertOk();

        $clueRes = $this->actingAs($user)
            ->postJson('/quizzes/media/upload', ['file' => $clueUpload])
            ->assertOk();

        $tempCoverPath = $coverRes->json('media_path');
        $tempCluePath = $clueRes->json('media_path');

        Storage::disk('local')->assertExists($tempCoverPath);
        Storage::disk('local')->assertExists($tempCluePath);

        $this->actingAs($user)->post('/quizzes', [
            'title' => 'Quiz con Portada y Pista',
            'cover_image_path' => $tempCoverPath,
            'status' => 'published',
            'visibility' => 'private',
            'default_time' => 20,
            'default_clue_time' => 10,
            'questions' => [
                [
                    'type' => 'clues',
                    'prompt' => '¿Qué película es?',
                    'clues_mode' => 'locked',
                    'clues' => [
                        [
                            'text' => 'Pista visual',
                            'media_type' => 'image',
                            'media_path' => $tempCluePath,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect();

        $quiz = Quiz::query()->where('title', 'Quiz con Portada y Pista')->firstOrFail();
        $this->assertStringStartsWith("quiz-media/{$quiz->id}/", (string) $quiz->cover_image_path);
        Storage::disk('local')->assertExists((string) $quiz->cover_image_path);

        $adoptedCluePath = $quiz->questions()->firstOrFail()->clues()->firstOrFail()->media_path;
        $this->assertStringStartsWith("quiz-media/{$quiz->id}/", (string) $adoptedCluePath);
        Storage::disk('local')->assertExists((string) $adoptedCluePath);

        // Saving a second time even if the client still sends the old temp path must NOT wipe out images
        $this->actingAs($user)->put("/quizzes/{$quiz->id}", [
            'title' => 'Quiz con Portada y Pista v2',
            'cover_image_path' => $tempCoverPath,
            'status' => 'published',
            'visibility' => 'private',
            'default_time' => 20,
            'default_clue_time' => 10,
            'questions' => [
                [
                    'type' => 'clues',
                    'prompt' => '¿Qué película es?',
                    'clues_mode' => 'locked',
                    'clues' => [
                        [
                            'text' => 'Pista visual',
                            'media_type' => 'image',
                            'media_path' => $tempCluePath,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect();

        $quiz->refresh();
        $this->assertStringStartsWith("quiz-media/{$quiz->id}/", (string) $quiz->cover_image_path);
        Storage::disk('local')->assertExists((string) $quiz->cover_image_path);
        $this->assertStringStartsWith("quiz-media/{$quiz->id}/", (string) $quiz->questions()->firstOrFail()->clues()->firstOrFail()->media_path);
    }
}

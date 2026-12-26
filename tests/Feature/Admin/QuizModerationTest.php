<?php

namespace Tests\Feature\Admin;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_unpublish_and_delete_public_quiz(): void
    {
        $creator = User::factory()->create();
        $admin = User::factory()->superadmin()->create();

        $quiz = Quiz::query()->create([
            'user_id' => $creator->id,
            'title' => 'Quiz Público Reportado',
            'status' => 'published',
            'visibility' => 'public',
            'default_time' => 20,
            'default_clue_time' => 10,
        ]);

        // Creator cannot access moderation
        $this->actingAs($creator)->get('/admin/moderation')->assertForbidden();

        // Superadmin can unpublish
        $this->actingAs($admin)->post("/admin/moderation/{$quiz->id}/unpublish")->assertRedirect();
        $quiz->refresh();
        $this->assertSame('draft', $quiz->status);
        $this->assertSame('private', $quiz->visibility);

        // Superadmin can delete
        $this->actingAs($admin)->delete("/admin/moderation/{$quiz->id}")->assertRedirect();
        $this->assertDatabaseMissing('quizzes', ['id' => $quiz->id]);
    }
}

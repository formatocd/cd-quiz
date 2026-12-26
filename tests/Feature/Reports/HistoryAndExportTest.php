<?php

namespace Tests\Feature\Reports;

use App\Models\GameSession;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistoryAndExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_finished_session_analytics_survive_quiz_deletion_and_export_csv_and_xlsx(): void
    {
        $host = User::factory()->create();
        $otherUser = User::factory()->create();

        $quiz = Quiz::query()->create([
            'user_id' => $host->id,
            'title' => 'Quiz Histórico',
            'status' => 'published',
            'visibility' => 'private',
            'default_time' => 20,
            'default_clue_time' => 10,
        ]);

        $q1 = $quiz->questions()->create([
            'order' => 0,
            'type' => 'choice',
            'prompt' => '¿2+2?',
            'time_limit' => 20,
        ]);
        $optA = $q1->options()->create(['label' => 'A', 'text' => '4', 'is_correct' => true]);
        $q1->options()->create(['label' => 'B', 'text' => '5', 'is_correct' => false]);

        // Launch, join, play, finish
        $launch = $this->actingAs($host)->postJson('/api/host/sessions', [
            'quiz_id' => $quiz->id,
            'screen_mode' => 'dual',
            'offline_mode' => false,
        ])->assertCreated();

        $pin = $launch->json('pin');
        $join = $this->postJson('/api/sessions/join', ['pin' => $pin, 'nickname' => 'Elena'])->assertCreated();
        $token = $join->json('reconnect_token');

        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'start'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'activate_question'])->assertOk();
        $this->withHeader('X-Player-Token', $token)
            ->postJson("/api/sessions/{$pin}/answer", ['selected_option_ids' => [$optA->id]])
            ->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'finish'])->assertOk();

        $session = GameSession::query()->where('pin', $pin)->firstOrFail();

        // Delete original quiz to prove immutable session snapshot preserves history
        $quiz->delete();

        // Other user gets 403
        $this->actingAs($otherUser)->get("/history/{$session->id}")->assertForbidden();

        // Host can view history & analytics
        $this->actingAs($host)->get('/history')->assertOk();
        $this->actingAs($host)->get("/history/{$session->id}")->assertOk();

        // Export CSV
        $csvRes = $this->actingAs($host)->get("/history/{$session->id}/export?format=csv");
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));

        // Export XLSX
        $xlsxRes = $this->actingAs($host)->get("/history/{$session->id}/export?format=xlsx");
        $xlsxRes->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsxRes->headers->get('Content-Type'));
    }
}

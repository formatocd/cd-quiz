<?php

namespace Tests\Feature\GameSession;

use App\Models\GameSession;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameSessionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_mode_rejects_quiz_with_only_youtube_questions(): void
    {
        $host = User::factory()->create();
        $quiz = Quiz::query()->create([
            'user_id' => $host->id,
            'title' => 'Solo YouTube',
            'status' => 'published',
            'visibility' => 'private',
            'default_time' => 20,
            'default_clue_time' => 10,
        ]);

        $quiz->questions()->create([
            'order' => 0,
            'type' => 'text',
            'prompt' => '¿Canción?',
            'media_type' => 'youtube',
            'media_path' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $this->actingAs($host)
            ->postJson('/api/host/sessions', [
                'quiz_id' => $quiz->id,
                'screen_mode' => 'dual',
                'offline_mode' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('offline_mode');
    }

    public function test_full_realtime_flow_dual_versioning_scoring_evaluation_and_ban(): void
    {
        $host = User::factory()->create();
        $quiz = Quiz::query()->create([
            'user_id' => $host->id,
            'title' => 'Gran Quiz',
            'status' => 'published',
            'visibility' => 'private',
            'default_time' => 20,
            'default_clue_time' => 10,
            'show_question_on_mobile' => false,
            'streak_enabled' => true,
        ]);

        // Q1: Choice (multi-select)
        $q1 = $quiz->questions()->create([
            'order' => 0,
            'type' => 'choice',
            'prompt' => 'Elige los números primos',
            'time_limit' => 20,
        ]);
        $optA = $q1->options()->create(['label' => 'A', 'text' => '2', 'is_correct' => true]);
        $optB = $q1->options()->create(['label' => 'B', 'text' => '3', 'is_correct' => true]);
        $optC = $q1->options()->create(['label' => 'C', 'text' => '4', 'is_correct' => false]);

        // Q2: Text (hybrid auto + manual grouped)
        $quiz->questions()->create([
            'order' => 1,
            'type' => 'text',
            'prompt' => 'Película de 1999 con Neo',
            'time_limit' => 20,
            'auto_eval_enabled' => true,
            'accepted_answers' => ['Matrix'],
        ]);

        // 1. Launch session
        $launch = $this->actingAs($host)->postJson('/api/host/sessions', [
            'quiz_id' => $quiz->id,
            'screen_mode' => 'dual',
            'offline_mode' => false,
            'randomize_questions' => false,
        ])->assertCreated();

        $pin = $launch->json('pin');
        $stageToken = $launch->json('stage_token');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $pin);

        // 2. Two players join; duplicate nickname rejected
        $p1Join = $this->postJson('/api/sessions/join', ['pin' => $pin, 'nickname' => 'Ana'])->assertCreated();
        $p1Token = $p1Join->json('reconnect_token');
        $p1Id = $p1Join->json('state.me.player_id');

        $this->postJson('/api/sessions/join', ['pin' => $pin, 'nickname' => '  ánA '])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nickname');

        $p2Join = $this->postJson('/api/sessions/join', ['pin' => $pin, 'nickname' => 'Luis'])->assertCreated();
        $p2Token = $p2Join->json('reconnect_token');
        $p2Id = $p2Join->json('state.me.player_id');

        // 3. Start game -> locks lobby and enters 3s QUESTION_INTRO -> activate_question -> QUESTION_ACTIVE
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'start'])
            ->assertOk()
            ->assertJsonPath('phase', 'QUESTION_INTRO');

        $this->postJson('/api/sessions/join', ['pin' => $pin, 'nickname' => 'Tarde'])
            ->assertStatus(422);

        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'activate_question'])
            ->assertOk()
            ->assertJsonPath('phase', 'QUESTION_ACTIVE');

        // 4. Verify player payload has NO option text and NO prompt (show_question_on_mobile=false)
        $p1State = $this->withHeader('X-Player-Token', $p1Token)
            ->getJson("/api/sessions/{$pin}/state?role=player")
            ->assertOk();

        $p1State->assertJsonPath('question.prompt', null);
        $p1State->assertJsonPath('question.choice_config.requires_submit', true);
        $this->assertArrayNotHasKey('text', $p1State->json('question.choice_config.options.0'));

        $p2InitialPhaseVersion = $p1State->json('version');

        // 5. P1 answers Q1 correctly -> increments live_version ONLY; P2 polling gets 204 No Content!
        $this->withHeader('X-Player-Token', $p1Token)
            ->postJson("/api/sessions/{$pin}/answer", [
                'selected_option_ids' => [$optA->id, $optB->id],
            ])
            ->assertOk()
            ->assertJsonPath('me.has_answered', true);

        $this->withHeader('X-Player-Token', $p2Token)
            ->get("/api/sessions/{$pin}/state?role=player&v={$p2InitialPhaseVersion}")
            ->assertNoContent();

        // Stage sees answered_count = 1
        $this->withHeader('X-Stage-Token', $stageToken)
            ->getJson("/api/sessions/{$pin}/state?role=stage")
            ->assertOk()
            ->assertJsonPath('answered_count', 1);

        // 6. P2 answers partially (only A) -> all players answered -> auto-closes to QUESTION_RESULTS
        $this->withHeader('X-Player-Token', $p2Token)
            ->postJson("/api/sessions/{$pin}/answer", [
                'selected_option_ids' => [$optA->id],
            ])
            ->assertOk()
            ->assertJsonPath('phase', 'QUESTION_RESULTS')
            ->assertJsonPath('me.last_question_outcome.is_correct', false)
            ->assertJsonPath('me.last_question_outcome.points_total', 0);

        $p1Results = $this->withHeader('X-Player-Token', $p1Token)
            ->getJson("/api/sessions/{$pin}/state?role=player")
            ->assertOk();
        $p1Results->assertJsonPath('me.last_question_outcome.is_correct', true);
        $this->assertGreaterThanOrEqual(500, $p1Results->json('me.last_question_outcome.points_base'));

        // 7. Leaderboard -> Next question (Q2: text) -> QUESTION_INTRO -> QUESTION_ACTIVE
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'show_leaderboard'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'next_question'])
            ->assertOk()
            ->assertJsonPath('phase', 'QUESTION_INTRO');
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'activate_question'])
            ->assertOk()
            ->assertJsonPath('phase', 'QUESTION_ACTIVE');

        // P1 answers "Mátrix" (auto-approved), P2 answers "Matris" (pending manual) -> auto-closes to EVALUATING
        $this->withHeader('X-Player-Token', $p1Token)
            ->postJson("/api/sessions/{$pin}/answer", ['text_answer' => 'Mátrix'])
            ->assertOk();

        $this->withHeader('X-Player-Token', $p2Token)
            ->postJson("/api/sessions/{$pin}/answer", ['text_answer' => 'Matris'])
            ->assertOk()
            ->assertJsonPath('phase', 'EVALUATING');

        // Stage immediately shows solution (accepted_answers) during EVALUATING
        $this->withHeader('X-Stage-Token', $stageToken)
            ->getJson("/api/sessions/{$pin}/state?role=stage")
            ->assertOk()
            ->assertJsonPath('solution.accepted_answers.0', 'Matrix');

        // Confirming evaluation while pending fails
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'confirm_evaluation'])
            ->assertStatus(422);

        // Host approves P2's typo group
        $hostEval = $this->actingAs($host)->getJson("/api/sessions/{$pin}/state?role=host")->assertOk();
        $pendingGroup = collect($hostEval->json('evaluation.groups'))->firstWhere('normalized_text', 'matris');
        $this->assertNotNull($pendingGroup);

        $this->actingAs($host)->patchJson("/api/host/sessions/{$pin}/evaluate", [
            'answer_ids' => $pendingGroup['answer_ids'],
            'is_correct' => true,
        ])->assertOk()->assertJsonPath('evaluation.pending_count', 0);

        // Confirm evaluation -> directly to provisional LEADERBOARD (P1 gets streak bonus +50!)
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'confirm_evaluation'])
            ->assertOk()
            ->assertJsonPath('phase', 'LEADERBOARD');

        $p1AfterQ2 = $this->withHeader('X-Player-Token', $p1Token)
            ->getJson("/api/sessions/{$pin}/state?role=player")
            ->assertOk();
        $p1AfterQ2->assertJsonPath('me.streak', 2);
        $p1AfterQ2->assertJsonPath('me.last_question_outcome.points_streak', 50);

        // 8. Ban P2 -> P2 gets is_banned=true on poll and 403 on reconnect
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/players/{$p2Id}/ban")->assertOk();

        $this->withHeader('X-Player-Token', $p2Token)
            ->getJson("/api/sessions/{$pin}/state?role=player")
            ->assertOk()
            ->assertJsonPath('me.is_banned', true);

        $this->withHeader('X-Player-Token', $p2Token)
            ->postJson("/api/sessions/{$pin}/reconnect")
            ->assertForbidden();

        // 9. Podium -> Finish
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'show_podium'])
            ->assertOk()
            ->assertJsonPath('phase', 'PODIUM');

        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'finish'])
            ->assertOk()
            ->assertJsonPath('phase', 'FINISHED');
    }

    public function test_single_screen_mode_hides_evaluation_during_active_question_and_lazy_timer_expires(): void
    {
        $host = User::factory()->create();
        $quiz = Quiz::query()->create([
            'user_id' => $host->id,
            'title' => 'Single Screen',
            'status' => 'published',
            'visibility' => 'private',
            'default_time' => 10,
            'default_clue_time' => 10,
        ]);

        $quiz->questions()->create([
            'order' => 0,
            'type' => 'text',
            'prompt' => '¿Año?',
            'time_limit' => 10,
        ]);

        $launch = $this->actingAs($host)->postJson('/api/host/sessions', [
            'quiz_id' => $quiz->id,
            'screen_mode' => 'single',
            'offline_mode' => false,
        ])->assertCreated();

        $pin = $launch->json('pin');
        $this->postJson('/api/sessions/join', ['pin' => $pin, 'nickname' => 'Jugador1'])->assertCreated();

        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'start'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'activate_question'])->assertOk();

        // Anti-spoiler check in single mode
        $this->actingAs($host)
            ->getJson("/api/sessions/{$pin}/state?role=single")
            ->assertOk()
            ->assertJsonPath('evaluation.visible', false)
            ->assertJsonPath('evaluation.groups', []);

        // Simulate expired timer -> lazy server-side transition on poll
        $session = GameSession::query()->where('pin', $pin)->firstOrFail();
        $session->forceFill(['phase_started_at' => now()->subSeconds(30)])->save();
        // Force cache meta to stale timestamp as well by calling state endpoint directly without version
        app(\App\Domain\Realtime\RealtimeManager::class)->driver()->publish($session->fresh(['questions', 'players']), true);

        $this->actingAs($host)
            ->getJson("/api/sessions/{$pin}/state?role=single")
            ->assertOk()
            ->assertJsonPath('phase', 'EVALUATING')
            ->assertJsonPath('evaluation.visible', true);
    }

    public function test_random_question_subset_restart_to_lobby_and_nickname_editing(): void
    {
        $host = User::factory()->create();
        $quiz = Quiz::query()->create([
            'user_id' => $host->id,
            'title' => 'Banco Grande',
            'status' => 'published',
            'visibility' => 'private',
            'default_time' => 15,
            'default_clue_time' => 10,
        ]);

        // Create 4 questions, play a random subset of 2
        for ($i = 1; $i <= 4; $i++) {
            $q = $quiz->questions()->create([
                'order' => $i - 1,
                'type' => 'choice',
                'prompt' => "Pregunta {$i}",
                'time_limit' => 15,
            ]);
            $q->options()->create(['label' => 'A', 'text' => 'Sí', 'is_correct' => true]);
            $q->options()->create(['label' => 'B', 'text' => 'No', 'is_correct' => false]);
        }

        $launch = $this->actingAs($host)->postJson('/api/host/sessions', [
            'quiz_id' => $quiz->id,
            'screen_mode' => 'dual',
            'offline_mode' => false,
            'question_count' => 2,
            'randomize_questions' => true,
        ])->assertCreated();

        $pin = $launch->json('pin');
        $firstSession = GameSession::query()->where('pin', $pin)->firstOrFail();
        $this->assertCount(2, $firstSession->questions);
        $firstRoundQuestionIds = $firstSession->questions->pluck('original_question_id')->sort()->values()->all();

        // Player joins with typo and fixes it in LOBBY
        $join = $this->postJson('/api/sessions/join', ['pin' => $pin, 'nickname' => 'Pene'])->assertCreated();
        $token = $join->json('reconnect_token');
        $playerId = $join->json('state.me.player_id');

        $this->withHeader('X-Player-Token', $token)
            ->patchJson("/api/sessions/{$pin}/nickname", ['nickname' => 'Pepe'])
            ->assertOk()
            ->assertJsonPath('me.nickname', 'Pepe');

        // Play both questions to PODIUM
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'start'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'activate_question'])->assertOk();

        // Host can also rename during active game
        $this->actingAs($host)
            ->patchJson("/api/host/sessions/{$pin}/players/{$playerId}/nickname", ['nickname' => 'José'])
            ->assertOk();

        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'close_question'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'show_leaderboard'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'next_question'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'activate_question'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'close_question'])->assertOk();
        $this->actingAs($host)->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'show_podium'])->assertOk();

        // Restart to LOBBY from PODIUM -> archives round 1, opens round 2 with same PIN, same player token, and the 2 unplayed questions!
        $this->actingAs($host)
            ->postJson("/api/host/sessions/{$pin}/transition", ['action' => 'restart_to_lobby'])
            ->assertOk()
            ->assertJsonPath('phase', 'LOBBY');

        $firstSession->refresh();
        $this->assertSame('finished', $firstSession->status);

        $secondSession = GameSession::query()->where('pin', $pin)->where('status', 'lobby')->firstOrFail();
        $this->assertNotSame($firstSession->id, $secondSession->id);
        $secondRoundQuestionIds = $secondSession->questions->pluck('original_question_id')->sort()->values()->all();
        $this->assertEmpty(array_intersect($firstRoundQuestionIds, $secondRoundQuestionIds));

        // Player automatically lands back in LOBBY with same token and score=0 without doing anything
        $this->withHeader('X-Player-Token', $token)
            ->getJson("/api/sessions/{$pin}/state?role=player")
            ->assertOk()
            ->assertJsonPath('phase', 'LOBBY')
            ->assertJsonPath('me.nickname', 'José')
            ->assertJsonPath('me.score', 0);
    }
}

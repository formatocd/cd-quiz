<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_cannot_access_admin_settings(): void
    {
        $creator = User::factory()->create();

        $this->actingAs($creator)->get('/admin/settings')->assertForbidden();
    }

    public function test_superadmin_can_update_global_limits(): void
    {
        $admin = User::factory()->superadmin()->create();

        $this->actingAs($admin)
            ->put('/admin/settings', [
                'max_questions_per_quiz' => 80,
                'max_clues_per_question' => 8,
                'max_prompt_length' => 600,
                'max_option_length' => 250,
                'max_answer_length' => 200,
                'max_media_size_kb' => 20480,
                'allowed_media_mimes' => ['image/jpeg', 'image/png', 'audio/mpeg'],
                'max_players_per_session' => 100,
                'polling_interval_ms' => 1000,
                'grace_margin_ms' => 400,
            ])
            ->assertRedirect();

        $service = app(SystemSettingsService::class);
        $this->assertSame(80, $service->getInt('max_questions_per_quiz'));
        $this->assertSame(100, $service->getInt('max_players_per_session'));
        $this->assertSame(['image/jpeg', 'image/png', 'audio/mpeg'], $service->get('allowed_media_mimes'));
    }
}

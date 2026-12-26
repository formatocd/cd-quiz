<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_cannot_access_admin_users(): void
    {
        $creator = User::factory()->create();

        $this->actingAs($creator)->get('/admin/users')->assertForbidden();
    }

    public function test_superadmin_can_create_deactivate_reset_password_and_delete_users(): void
    {
        $admin = User::factory()->superadmin()->create();

        $this->actingAs($admin)
            ->post('/admin/users', [
                'name' => 'Nuevo Host',
                'email' => 'host@cdquiz.test',
                'password' => 'Password123!',
                'role' => 'creator',
                'locale' => 'es',
            ])
            ->assertRedirect();

        $host = User::query()->where('email', 'host@cdquiz.test')->firstOrFail();
        $this->assertSame('creator', $host->role);

        // Manual password reset (RF-03 / RF-30)
        $this->actingAs($admin)
            ->post("/admin/users/{$host->id}/reset-password", [
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ])
            ->assertRedirect();

        $host->refresh();
        $this->assertTrue(Hash::check('NewPassword456!', $host->password));

        // Deactivate user
        $this->actingAs($admin)
            ->patch("/admin/users/{$host->id}", ['is_active' => false])
            ->assertRedirect();

        $host->refresh();
        $this->assertFalse($host->is_active);

        // Delete user
        $this->actingAs($admin)
            ->delete("/admin/users/{$host->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $host->id]);
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsernameLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_log_in_with_username_or_email(): void
    {
        $user = User::factory()->create([
            'username' => 'carlos_quiz',
            'email' => 'carlos@cdquiz.test',
            'password' => Hash::make('Secret123!'),
        ]);

        // Login with username (case-insensitive)
        $this->post('/login', [
            'email' => 'CARLOS_QUIZ',
            'password' => 'Secret123!',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->assertGuest();

        // Login with email
        $this->post('/login', [
            'email' => 'carlos@cdquiz.test',
            'password' => 'Secret123!',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_can_register_with_custom_username(): void
    {
        $this->post('/register', [
            'name' => 'Ana Pérez',
            'username' => 'ana_perez',
            'email' => 'ana@cdquiz.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('users', [
            'username' => 'ana_perez',
            'email' => 'ana@cdquiz.test',
        ]);
    }
}

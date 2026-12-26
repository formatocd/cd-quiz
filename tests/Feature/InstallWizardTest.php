<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallWizardTest extends TestCase
{
    use RefreshDatabase;

    private string $tempLockPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempLockPath = storage_path('app/.installed.test_'.uniqid());
        config()->set('cdquiz.install_lock_path', $this->tempLockPath);
        config()->set('cdquiz.enforce_install_lock_in_tests', true);
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempLockPath)) {
            @unlink($this->tempLockPath);
        }

        parent::tearDown();
    }

    public function test_uninstalled_app_redirects_to_install_wizard(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('install.index'));
    }

    public function test_install_wizard_page_loads_when_uninstalled(): void
    {
        $response = $this->get('/install');

        $response->assertOk();
    }

    public function test_install_wizard_creates_superadmin_seeds_settings_and_locks_installer(): void
    {
        $sqliteFile = storage_path('app/test_install_'.uniqid().'.sqlite');

        try {
            $response = $this->post('/install/complete', [
                'app_name' => 'CD Quiz Test',
                'app_url' => 'http://localhost',
                'app_locale' => 'es',
                'db_connection' => 'sqlite',
                'db_database' => $sqliteFile,
                'realtime_driver' => 'polling',
                'smtp_enabled' => false,
                'admin_name' => 'Admin Principal',
                'admin_email' => 'admin@cdquiz.test',
                'admin_password' => 'SuperSecret123!',
                'admin_password_confirmation' => 'SuperSecret123!',
            ]);

            $response->assertRedirect(route('login'));
            $this->assertFileExists($this->tempLockPath);

            $admin = User::query()->where('email', 'admin@cdquiz.test')->first();
            $this->assertNotNull($admin);
            $this->assertTrue($admin->isSuperAdmin());
            $this->assertTrue($admin->is_active);
            $this->assertGreaterThan(0, SystemSetting::query()->count());

            // Once installed, /install must return 404
            $this->get('/install')->assertNotFound();
        } finally {
            if (is_file($sqliteFile)) {
                @unlink($sqliteFile);
            }
        }
    }
}

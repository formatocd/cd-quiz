<?php

namespace App\Domain\Install\Services;

use App\Domain\Admin\Enums\UserRole;
use App\Domain\Admin\Services\SystemSettingsService;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PDO;
use RuntimeException;
use Throwable;

class InstallService
{
    public function __construct(
        private readonly EnvironmentWriter $envWriter,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function isInstalled(): bool
    {
        return is_file(config('cdquiz.install_lock_path', storage_path('app/.installed')));
    }

    /**
     * @param  array<string, mixed>  $dbConfig
     * @return array{ok: bool, message: string}
     */
    public function testDatabaseConnection(array $dbConfig): array
    {
        $driver = (string) ($dbConfig['db_connection'] ?? 'mysql');

        try {
            if ($driver === 'sqlite') {
                $path = $this->resolveSqlitePath($dbConfig['db_database'] ?? null);
                $dir = dirname($path);

                if (! is_dir($dir) || ! is_writable($dir)) {
                    return ['ok' => false, 'message' => "El directorio {$dir} no tiene permisos de escritura."];
                }

                if (! file_exists($path)) {
                    touch($path);
                }

                new PDO("sqlite:{$path}");

                return ['ok' => true, 'message' => 'Conexión SQLite verificada correctamente.'];
            }

            $host = (string) ($dbConfig['db_host'] ?? '127.0.0.1');
            $port = (string) ($dbConfig['db_port'] ?? ($driver === 'pgsql' ? '5432' : '3306'));
            $database = (string) ($dbConfig['db_database'] ?? '');
            $username = (string) ($dbConfig['db_username'] ?? '');
            $password = (string) ($dbConfig['db_password'] ?? '');

            $dsn = match ($driver) {
                'mysql', 'mariadb' => "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
                'pgsql' => "pgsql:host={$host};port={$port};dbname={$database}",
                default => throw new RuntimeException("Motor de base de datos no soportado: {$driver}"),
            };

            new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);

            return ['ok' => true, 'message' => 'Conexión a la base de datos verificada correctamente.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function complete(array $data): void
    {
        $test = $this->testDatabaseConnection($data);
        if (! $test['ok']) {
            throw new RuntimeException($test['message']);
        }

        $driver = (string) $data['db_connection'];
        $dbDatabase = $driver === 'sqlite'
            ? $this->resolveSqlitePath($data['db_database'] ?? null)
            : (string) $data['db_database'];

        $envValues = [
            'APP_NAME' => (string) ($data['app_name'] ?? 'CD Quiz'),
            'APP_URL' => (string) ($data['app_url'] ?? config('app.url')),
            'APP_LOCALE' => (string) ($data['app_locale'] ?? 'es'),
            'DB_CONNECTION' => $driver,
            'DB_DATABASE' => $dbDatabase,
            'SESSION_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
            'REALTIME_DRIVER' => (string) ($data['realtime_driver'] ?? 'polling'),
            'CDQUIZ_SMTP_ENABLED' => (bool) ($data['smtp_enabled'] ?? false),
        ];

        if ($driver !== 'sqlite') {
            $envValues['DB_HOST'] = (string) ($data['db_host'] ?? '127.0.0.1');
            $envValues['DB_PORT'] = (string) ($data['db_port'] ?? ($driver === 'pgsql' ? '5432' : '3306'));
            $envValues['DB_USERNAME'] = (string) ($data['db_username'] ?? '');
            $envValues['DB_PASSWORD'] = (string) ($data['db_password'] ?? '');
        }

        if (! empty($data['smtp_enabled'])) {
            $envValues['MAIL_MAILER'] = 'smtp';
            $envValues['MAIL_HOST'] = (string) ($data['mail_host'] ?? '');
            $envValues['MAIL_PORT'] = (string) ($data['mail_port'] ?? '587');
            $envValues['MAIL_USERNAME'] = (string) ($data['mail_username'] ?? '');
            $envValues['MAIL_PASSWORD'] = (string) ($data['mail_password'] ?? '');
            $envValues['MAIL_FROM_ADDRESS'] = (string) ($data['mail_from_address'] ?? '');
        } else {
            $envValues['MAIL_MAILER'] = 'log';
        }

        if (! app()->runningUnitTests()) {
            $this->applyRuntimeDatabaseConfig($driver, $dbDatabase, $data);
        }

        Artisan::call('migrate', ['--force' => true]);

        $this->settingsService->seedDefaults();

        $adminUsername = filled($data['admin_username'] ?? null)
            ? strtolower(trim((string) $data['admin_username']))
            : User::generateUniqueUsername(explode('@', (string) $data['admin_email'])[0]);

        User::query()->updateOrCreate(
            ['email' => (string) $data['admin_email']],
            [
                'name' => (string) $data['admin_name'],
                'username' => $adminUsername,
                'password' => Hash::make((string) $data['admin_password']),
                'role' => UserRole::SuperAdmin->value,
                'locale' => (string) ($data['app_locale'] ?? 'es'),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $lockPath = config('cdquiz.install_lock_path', storage_path('app/.installed'));
        file_put_contents($lockPath, json_encode([
            'installed_at' => now()->toIso8601String(),
            'version' => '1.0.0',
        ], JSON_PRETTY_PRINT));

        // Write .env last so `php artisan serve`'s .env file watcher never interrupts migrations or user creation
        if (! app()->runningUnitTests()) {
            $this->envWriter->write($envValues);

            if (blank(config('app.key'))) {
                Artisan::call('key:generate', ['--force' => true]);
            }
        }
    }

    private function resolveSqlitePath(?string $raw): string
    {
        if (blank($raw)) {
            $resolved = database_path('database.sqlite');
        } else {
            $resolved = str_starts_with($raw, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $raw) === 1
                ? $raw
                : base_path($raw);
        }

        // Normalize to forward slashes so .env never contains unescaped Windows backslashes
        return str_replace('\\', '/', $resolved);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyRuntimeDatabaseConfig(string $driver, string $dbDatabase, array $data): void
    {
        Config::set('database.default', $driver);
        Config::set("database.connections.{$driver}.database", $dbDatabase);

        if ($driver !== 'sqlite') {
            Config::set("database.connections.{$driver}.host", $data['db_host'] ?? '127.0.0.1');
            Config::set("database.connections.{$driver}.port", $data['db_port'] ?? ($driver === 'pgsql' ? '5432' : '3306'));
            Config::set("database.connections.{$driver}.username", $data['db_username'] ?? '');
            Config::set("database.connections.{$driver}.password", $data['db_password'] ?? '');
        }

        DB::purge($driver);
        DB::reconnect($driver);
    }
}

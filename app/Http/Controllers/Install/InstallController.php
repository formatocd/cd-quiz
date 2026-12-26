<?php

namespace App\Http\Controllers\Install;

use App\Domain\Install\Services\InstallService;
use App\Domain\Install\Services\RequirementsChecker;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class InstallController extends Controller
{
    public function __construct(
        private readonly RequirementsChecker $requirementsChecker,
        private readonly InstallService $installService,
    ) {}

    public function index(): Response
    {
        $defaultConnection = config('database.default', 'mysql');
        $defaultDatabase = $defaultConnection === 'sqlite'
            ? 'database/database.sqlite'
            : config("database.connections.{$defaultConnection}.database", 'cd_quiz');

        return Inertia::render('install/index', [
            'requirements' => $this->requirementsChecker->check(),
            'defaults' => [
                'app_name' => config('app.name', 'CD Quiz'),
                'app_url' => request()->getSchemeAndHttpHost(),
                'app_locale' => app()->getLocale(),
                'db_connection' => $defaultConnection,
                'db_host' => config('database.connections.mysql.host', '127.0.0.1'),
                'db_port' => (string) config('database.connections.mysql.port', '3306'),
                'db_database' => $defaultDatabase,
                'db_username' => config('database.connections.mysql.username', 'root'),
                'realtime_driver' => config('cdquiz.realtime_driver', 'polling'),
            ],
        ]);
    }

    public function testDatabase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'db_connection' => ['required', 'string', Rule::in(['mysql', 'mariadb', 'pgsql', 'sqlite'])],
            'db_host' => ['nullable', 'string', 'max:255'],
            'db_port' => ['nullable', 'string', 'max:10'],
            'db_database' => ['nullable', 'string', 'max:255'],
            'db_username' => ['nullable', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->installService->testDatabaseConnection($validated);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function complete(Request $request): RedirectResponse
    {
        $supportedLocales = array_keys(config('cdquiz.supported_locales', ['es' => 'Español']));

        $validated = $request->validate([
            'app_name' => ['required', 'string', 'max:100'],
            'app_url' => ['required', 'url', 'max:255'],
            'app_locale' => ['required', 'string', Rule::in($supportedLocales)],
            'db_connection' => ['required', 'string', Rule::in(['mysql', 'mariadb', 'pgsql', 'sqlite'])],
            'db_host' => ['required_unless:db_connection,sqlite', 'nullable', 'string', 'max:255'],
            'db_port' => ['required_unless:db_connection,sqlite', 'nullable', 'string', 'max:10'],
            'db_database' => ['nullable', 'string', 'max:255'],
            'db_username' => ['required_unless:db_connection,sqlite', 'nullable', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'realtime_driver' => ['required', 'string', Rule::in(['polling', 'reverb', 'pusher'])],
            'smtp_enabled' => ['boolean'],
            'mail_host' => ['required_if:smtp_enabled,true', 'nullable', 'string', 'max:255'],
            'mail_port' => ['required_if:smtp_enabled,true', 'nullable', 'string', 'max:10'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['required_if:smtp_enabled,true', 'nullable', 'email', 'max:255'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_username' => ['nullable', 'string', 'alpha_dash', 'min:3', 'max:50'],
            'admin_email' => ['required', 'string', 'email', 'max:255'],
            'admin_password' => ['required', 'confirmed', Password::defaults()],
        ]);

        try {
            $this->installService->complete($validated);
        } catch (Throwable $e) {
            return back()->withErrors(['install' => $e->getMessage()])->withInput();
        }

        return redirect()->route('login')->with('success', 'CD Quiz instalado correctamente. Inicia sesión con tu cuenta de Superadministrador.');
    }
}

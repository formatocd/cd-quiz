<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $locale = app()->getLocale();
        $isInstalled = is_file(config('cdquiz.install_lock_path', storage_path('app/.installed'))) || app()->runningUnitTests();
        $user = ($isInstalled && ! $request->is('install') && ! $request->is('install/*')) ? $request->user() : null;

        return [
            ...parent::share($request),
            'name' => config('app.name', 'CD Quiz'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $user,
            ],
            'locale' => $locale,
            'supported_locales' => config('cdquiz.supported_locales', []),
            'translations' => $this->loadTranslations($locale),
            'realtime' => [
                'driver' => config('cdquiz.realtime_driver', 'polling'),
                'polling_interval_ms' => config('cdquiz.polling_interval_ms', 1200),
            ],
            'features' => [
                'smtp_enabled' => (bool) config('cdquiz.smtp_enabled', false),
                'oauth_google' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
                'oauth_github' => filled(config('services.github.client_id')) && filled(config('services.github.client_secret')),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function loadTranslations(string $locale): array
    {
        $path = lang_path("{$locale}.json");

        if (! is_file($path)) {
            $path = lang_path('es.json');
        }

        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}

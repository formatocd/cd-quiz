<?php

namespace App\Http\Middleware;

use App\Domain\Install\Services\InstallService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppInstalled
{
    public function __construct(
        private readonly InstallService $installService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (app()->runningUnitTests() && ! config('cdquiz.enforce_install_lock_in_tests', false)) {
            return $next($request);
        }

        if (! config('cdquiz.enforce_install_lock', true)) {
            return $next($request);
        }

        $isInstallRoute = $request->is('install') || $request->is('install/*');
        $isLocaleRoute = $request->is('locale');
        $installed = $this->installService->isInstalled();

        if (! $installed && ! $isInstallRoute && ! $isLocaleRoute) {
            return redirect()->route('install.index');
        }

        if ($installed && $isInstallRoute) {
            abort(404);
        }

        return $next($request);
    }
}

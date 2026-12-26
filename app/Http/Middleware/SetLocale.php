<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys(config('cdquiz.supported_locales', ['es' => 'Español']));
        $locale = null;

        $isInstalled = is_file(config('cdquiz.install_lock_path', storage_path('app/.installed')));
        $user = ($isInstalled && ! $request->is('install') && ! $request->is('install/*')) ? $request->user() : null;
        if ($user && array_key_exists('locale', $user->getAttributes()) && in_array($user->locale, $supported, true)) {
            $locale = $user->locale;
        }

        if (! $locale && $request->hasSession()) {
            $sessionLocale = $request->session()->get('locale');
            if (is_string($sessionLocale) && in_array($sessionLocale, $supported, true)) {
                $locale = $sessionLocale;
            }
        }

        if (! $locale) {
            $preferred = $request->getPreferredLanguage($supported);
            if (is_string($preferred) && in_array($preferred, $supported, true)) {
                $locale = $preferred;
            }
        }

        if (! $locale || ! in_array($locale, $supported, true)) {
            $locale = in_array(config('app.locale'), $supported, true) ? config('app.locale') : 'es';
        }

        App::setLocale($locale);

        return $next($request);
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Admin\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class OAuthController extends Controller
{
    private const PROVIDERS = ['google', 'github'];

    public function redirect(string $provider): RedirectResponse
    {
        $this->ensureProviderEnabled($provider);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(string $provider): RedirectResponse
    {
        $this->ensureProviderEnabled($provider);

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (Throwable) {
            return redirect()->route('login')->withErrors([
                'email' => 'No se pudo completar la autenticación con '.ucfirst($provider).'.',
            ]);
        }

        $email = $socialUser->getEmail();
        if (! $email) {
            return redirect()->route('login')->withErrors([
                'email' => 'El proveedor OAuth no proporcionó un correo electrónico válido.',
            ]);
        }

        $user = User::query()
            ->where('oauth_provider', $provider)
            ->where('oauth_id', (string) $socialUser->getId())
            ->orWhere('email', $email)
            ->first();

        if ($user) {
            if (! $user->is_active) {
                return redirect()->route('login')->withErrors([
                    'email' => 'Esta cuenta está desactivada. Contacta con el administrador.',
                ]);
            }

            if (! $user->oauth_provider) {
                $user->forceFill([
                    'oauth_provider' => $provider,
                    'oauth_id' => (string) $socialUser->getId(),
                ])->save();
            }
        } else {
            $user = User::query()->create([
                'name' => $socialUser->getName() ?: $socialUser->getNickname() ?: explode('@', $email)[0],
                'username' => User::generateUniqueUsername($socialUser->getNickname() ?: explode('@', $email)[0]),
                'email' => $email,
                'password' => null,
                'role' => UserRole::Creator->value,
                'locale' => app()->getLocale(),
                'is_active' => true,
                'oauth_provider' => $provider,
                'oauth_id' => (string) $socialUser->getId(),
                'email_verified_at' => now(),
            ]);
        }

        Auth::login($user, true);

        return redirect()->intended(route('dashboard'));
    }

    private function ensureProviderEnabled(string $provider): void
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            abort(404);
        }

        $clientId = config("services.{$provider}.client_id");
        $clientSecret = config("services.{$provider}.client_secret");

        if (blank($clientId) || blank($clientSecret)) {
            abort(404);
        }
    }
}

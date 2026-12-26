<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $supported = array_keys(config('cdquiz.supported_locales', ['es' => 'Español']));

        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in($supported)],
        ]);

        $request->session()->put('locale', $validated['locale']);

        $user = $request->user();
        if ($user && array_key_exists('locale', $user->getAttributes())) {
            $user->forceFill(['locale' => $validated['locale']])->save();
        }

        return back();
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Services\SystemSettingsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    public function __construct(
        private readonly SystemSettingsService $settings,
    ) {}

    public function index(): Response
    {
        return Inertia::render('admin/settings', [
            'settings' => $this->settings->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'max_questions_per_quiz' => ['required', 'integer', 'min:1', 'max:2000'],
            'max_clues_per_question' => ['required', 'integer', 'min:1', 'max:50'],
            'max_prompt_length' => ['required', 'integer', 'min:50', 'max:5000'],
            'max_option_length' => ['required', 'integer', 'min:20', 'max:1000'],
            'max_answer_length' => ['required', 'integer', 'min:20', 'max:1000'],
            'max_media_size_kb' => ['required', 'integer', 'min:128', 'max:512000'],
            'allowed_media_mimes' => ['required', 'array', 'min:1'],
            'allowed_media_mimes.*' => ['required', 'string', 'max:100'],
            'max_players_per_session' => ['required', 'integer', 'min:2', 'max:500'],
            'polling_interval_ms' => ['required', 'integer', 'min:500', 'max:10000'],
            'grace_margin_ms' => ['required', 'integer', 'min:0', 'max:5000'],
        ]);

        $this->settings->updateMany($validated);

        return back()->with('success', 'Límites globales actualizados correctamente.');
    }
}

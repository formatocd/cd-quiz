<?php

namespace App\Http\Controllers\Game;

use App\Domain\GameSession\Enums\GameSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\GameSession;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GamePageController extends Controller
{
    public function join(Request $request): Response
    {
        return Inertia::render('player/join', [
            'initialPin' => (string) $request->query('pin', ''),
        ]);
    }

    public function play(string $pin): Response
    {
        return Inertia::render('player/play', [
            'pin' => $pin,
        ]);
    }

    public function launch(Quiz $quiz): Response
    {
        Gate::authorize('host', $quiz);

        $quiz->load(['questions.clues']);
        $totalQuestions = $quiz->questions->count();
        $youtubeCount = $quiz->questions->filter(fn ($q) => $q->usesYoutube())->count();

        return Inertia::render('host/launch', [
            'quiz' => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'total_questions' => $totalQuestions,
                'youtube_questions_count' => $youtubeCount,
                'default_time' => $quiz->default_time,
                'default_clue_time' => $quiz->default_clue_time,
                'default_question_count' => $quiz->default_question_count,
                'randomize_questions' => $quiz->randomize_questions,
                'show_question_on_mobile' => $quiz->show_question_on_mobile,
                'streak_enabled' => $quiz->streak_enabled,
            ],
        ]);
    }

    public function hostControl(Request $request, string $pin): Response
    {
        $session = $this->findHostSession($request, $pin);

        return Inertia::render('host/control', [
            'pin' => $session->pin,
            'stageUrl' => (string) $request->query('stage_url', "/stage/{$session->pin}"),
        ]);
    }

    public function hostSingle(Request $request, string $pin): Response
    {
        $session = $this->findHostSession($request, $pin);

        return Inertia::render('host/single', [
            'pin' => $session->pin,
        ]);
    }

    public function stage(Request $request, string $pin): Response
    {
        return Inertia::render('stage/view', [
            'pin' => $pin,
            'stageToken' => (string) $request->query('stage_token', ''),
        ]);
    }

    private function findHostSession(Request $request, string $pin): GameSession
    {
        $session = GameSession::query()
            ->where('pin', $pin)
            ->where('status', '!=', GameSessionStatus::Finished->value)
            ->orderByDesc('id')
            ->firstOrFail();

        if ($session->host_user_id !== $request->user()->id) {
            abort(403, 'Solo el Host propietario puede controlar esta partida.');
        }

        return $session;
    }
}

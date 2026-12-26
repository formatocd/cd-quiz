<?php

namespace App\Http\Controllers\Reports;

use App\Domain\GameSession\Enums\GameSessionStatus;
use App\Domain\Reports\Services\SessionAnalyticsService;
use App\Domain\Reports\Services\SessionReportExporter;
use App\Http\Controllers\Controller;
use App\Models\GameSession;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HistoryController extends Controller
{
    public function __construct(
        private readonly SessionAnalyticsService $analyticsService,
        private readonly SessionReportExporter $exporter,
    ) {}

    public function index(Request $request): Response
    {
        $sessions = GameSession::query()
            ->where('host_user_id', $request->user()->id)
            ->where('status', GameSessionStatus::Finished->value)
            ->withCount([
                'players as players_count' => fn ($q) => $q->where('is_banned', false),
                'questions',
            ])
            ->orderByDesc('finished_at')
            ->paginate(20)
            ->through(fn (GameSession $s) => [
                'id' => $s->id,
                'pin' => $s->pin,
                'quiz_title' => $s->quiz_title_snapshot,
                'screen_mode' => $s->screen_mode,
                'offline_mode' => $s->offline_mode,
                'players_count' => $s->players_count,
                'questions_count' => $s->questions_count,
                'finished_at' => $s->finished_at?->toIso8601String(),
            ]);

        return Inertia::render('history/index', [
            'sessions' => $sessions,
        ]);
    }

    public function show(Request $request, GameSession $session): Response
    {
        $this->authorizeSession($request, $session);

        return Inertia::render('history/show', [
            'report' => $this->analyticsService->build($session),
        ]);
    }

    public function export(Request $request, GameSession $session): BinaryFileResponse
    {
        $this->authorizeSession($request, $session);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $slug = Str::slug($session->quiz_title_snapshot) ?: 'partida';
        $filenameBase = "cdquiz-{$slug}-{$session->pin}";

        if ($format === 'csv') {
            $path = $this->exporter->exportCsv($session);

            return response()
                ->download($path, "{$filenameBase}.csv", ['Content-Type' => 'text/csv; charset=utf-8'])
                ->deleteFileAfterSend(true);
        }

        $path = $this->exporter->exportXlsx($session);

        return response()
            ->download(
                $path,
                "{$filenameBase}.xlsx",
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            )
            ->deleteFileAfterSend(true);
    }

    private function authorizeSession(Request $request, GameSession $session): void
    {
        $user = $request->user();
        if (! $user || ($session->host_user_id !== $user->id && ! $user->isSuperAdmin())) {
            abort(403);
        }
    }
}

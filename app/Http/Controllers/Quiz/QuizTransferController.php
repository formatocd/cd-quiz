<?php

namespace App\Http\Controllers\Quiz;

use App\Domain\Quiz\Services\QuizExporter;
use App\Domain\Quiz\Services\QuizImporter;
use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class QuizTransferController extends Controller
{
    public function __construct(
        private readonly QuizExporter $exporter,
        private readonly QuizImporter $importer,
    ) {}

    public function export(Request $request, Quiz $quiz): Response|BinaryFileResponse
    {
        Gate::authorize('export', $quiz);

        $format = strtolower((string) $request->query('format', 'auto'));
        $slug = Str::slug($quiz->title) ?: 'quiz';

        $mustUseZip = $format === 'zip' || ($format === 'auto' && $quiz->hasLocalMedia());

        if ($mustUseZip) {
            $zipPath = $this->exporter->createZipArchive($quiz);

            return response()
                ->download($zipPath, "{$slug}.zip", ['Content-Type' => 'application/zip'])
                ->deleteFileAfterSend(true);
        }

        $built = $this->exporter->buildPayload($quiz);

        return response(
            (string) json_encode($built['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            200,
            [
                'Content-Type' => 'application/json; charset=utf-8',
                'Content-Disposition' => "attachment; filename=\"{$slug}.json\"",
            ],
        );
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:102400'],
        ]);

        $quiz = $this->importer->import($request->user(), $request->file('file'));

        return redirect()->route('quizzes.edit', $quiz)->with('success', 'Quiz importado correctamente.');
    }
}

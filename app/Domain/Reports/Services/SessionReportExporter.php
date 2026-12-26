<?php

namespace App\Domain\Reports\Services;

use App\Models\GameSession;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

class SessionReportExporter
{
    public function __construct(
        private readonly SessionAnalyticsService $analyticsService,
    ) {}

    public function exportCsv(GameSession $session): string
    {
        $report = $this->analyticsService->build($session);
        $path = $this->createTempPath('csv');

        $writer = new CsvWriter;
        $writer->openToFile($path);

        $writer->addRow(Row::fromValues(['Posición', 'Jugador', 'Puntuación', 'Aciertos', 'Respondidas', 'Racha final'], detectFormulas: false));

        foreach ($report['ranking'] as $row) {
            $writer->addRow(Row::fromValues([
                $row['rank'],
                $this->neutralizeFormula((string) $row['nickname']),
                $row['score'],
                $row['correct_count'],
                $row['answered_count'],
                $row['streak'],
            ], detectFormulas: false));
        }

        $writer->addRow(Row::fromValues([], detectFormulas: false));
        $writer->addRow(Row::fromValues(['#', 'Tipo', 'Pregunta', 'Respondieron', 'Aciertos', '% Acierto'], detectFormulas: false));

        foreach ($report['questions'] as $q) {
            $writer->addRow(Row::fromValues([
                $q['order'] + 1,
                $q['type'],
                $this->neutralizeFormula((string) $q['prompt']),
                $q['answered_count'],
                $q['correct_count'],
                $q['accuracy_pct'].'%',
            ], detectFormulas: false));
        }

        $writer->close();

        return $path;
    }

    public function exportXlsx(GameSession $session): string
    {
        $report = $this->analyticsService->build($session);
        $session->loadMissing(['questions', 'players', 'answers']);
        $path = $this->createTempPath('xlsx');

        $writer = new XlsxWriter;
        $writer->openToFile($path);

        // Sheet 1: Ranking
        $writer->getCurrentSheet()->setName('Clasificación');
        $writer->addRow(Row::fromValues(['Posición', 'Jugador', 'Puntuación', 'Aciertos', 'Respondidas', 'Racha final'], detectFormulas: false));

        foreach ($report['ranking'] as $row) {
            $writer->addRow(Row::fromValues([
                $row['rank'],
                $this->neutralizeFormula((string) $row['nickname']),
                $row['score'],
                $row['correct_count'],
                $row['answered_count'],
                $row['streak'],
            ], detectFormulas: false));
        }

        // Sheet 2: Question stats
        $qSheet = $writer->addNewSheetAndMakeItCurrent();
        $qSheet->setName('Preguntas');
        $writer->addRow(Row::fromValues(['#', 'Tipo', 'Enunciado', 'Respondieron', 'Aciertos', '% Acierto'], detectFormulas: false));

        foreach ($report['questions'] as $q) {
            $writer->addRow(Row::fromValues([
                $q['order'] + 1,
                $q['type'],
                $this->neutralizeFormula((string) $q['prompt']),
                $q['answered_count'],
                $q['correct_count'],
                $q['accuracy_pct'],
            ], detectFormulas: false));
        }

        // Sheet 3: Detailed answers
        $dSheet = $writer->addNewSheetAndMakeItCurrent();
        $dSheet->setName('Respuestas');
        $writer->addRow(Row::fromValues(['Jugador', 'Pregunta #', 'Respuesta', 'Correcta', 'Puntos base', 'Bono racha', 'Tiempo (ms)'], detectFormulas: false));

        $playersById = $session->players->keyBy('id');
        $questionsById = $session->questions->keyBy('id');

        foreach ($session->answers as $ans) {
            $player = $playersById->get($ans->session_player_id);
            $question = $questionsById->get($ans->session_question_id);
            if (! $player || ! $question) {
                continue;
            }

            $answerDisplay = $ans->text_answer ?? implode(', ', $ans->selected_option_ids ?? []);

            $writer->addRow(Row::fromValues([
                $this->neutralizeFormula($player->nickname),
                $question->order + 1,
                $this->neutralizeFormula($answerDisplay),
                $ans->is_correct ? 'Sí' : 'No',
                $ans->points_base,
                $ans->points_streak,
                $ans->elapsed_ms,
            ], detectFormulas: false));
        }

        $writer->close();

        return $path;
    }

    private function createTempPath(string $extension): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cdquiz_report_');
        if ($tmp === false) {
            throw new RuntimeException('No se pudo crear archivo temporal para exportar resultados.');
        }

        @unlink($tmp);

        return "{$tmp}.{$extension}";
    }

    private function neutralizeFormula(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}

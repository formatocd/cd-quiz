import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Download, FileSpreadsheet, Trophy } from 'lucide-react';

interface ReportPayload {
    session: {
        id: number;
        pin: string;
        quiz_title: string;
        screen_mode: 'single' | 'dual';
        offline_mode: boolean;
        players_count: number;
        questions_count: number;
        started_at: string | null;
        finished_at: string | null;
    };
    ranking: Array<{
        rank: number;
        player_id: number;
        nickname: string;
        score: number;
        streak: number;
        correct_count: number;
        answered_count: number;
    }>;
    questions: Array<{
        id: number;
        order: number;
        type: 'choice' | 'text' | 'clues';
        prompt: string;
        answered_count: number;
        correct_count: number;
        accuracy_pct: number;
        option_distribution: Array<{
            label: string;
            text: string;
            is_correct: boolean;
            count: number;
            percentage: number;
        }>;
        top_text_answers: Array<{
            text: string;
            count: number;
            is_correct: boolean;
        }>;
    }>;
}

interface Props {
    report: ReportPayload;
}

export default function HistoryShow({ report }: Props) {
    const { t } = useTranslation();
    const { session, ranking, questions } = report;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('history.title'), href: '/history' },
        { title: `${session.quiz_title} (${session.pin})`, href: `/history/${session.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Informe: ${session.quiz_title} — CD Quiz`} />

            <div className="max-w-5xl space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">{session.quiz_title}</h1>
                        <p className="text-muted-foreground text-sm">
                            PIN {session.pin} · {session.players_count} jugador(es) · {session.questions_count} pregunta(s)
                            {session.finished_at ? ` · ${new Date(session.finished_at).toLocaleString()}` : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/history">
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                {t('common.back')}
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={`/history/${session.id}/export?format=csv`}>
                                <Download className="mr-2 h-4 w-4" />
                                {t('history.export_csv')}
                            </a>
                        </Button>
                        <Button asChild>
                            <a href={`/history/${session.id}/export?format=xlsx`}>
                                <FileSpreadsheet className="mr-2 h-4 w-4" />
                                {t('history.export_xlsx')}
                            </a>
                        </Button>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Trophy className="h-5 w-5 text-amber-500" />
                            Clasificación final
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-muted-foreground border-b text-xs uppercase">
                                    <tr>
                                        <th className="py-2 pr-4">#</th>
                                        <th className="py-2 pr-4">Jugador</th>
                                        <th className="py-2 pr-4">Aciertos</th>
                                        <th className="py-2 pr-4">Racha final</th>
                                        <th className="py-2 text-right">Puntuación</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {ranking.map((row) => (
                                        <tr key={row.player_id}>
                                            <td className="py-2.5 pr-4 font-bold">#{row.rank}</td>
                                            <td className="py-2.5 pr-4 font-medium">{row.nickname}</td>
                                            <td className="py-2.5 pr-4">
                                                {row.correct_count} / {session.questions_count}
                                            </td>
                                            <td className="py-2.5 pr-4">{row.streak}</td>
                                            <td className="py-2.5 text-right font-mono font-bold">{row.score}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                <div className="space-y-4">
                    <h2 className="text-lg font-semibold">Estadísticas por pregunta</h2>

                    {questions.map((q) => (
                        <Card key={q.id}>
                            <CardHeader className="pb-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <CardTitle className="text-base">
                                        {q.order + 1}. {q.prompt}
                                    </CardTitle>
                                    <div className="flex gap-2">
                                        <Badge variant="outline">{q.type}</Badge>
                                        <Badge variant={q.accuracy_pct >= 50 ? 'default' : 'destructive'}>{q.accuracy_pct}% acierto</Badge>
                                    </div>
                                </div>
                                <CardDescription>
                                    Respondieron: {q.answered_count} · Aciertos: {q.correct_count}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {q.type === 'choice' ? (
                                    <div className="space-y-2">
                                        {q.option_distribution.map((opt) => (
                                            <div key={opt.label} className="space-y-1">
                                                <div className="flex items-center justify-between text-xs">
                                                    <span className="flex items-center gap-1.5 font-medium">
                                                        <strong>{opt.label}.</strong> {opt.text}
                                                        {opt.is_correct && <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />}
                                                    </span>
                                                    <span>
                                                        {opt.count} ({opt.percentage}%)
                                                    </span>
                                                </div>
                                                <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className={`h-full ${opt.is_correct ? 'bg-emerald-500' : 'bg-slate-400'}`}
                                                        style={{ width: `${opt.percentage}%` }}
                                                    />
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ) : q.top_text_answers.length === 0 ? (
                                    <p className="text-muted-foreground text-xs">Sin respuestas de texto registradas.</p>
                                ) : (
                                    <div className="flex flex-wrap gap-2">
                                        {q.top_text_answers.map((ans, idx) => (
                                            <Badge key={idx} variant={ans.is_correct ? 'default' : 'secondary'}>
                                                {ans.text} (×{ans.count})
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}

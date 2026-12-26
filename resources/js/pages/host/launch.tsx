import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { getCsrfHeaders } from '@/lib/csrf';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, LoaderCircle, Monitor, MonitorSmartphone, Play, Shuffle, WifiOff } from 'lucide-react';
import { useState } from 'react';

interface Props {
    quiz: {
        id: number;
        title: string;
        description: string | null;
        total_questions: number;
        youtube_questions_count: number;
        default_time: number;
        default_clue_time: number;
        default_question_count: number | null;
        randomize_questions: boolean;
        show_question_on_mobile: boolean;
        streak_enabled: boolean;
    };
}

export default function HostLaunch({ quiz }: Props) {
    const { t } = useTranslation();
    const [screenMode, setScreenMode] = useState<'dual' | 'single'>('dual');
    const [offlineMode, setOfflineMode] = useState<boolean>(false);
    const [questionCount, setQuestionCount] = useState<number>(
        quiz.default_question_count ? Math.min(quiz.default_question_count, quiz.total_questions) : quiz.total_questions,
    );
    const [randomizeQuestions, setRandomizeQuestions] = useState<boolean>(quiz.randomize_questions ?? true);
    const [loading, setLoading] = useState<boolean>(false);
    const [error, setError] = useState<string | null>(null);

    const availableCount = offlineMode ? Math.max(0, quiz.total_questions - quiz.youtube_questions_count) : quiz.total_questions;
    const allYoutube = quiz.total_questions > 0 && quiz.youtube_questions_count === quiz.total_questions;
    const blockedOffline = offlineMode && allYoutube;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Mis quizzes', href: '/quizzes' },
        { title: 'Lanzar partida', href: `/host/launch/${quiz.id}` },
    ];

    const launch = async () => {
        if (blockedOffline || loading) return;
        setLoading(true);
        setError(null);

        try {
            const res = await fetch('/api/host/sessions', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    ...getCsrfHeaders(),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    quiz_id: quiz.id,
                    screen_mode: screenMode,
                    offline_mode: offlineMode,
                    question_count: Math.max(1, Math.min(questionCount, Math.max(1, availableCount))),
                    randomize_questions: randomizeQuestions || questionCount < availableCount,
                }),
            });

            const json = await res.json();
            if (!res.ok) {
                const firstErr = json.errors ? (Object.values(json.errors)[0] as string[])?.[0] : json.message;
                setError(firstErr ?? 'No se pudo iniciar la sesión.');
                return;
            }

            if (screenMode === 'dual') {
                router.visit(`${json.host_url}?stage_url=${encodeURIComponent(json.stage_url)}`);
            } else {
                router.visit(json.host_url);
            }
        } catch {
            setError('Error de conexión con el servidor.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Lanzar: ${quiz.title} — CD Quiz`} />

            <div className="max-w-3xl space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">{t('game.launch_title')}</h1>
                    <p className="text-muted-foreground text-sm">
                        {quiz.title} · {t('quizzes.questions_count', { count: quiz.total_questions })}
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('game.screen_mode')}</CardTitle>
                        <CardDescription>Elige cómo vas a proyectar y controlar la partida.</CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <button
                            type="button"
                            onClick={() => setScreenMode('dual')}
                            className={`flex flex-col items-start gap-2 rounded-xl border-2 p-4 text-left transition ${
                                screenMode === 'dual' ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/50'
                            }`}
                        >
                            <MonitorSmartphone className="h-7 w-7 text-primary" />
                            <div className="font-semibold">Modo 2 pantallas (Recomendado)</div>
                            <p className="text-muted-foreground text-xs">
                                Pantalla pública 16:9 para proyector/TV + Panel privado del Host para evaluar respuestas en vivo sin spoilers.
                            </p>
                        </button>

                        <button
                            type="button"
                            onClick={() => setScreenMode('single')}
                            className={`flex flex-col items-start gap-2 rounded-xl border-2 p-4 text-left transition ${
                                screenMode === 'single' ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/50'
                            }`}
                        >
                            <Monitor className="h-7 w-7 text-primary" />
                            <div className="font-semibold">Modo 1 pantalla</div>
                            <p className="text-muted-foreground text-xs">
                                Todo en una única ventana. Las respuestas de texto libre permanecen ocultas hasta cerrar cada pregunta.
                            </p>
                        </button>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Shuffle className="h-5 w-5" />
                            Selección de preguntas
                        </CardTitle>
                        <CardDescription>
                            Juega todas las preguntas ({availableCount}) o elige un subconjunto aleatorio para repetir varias partidas del mismo quiz.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="question_count">Número de preguntas por partida (1 – {Math.max(1, availableCount)})</Label>
                            <Input
                                id="question_count"
                                type="number"
                                min={1}
                                max={Math.max(1, availableCount)}
                                value={questionCount}
                                onChange={(e) => setQuestionCount(Math.max(1, Number(e.target.value)))}
                            />
                        </div>
                        <div className="flex items-end pb-2">
                            <div className="flex items-center space-x-2">
                                <Checkbox
                                    id="randomize_questions"
                                    checked={randomizeQuestions || questionCount < availableCount}
                                    disabled={questionCount < availableCount}
                                    onCheckedChange={(v) => setRandomizeQuestions(Boolean(v))}
                                />
                                <Label htmlFor="randomize_questions">Orden aleatorio</Label>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <WifiOff className="h-5 w-5" />
                            Modo Sin conexión
                        </CardTitle>
                        <CardDescription>
                            Este quiz contiene {quiz.youtube_questions_count} pregunta(s) con vídeos de YouTube.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="flex items-center space-x-2">
                            <Checkbox id="offline_mode" checked={offlineMode} onCheckedChange={(v) => setOfflineMode(Boolean(v))} />
                            <Label htmlFor="offline_mode">Omitir automáticamente preguntas dependientes de YouTube</Label>
                        </div>

                        {blockedOffline && (
                            <div className="flex items-center gap-2 rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-300">
                                <AlertTriangle className="h-5 w-5 shrink-0" />
                                El 100% de las preguntas de este quiz dependen de YouTube. No es posible arrancar en modo Sin conexión.
                            </div>
                        )}
                    </CardContent>
                </Card>

                {error && <div className="rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">{error}</div>}

                <div className="flex justify-between">
                    <Button variant="outline" asChild>
                        <Link href="/quizzes">{t('common.cancel')}</Link>
                    </Button>
                    <Button size="lg" disabled={loading || blockedOffline} onClick={launch}>
                        {loading ? <LoaderCircle className="mr-2 h-4 w-4 animate-spin" /> : <Play className="mr-2 h-4 w-4" />}
                        {t('game.open_lobby')}
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}

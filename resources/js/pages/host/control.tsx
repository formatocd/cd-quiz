import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useCountdown } from '@/hooks/use-countdown';
import { useGameSession } from '@/hooks/use-game-session';
import { getCsrfHeaders } from '@/lib/csrf';
import { type EvaluationGroup, type HostSnapshot } from '@/types/game';
import { Head, Link } from '@inertiajs/react';
import { Ban, BarChart3, Check, Download, ExternalLink, FileSpreadsheet, Flag, LoaderCircle, Pencil, Play, RotateCcw, SkipForward, Trophy, Users, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

interface Props {
    pin: string;
    stageUrl: string;
}

export default function HostControl({ pin, stageUrl }: Props) {
    const [busyAction, setBusyAction] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);

    const { state, setState, connectionStatus, clockOffsetMs, refresh } = useGameSession<HostSnapshot>({
        pin,
        role: 'host',
    });

    useEffect(() => {
        setActionError(null);
    }, [state?.phase, state?.question?.index, state?.question?.current_clue_index]);

    const triggerTransition = useCallback(
        async (action: string, expectedPhaseVersion?: number, silentOnVersionConflict = false) => {
            setBusyAction(action);
            if (!silentOnVersionConflict) {
                setActionError(null);
            }
            try {
                const res = await fetch(`/api/host/sessions/${encodeURIComponent(pin)}/transition`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        ...getCsrfHeaders(),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        action,
                        expected_phase_version: expectedPhaseVersion,
                    }),
                });
                const json = await res.json();
                if (!res.ok) {
                    if (silentOnVersionConflict && res.status === 422 && json.errors?.version) {
                        refresh();
                        return;
                    }
                    const firstErr = json.errors ? (Object.values(json.errors)[0] as string[])?.[0] : json.message;
                    setActionError(firstErr ?? 'No se pudo ejecutar la acción.');
                    return;
                }
                setState(json);
            } finally {
                setBusyAction(null);
            }
        },
        [pin, setState, refresh],
    );

    const evaluateGroup = async (group: EvaluationGroup, isCorrect: boolean) => {
        const res = await fetch(`/api/host/sessions/${encodeURIComponent(pin)}/evaluate`, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                ...getCsrfHeaders(),
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                answer_ids: group.answer_ids,
                is_correct: isCorrect,
            }),
        });
        if (res.ok) {
            setState(await res.json());
        }
    };

    const renamePlayer = async (playerId: number, currentNickname: string) => {
        const next = window.prompt(`Nuevo apodo para "${currentNickname}":`, currentNickname);
        if (!next || next.trim() === '' || next.trim() === currentNickname) return;

        const res = await fetch(`/api/host/sessions/${encodeURIComponent(pin)}/players/${playerId}/nickname`, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                ...getCsrfHeaders(),
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ nickname: next.trim() }),
        });

        const json = await res.json();
        if (!res.ok) {
            setActionError(json.errors?.nickname?.[0] ?? json.message ?? 'No se pudo cambiar el apodo.');
            return;
        }
        setState(json);
    };

    const banPlayer = async (playerId: number, nickname: string) => {
        if (!window.confirm(`¿Expulsar a "${nickname}" de la sala?`)) return;
        const res = await fetch(`/api/host/sessions/${encodeURIComponent(pin)}/players/${playerId}/ban`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: getCsrfHeaders(),
        });
        if (res.ok) {
            setState(await res.json());
        }
    };

    const isTimed = state?.phase === 'QUESTION_INTRO' || state?.phase === 'QUESTION_ACTIVE' || state?.phase === 'CLUE_ACTIVE';
    const phaseKey = `${state?.phase ?? ''}-${state?.question?.index ?? 0}-${state?.question?.current_clue_index ?? 0}`;

    const handleAutoExpire = useCallback(() => {
        if (!state) return;
        if (state.phase === 'QUESTION_INTRO') {
            triggerTransition('activate_question', state.phase_version, true);
        } else if (state.phase === 'CLUE_ACTIVE' && state.allowed_actions.includes('next_clue')) {
            triggerTransition('next_clue', state.phase_version, true);
        } else if (isTimed) {
            triggerTransition('close_question', state.phase_version, true);
        }
    }, [state, isTimed, triggerTransition]);

    const { remainingSeconds } = useCountdown({
        phaseStartedAt: state?.phase_started_at ?? null,
        durationMs: state?.duration_ms ?? null,
        clockOffsetMs,
        phaseKey,
        graceMs: state?.phase === 'QUESTION_INTRO' ? 50 : 600,
        onExpire: isTimed ? handleAutoExpire : undefined,
    });

    if (!state) {
        return (
            <div className="flex min-h-screen items-center justify-center">
                <Head title={`Host ${pin} — CD Quiz`} />
                <LoaderCircle className="h-10 w-10 animate-spin" />
            </div>
        );
    }

    if (state.phase === 'FINISHED') {
        return (
            <div className="flex min-h-screen items-center justify-center bg-muted/30 p-6">
                <Head title={`Partida finalizada — ${state.quiz_title ?? 'CD Quiz'}`} />
                <Card className="w-full max-w-lg text-center">
                    <CardHeader className="items-center gap-3">
                        {state.quiz_cover_url && (
                            <img src={state.quiz_cover_url} alt={state.quiz_title ?? ''} className="max-h-40 rounded-xl object-contain" />
                        )}
                        <CardTitle className="text-2xl">{state.quiz_title ?? 'CD Quiz'}</CardTitle>
                        <CardDescription>Partida finalizada y guardada en el historial (PIN {state.pin}).</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-3">
                        {state.session_id && (
                            <>
                                <Button size="lg" asChild>
                                    <Link href={`/history/${state.session_id}`}>
                                        <BarChart3 className="mr-2 h-4 w-4" />
                                        Ver estadísticas completas
                                    </Link>
                                </Button>
                                <div className="grid grid-cols-2 gap-2">
                                    <Button variant="outline" asChild>
                                        <a href={`/history/${state.session_id}/export?format=xlsx`}>
                                            <FileSpreadsheet className="mr-2 h-4 w-4" />
                                            Excel (.xlsx)
                                        </a>
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <a href={`/history/${state.session_id}/export?format=csv`}>
                                            <Download className="mr-2 h-4 w-4" />
                                            CSV
                                        </a>
                                    </Button>
                                </div>
                            </>
                        )}
                        <Button variant="ghost" asChild>
                            <Link href="/quizzes">Volver a Mis quizzes</Link>
                        </Button>
                    </CardContent>
                </Card>
            </div>
        );
    }

    const allowedActions = state.allowed_actions ?? [];
    const playersList = state.players ?? [];
    const evaluation = state.evaluation ?? { visible: false, pending_count: 0, groups: [] };
    const can = (action: string) => allowedActions.includes(action);

    return (
        <div className="min-h-screen bg-muted/30 p-6">
            <Head title={`Control Host ${pin} — CD Quiz`} />

            <div className="mx-auto max-w-6xl space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-background p-4 shadow-xs">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="text-xl font-bold">{state.quiz_title ?? 'Partida en directo'}</h1>
                            <Badge variant="outline" className="font-mono text-base">
                                PIN: {state.pin}
                            </Badge>
                            <Badge>{state.phase}</Badge>
                            {isTimed && <Badge variant="destructive">{remainingSeconds}s</Badge>}
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Modo 2 pantallas · Conexión: {connectionStatus} {state.offline_mode ? '· Sin conexión' : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <a href={stageUrl} target="_blank" rel="noreferrer">
                                <ExternalLink className="mr-2 h-4 w-4" />
                                Abrir pantalla de proyección
                            </a>
                        </Button>
                        {state.phase === 'FINISHED' ? (
                            <Button asChild>
                                <Link href="/quizzes">Volver a Mis quizzes</Link>
                            </Button>
                        ) : (
                            <Button
                                variant="destructive"
                                disabled={busyAction !== null}
                                onClick={() => {
                                    if (window.confirm('¿Finalizar esta partida ahora?')) {
                                        triggerTransition('finish', state.phase_version);
                                    }
                                }}
                            >
                                <Flag className="mr-2 h-4 w-4" />
                                Finalizar
                            </Button>
                        )}
                    </div>
                </div>

                {actionError && (
                    <div className="rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">{actionError}</div>
                )}

                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle>Control de flujo</CardTitle>
                        {state.question && (
                            <CardDescription>
                                Pregunta {state.question.index + 1} / {state.question.total}: <strong>{state.question.prompt}</strong>
                            </CardDescription>
                        )}
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-3">
                        {can('start') && (
                            <Button size="lg" disabled={busyAction !== null} onClick={() => triggerTransition('start', state.phase_version)}>
                                <Play className="mr-2 h-4 w-4" />
                                Iniciar partida
                            </Button>
                        )}
                        {can('activate_question') && (
                            <Button
                                size="lg"
                                variant="secondary"
                                disabled={busyAction !== null}
                                onClick={() => triggerTransition('activate_question', state.phase_version)}
                            >
                                <Play className="mr-2 h-4 w-4" />
                                Mostrar ya ({remainingSeconds}s)
                            </Button>
                        )}
                        {can('next_clue') && (
                            <Button size="lg" disabled={busyAction !== null} onClick={() => triggerTransition('next_clue', state.phase_version)}>
                                <SkipForward className="mr-2 h-4 w-4" />
                                Siguiente pista ({(state.question?.current_clue_index ?? 0) + 2}/{state.question?.total_clues})
                            </Button>
                        )}
                        {can('close_question') && (
                            <Button
                                size="lg"
                                variant="secondary"
                                disabled={busyAction !== null}
                                onClick={() => triggerTransition('close_question', state.phase_version)}
                            >
                                Cerrar pregunta ahora
                            </Button>
                        )}
                        {state.phase === 'EVALUATING' && (
                            <Button
                                size="lg"
                                disabled={busyAction !== null || !can('confirm_evaluation')}
                                onClick={() => triggerTransition('confirm_evaluation', state.phase_version)}
                            >
                                <Check className="mr-2 h-4 w-4" />
                                Confirmar evaluación y mostrar resultados
                                {state.evaluation.pending_count > 0 ? ` (${state.evaluation.pending_count} pendientes)` : ''}
                            </Button>
                        )}
                        {can('show_leaderboard') && (
                            <Button size="lg" disabled={busyAction !== null} onClick={() => triggerTransition('show_leaderboard', state.phase_version)}>
                                Ver ranking parcial
                            </Button>
                        )}
                        {can('next_question') && (
                            <Button size="lg" disabled={busyAction !== null} onClick={() => triggerTransition('next_question', state.phase_version)}>
                                <SkipForward className="mr-2 h-4 w-4" />
                                Siguiente pregunta
                            </Button>
                        )}
                        {can('show_podium') && (
                            <Button size="lg" disabled={busyAction !== null} onClick={() => triggerTransition('show_podium', state.phase_version)}>
                                <Trophy className="mr-2 h-4 w-4" />
                                Ver podio final
                            </Button>
                        )}
                        {can('restart_to_lobby') && (
                            <Button size="lg" disabled={busyAction !== null} onClick={() => triggerTransition('restart_to_lobby', state.phase_version)}>
                                <RotateCcw className="mr-2 h-4 w-4" />
                                Volver al Lobby (Nueva partida)
                            </Button>
                        )}
                    </CardContent>
                </Card>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Evaluación agrupada de texto libre</CardTitle>
                            <CardDescription>
                                {state.question?.accepted_answers?.length
                                    ? `Esperadas: ${state.question.accepted_answers.join(', ')}`
                                    : 'Valida o rechaza bloques de respuestas con un clic.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {!state.evaluation.visible ? (
                                <p className="text-muted-foreground text-sm">No hay respuestas de texto libre para evaluar en esta fase.</p>
                            ) : state.evaluation.groups.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Aún no se han recibido respuestas de texto.</p>
                            ) : (
                                state.evaluation.groups.map((group) => (
                                    <div key={group.normalized_text} className="flex items-center justify-between gap-3 rounded-lg border p-3">
                                        <div>
                                            <div className="font-semibold">
                                                {group.display_samples.join(' / ')}{' '}
                                                <Badge variant="secondary" className="ml-1">
                                                    ×{group.count}
                                                </Badge>
                                            </div>
                                            <div className="text-muted-foreground text-xs">
                                                Estado: <strong>{group.status}</strong>
                                                {group.evaluated_by ? ` (${group.evaluated_by})` : ''}
                                            </div>
                                        </div>
                                        <div className="flex gap-1">
                                            <Button
                                                size="sm"
                                                variant={group.status === 'approved' ? 'default' : 'outline'}
                                                onClick={() => evaluateGroup(group, true)}
                                            >
                                                <Check className="h-4 w-4" />
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant={group.status === 'rejected' ? 'destructive' : 'outline'}
                                                onClick={() => evaluateGroup(group, false)}
                                            >
                                                <X className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Users className="h-5 w-5" />
                                Jugadores ({state.players.filter((p) => !p.is_banned).length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {state.players.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Esperando a que los jugadores entren en /join...</p>
                            ) : (
                                state.players.map((p) => (
                                    <div
                                        key={p.id}
                                        className={`flex items-center justify-between rounded-lg border px-3 py-2 text-sm ${p.is_banned ? 'opacity-45' : ''}`}
                                    >
                                        <div className="flex items-center gap-2">
                                            <span className={`h-2 w-2 rounded-full ${p.connected ? 'bg-emerald-500' : 'bg-slate-400'}`} />
                                            <span className="font-medium">{p.nickname}</span>
                                            {p.has_answered && <Badge variant="secondary">Respondió</Badge>}
                                            {p.is_banned && <Badge variant="destructive">Expulsado</Badge>}
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <span className="font-mono font-bold">{p.score}</span>
                                            {!p.is_banned && state.phase !== 'FINISHED' && (
                                                <div className="flex items-center gap-1">
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        title="Cambiar apodo"
                                                        onClick={() => renamePlayer(p.id, p.nickname)}
                                                    >
                                                        <Pencil className="h-3.5 w-3.5" />
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        title="Expulsar"
                                                        onClick={() => banPlayer(p.id, p.nickname)}
                                                    >
                                                        <Ban className="h-4 w-4 text-destructive" />
                                                    </Button>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>
    );
}

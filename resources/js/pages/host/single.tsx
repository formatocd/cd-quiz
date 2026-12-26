import { StageContent } from '@/components/game/stage-content';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCountdown } from '@/hooks/use-countdown';
import { useGameSession } from '@/hooks/use-game-session';
import { getCsrfHeaders } from '@/lib/csrf';
import { type EvaluationGroup, type SingleSnapshot } from '@/types/game';
import { Head, Link } from '@inertiajs/react';
import { BarChart3, Check, Flag, LoaderCircle, Play, RotateCcw, SkipForward, Trophy, X } from 'lucide-react';
import { useCallback, useState } from 'react';

interface Props {
    pin: string;
}

export default function HostSingle({ pin }: Props) {
    const [busyAction, setBusyAction] = useState<string | null>(null);
    const { state, setState, clockOffsetMs } = useGameSession<SingleSnapshot>({
        pin,
        role: 'single',
    });

    const triggerTransition = useCallback(
        async (action: string, expectedPhaseVersion?: number) => {
            setBusyAction(action);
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
                if (res.ok) {
                    setState(await res.json());
                }
            } finally {
                setBusyAction(null);
            }
        },
        [pin, setState],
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

    const isTimed = state?.phase === 'QUESTION_INTRO' || state?.phase === 'QUESTION_ACTIVE' || state?.phase === 'CLUE_ACTIVE';
    const phaseKey = `${state?.phase ?? ''}-${state?.question?.index ?? 0}-${state?.question?.current_clue_index ?? 0}`;

    const handleAutoExpire = useCallback(() => {
        if (!state) return;
        if (state.phase === 'QUESTION_INTRO') {
            triggerTransition('activate_question', state.phase_version);
        } else if (state.phase === 'CLUE_ACTIVE' && state.allowed_actions.includes('next_clue')) {
            triggerTransition('next_clue', state.phase_version);
        } else if (isTimed) {
            triggerTransition('close_question', state.phase_version);
        }
    }, [state, isTimed, triggerTransition]);

    useCountdown({
        phaseStartedAt: state?.phase_started_at ?? null,
        durationMs: state?.duration_ms ?? null,
        clockOffsetMs,
        phaseKey,
        graceMs: state?.phase === 'QUESTION_INTRO' ? 50 : 600,
        onExpire: isTimed ? handleAutoExpire : undefined,
    });

    if (!state) {
        return (
            <div className="flex min-h-screen items-center justify-center bg-slate-950 text-white">
                <Head title={`Modo 1 Pantalla ${pin} — CD Quiz`} />
                <LoaderCircle className="h-12 w-12 animate-spin text-indigo-400" />
            </div>
        );
    }

    const allowedActions = state.allowed_actions ?? [];
    const evaluation = state.evaluation ?? { visible: false, pending_count: 0, groups: [] };
    const can = (action: string) => allowedActions.includes(action);

    return (
        <div className="flex min-h-screen flex-col bg-gradient-to-br from-slate-950 via-indigo-950 to-slate-950 text-white">
            <Head title={`Modo 1 Pantalla ${pin} — CD Quiz`} />

            <div className="flex flex-1 flex-col">
                <StageContent state={state} clockOffsetMs={clockOffsetMs} />

                {/* Evaluation overlay ONLY shown when backend allows it (phase === EVALUATING, never during active question) */}
                {evaluation.visible && (
                    <div className="mx-auto mb-6 w-full max-w-4xl rounded-2xl border border-amber-400/40 bg-slate-900/95 p-6 shadow-2xl">
                        <h3 className="mb-3 text-lg font-bold text-amber-300">Evaluar respuestas agrupadas</h3>
                        {evaluation.groups.length === 0 ? (
                            <p className="text-sm text-slate-400">No se recibieron respuestas.</p>
                        ) : (
                            <div className="grid gap-2 sm:grid-cols-2">
                                {evaluation.groups.map((group) => (
                                    <div
                                        key={group.normalized_text}
                                        className="flex items-center justify-between rounded-xl border border-slate-700 bg-slate-950 px-4 py-3"
                                    >
                                        <div>
                                            <span className="font-bold">{group.display_samples.join(' / ')}</span>
                                            <Badge variant="secondary" className="ml-2">
                                                ×{group.count}
                                            </Badge>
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
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </div>

            <footer className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-800 bg-slate-950/90 px-6 py-3">
                <div className="flex items-center gap-2 text-xs text-slate-400">
                    <Badge variant="outline" className="border-slate-700 font-mono text-white">
                        PIN {state.pin}
                    </Badge>
                    <span>Modo 1 pantalla</span>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {can('start') && (
                        <Button disabled={busyAction !== null} onClick={() => triggerTransition('start', state.phase_version)}>
                            <Play className="mr-1.5 h-4 w-4" />
                            Iniciar
                        </Button>
                    )}
                    {can('activate_question') && (
                        <Button variant="secondary" disabled={busyAction !== null} onClick={() => triggerTransition('activate_question', state.phase_version)}>
                            <Play className="mr-1.5 h-4 w-4" />
                            Mostrar ya
                        </Button>
                    )}
                    {can('next_clue') && (
                        <Button disabled={busyAction !== null} onClick={() => triggerTransition('next_clue', state.phase_version)}>
                            <SkipForward className="mr-1.5 h-4 w-4" />
                            Siguiente pista
                        </Button>
                    )}
                    {can('close_question') && (
                        <Button variant="secondary" disabled={busyAction !== null} onClick={() => triggerTransition('close_question', state.phase_version)}>
                            Cerrar pregunta
                        </Button>
                    )}
                    {state.phase === 'EVALUATING' && (
                        <Button
                            disabled={busyAction !== null || !can('confirm_evaluation')}
                            onClick={() => triggerTransition('confirm_evaluation', state.phase_version)}
                        >
                            <Check className="mr-1.5 h-4 w-4" />
                            Confirmar evaluación
                        </Button>
                    )}
                    {can('show_leaderboard') && (
                        <Button disabled={busyAction !== null} onClick={() => triggerTransition('show_leaderboard', state.phase_version)}>
                            Ranking
                        </Button>
                    )}
                    {can('next_question') && (
                        <Button disabled={busyAction !== null} onClick={() => triggerTransition('next_question', state.phase_version)}>
                            <SkipForward className="mr-1.5 h-4 w-4" />
                            Siguiente pregunta
                        </Button>
                    )}
                    {can('show_podium') && (
                        <Button disabled={busyAction !== null} onClick={() => triggerTransition('show_podium', state.phase_version)}>
                            <Trophy className="mr-1.5 h-4 w-4" />
                            Podio
                        </Button>
                    )}
                    {can('restart_to_lobby') && (
                        <Button disabled={busyAction !== null} onClick={() => triggerTransition('restart_to_lobby', state.phase_version)}>
                            <RotateCcw className="mr-1.5 h-4 w-4" />
                            Volver al Lobby
                        </Button>
                    )}
                    {state.phase === 'FINISHED' ? (
                        <div className="flex items-center gap-2">
                            {state.session_id && (
                                <Button variant="secondary" asChild>
                                    <Link href={`/history/${state.session_id}`}>
                                        <BarChart3 className="mr-1.5 h-4 w-4" />
                                        Ver informe
                                    </Link>
                                </Button>
                            )}
                            <Button asChild>
                                <Link href="/quizzes">Mis quizzes</Link>
                            </Button>
                        </div>
                    ) : (
                        <Button
                            variant="destructive"
                            size="sm"
                            onClick={() => {
                                if (window.confirm('¿Finalizar partida?')) {
                                    triggerTransition('finish', state.phase_version);
                                }
                            }}
                        >
                            <Flag className="mr-1.5 h-4 w-4" />
                            Finalizar
                        </Button>
                    )}
                </div>
            </footer>
        </div>
    );
}

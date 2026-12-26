import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCountdown } from '@/hooks/use-countdown';
import { useGameSession } from '@/hooks/use-game-session';
import { useTranslation } from '@/hooks/use-translation';
import { type OptionColor, type PlayerSnapshot } from '@/types/game';
import { Head, Link } from '@inertiajs/react';
import { Ban, CheckCircle2, Flame, LoaderCircle, Pencil, Trophy, XCircle } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface Props {
    pin: string;
}

const OPTION_BG: Record<OptionColor, string> = {
    red: 'bg-rose-600 active:bg-rose-700 border-rose-400 text-white',
    blue: 'bg-blue-600 active:bg-blue-700 border-blue-400 text-white',
    yellow: 'bg-amber-500 active:bg-amber-600 border-amber-300 text-slate-950',
    green: 'bg-emerald-600 active:bg-emerald-700 border-emerald-400 text-white',
};

export default function PlayerPlay({ pin }: Props) {
    const { t } = useTranslation();
    const storageKey = `cdquiz_player_${pin}`;

    const [token, setToken] = useState<string | null>(() => window.localStorage.getItem(storageKey));
    const [reconnecting, setReconnecting] = useState<boolean>(true);
    const [banned, setBanned] = useState<boolean>(false);
    const [sessionLost, setSessionLost] = useState<boolean>(false);

    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [textAnswer, setTextAnswer] = useState<string>('');
    const [submitting, setSubmitting] = useState<boolean>(false);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const [editingNick, setEditingNick] = useState<boolean>(false);
    const [nickDraft, setNickDraft] = useState<string>('');
    const [nickError, setNickError] = useState<string | null>(null);

    const { state, setState, connectionStatus, clockOffsetMs } = useGameSession<PlayerSnapshot>({
        pin,
        role: 'player',
        playerToken: token,
        enabled: !reconnecting && Boolean(token) && !banned && !sessionLost,
    });

    // Reconnect on mount to recover state/score/streak
    useEffect(() => {
        if (!token) {
            setReconnecting(false);
            setSessionLost(true);
            return;
        }

        let cancelled = false;
        (async () => {
            try {
                const res = await fetch(`/api/sessions/${encodeURIComponent(pin)}/reconnect`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Player-Token': token,
                    },
                });

                if (cancelled) return;

                if (res.status === 403) {
                    window.localStorage.removeItem(storageKey);
                    setToken(null);
                    setBanned(true);
                    return;
                }

                if (!res.ok) {
                    window.localStorage.removeItem(storageKey);
                    setToken(null);
                    setSessionLost(true);
                    return;
                }

                const json = await res.json();
                if (json.state) {
                    setState(json.state);
                }
            } finally {
                if (!cancelled) setReconnecting(false);
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [pin, token, storageKey, setState]);

    // Detect ban or finish from live snapshot
    useEffect(() => {
        if (state?.me?.is_banned) {
            window.localStorage.removeItem(storageKey);
            setBanned(true);
        }
        if (state?.phase === 'FINISHED') {
            window.localStorage.removeItem(storageKey);
        }
    }, [state?.me?.is_banned, state?.phase, storageKey]);

    // Reset local input when moving to a new question
    const questionIndex = state?.question?.index ?? -1;
    useEffect(() => {
        setSelectedIds([]);
        setTextAnswer('');
        setSubmitError(null);
    }, [questionIndex]);

    const phaseKey = `${state?.phase ?? ''}-${questionIndex}-${state?.question?.clue_index ?? 0}`;
    const { remainingSeconds } = useCountdown({
        phaseStartedAt: state?.phase_started_at ?? null,
        durationMs: state?.duration_ms ?? null,
        clockOffsetMs,
        phaseKey,
    });

    const sendAnswer = async (payload: { selected_option_ids?: number[]; text_answer?: string }) => {
        if (!token || submitting) return;
        setSubmitting(true);
        setSubmitError(null);

        try {
            const res = await fetch(`/api/sessions/${encodeURIComponent(pin)}/answer`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Player-Token': token,
                },
                body: JSON.stringify(payload),
            });

            const json = await res.json();
            if (!res.ok) {
                setSubmitError(json.message ?? 'No se pudo enviar la respuesta.');
                return;
            }

            setState(json);
        } catch {
            setSubmitError('Error de red al enviar la respuesta.');
        } finally {
            setSubmitting(false);
        }
    };

    const handleChoiceTap = (optionId: number, requiresSubmit: boolean) => {
        if (!state?.me.can_edit_answer || submitting) return;

        if (!requiresSubmit) {
            setSelectedIds([optionId]);
            sendAnswer({ selected_option_ids: [optionId] });
            return;
        }

        setSelectedIds((prev) => (prev.includes(optionId) ? prev.filter((id) => id !== optionId) : [...prev, optionId]));
    };

    const handleTextSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!textAnswer.trim()) return;
        sendAnswer({ text_answer: textAnswer.trim() });
    };

    const handleNicknameSave: FormEventHandler = async (e) => {
        e.preventDefault();
        if (!token || !nickDraft.trim()) return;
        setNickError(null);

        try {
            const res = await fetch(`/api/sessions/${encodeURIComponent(pin)}/nickname`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Player-Token': token,
                },
                body: JSON.stringify({ nickname: nickDraft.trim() }),
            });
            const json = await res.json();
            if (!res.ok) {
                setNickError(json.errors?.nickname?.[0] ?? json.message ?? 'No se pudo cambiar el apodo.');
                return;
            }
            window.localStorage.setItem('cdquiz_last_nickname', nickDraft.trim());
            setState(json);
            setEditingNick(false);
        } catch {
            setNickError('Error de conexión.');
        }
    };

    if (reconnecting) {
        return (
            <div className="flex min-h-screen items-center justify-center bg-slate-950 text-white">
                <LoaderCircle className="h-10 w-10 animate-spin text-indigo-400" />
            </div>
        );
    }

    if (banned) {
        return (
            <div className="flex min-h-screen flex-col items-center justify-center gap-4 bg-slate-950 p-6 text-center text-white">
                <Head title="Expulsado — CD Quiz" />
                <Ban className="h-16 w-16 text-rose-500" />
                <h1 className="text-2xl font-black">Has sido expulsado de la sala</h1>
                <p className="text-sm text-slate-400">El anfitrión ha revocado tu acceso a esta partida.</p>
                <Button asChild className="mt-4">
                    <Link href="/join">Unirse a otra partida</Link>
                </Button>
            </div>
        );
    }

    if (sessionLost || !state) {
        return (
            <div className="flex min-h-screen flex-col items-center justify-center gap-4 bg-slate-950 p-6 text-center text-white">
                <Head title="Sala no disponible — CD Quiz" />
                <h1 className="text-2xl font-bold">Sesión no encontrada</h1>
                <p className="text-sm text-slate-400">La partida ha finalizado o tu sesión caducó.</p>
                <Button asChild>
                    <Link href="/join">Volver a /join</Link>
                </Button>
            </div>
        );
    }

    const { me, question } = state;

    if (state.phase === 'FINISHED') {
        return (
            <div className="flex min-h-screen flex-col items-center justify-center gap-6 bg-slate-950 p-6 text-center text-white">
                <Head title={`${t('game.finished')} — ${state.quiz_title ?? 'CD Quiz'}`} />
                {state.quiz_cover_url && (
                    <img src={state.quiz_cover_url} alt={state.quiz_title ?? ''} className="max-h-44 rounded-2xl object-contain shadow-xl" />
                )}
                <h1 className="text-3xl font-black">{state.quiz_title ?? 'CD Quiz'}</h1>
                <p className="text-lg font-semibold text-indigo-300">{t('game.finished')}</p>
                {me && (
                    <p className="text-base text-slate-300">
                        {t('game.your_rank')}: <strong>#{me.rank}</strong> · <strong>{me.score} pts</strong>
                    </p>
                )}
                <Button asChild size="lg" className="mt-2">
                    <Link href="/join">{t('game.join_another')}</Link>
                </Button>
            </div>
        );
    }

    if (!me) {
        return (
            <div className="flex min-h-screen items-center justify-center bg-slate-950 text-white">
                <LoaderCircle className="h-10 w-10 animate-spin text-indigo-400" />
            </div>
        );
    }

    return (
        <div className="flex min-h-screen flex-col bg-slate-950 text-white">
            <Head title={`Sala ${pin} — CD Quiz`} />

            <header className="flex items-center justify-between border-b border-slate-800 bg-slate-900/90 px-4 py-3 text-sm">
                <div className="font-bold">{me.nickname}</div>
                <div className="flex items-center gap-3">
                    {me.streak >= 2 && (
                        <span className="inline-flex items-center gap-1 rounded-full bg-orange-500/20 px-2.5 py-0.5 text-xs font-bold text-orange-300">
                            <Flame className="h-3.5 w-3.5" /> ×{me.streak}
                        </span>
                    )}
                    <span className="font-mono font-black text-indigo-300">{me.score} pts</span>
                    <span
                        className={`h-2.5 w-2.5 rounded-full ${connectionStatus === 'connected' ? 'bg-emerald-400' : 'bg-amber-400'}`}
                        title={connectionStatus}
                    />
                </div>
            </header>

            <main className="flex flex-1 flex-col items-center justify-center p-4">
                {state.phase === 'LOBBY' && (
                    <div className="w-full max-w-sm space-y-5 text-center">
                        <div className="text-sm font-semibold tracking-widest text-indigo-400 uppercase">{t('game.lobby')}</div>
                        <h1 className="text-3xl font-black">¡Ya estás dentro, {me.nickname}!</h1>
                        <p className="text-slate-400">Mira la pantalla principal. La partida comenzará en breve.</p>

                        {editingNick ? (
                            <form onSubmit={handleNicknameSave} className="space-y-2 rounded-xl border border-slate-800 bg-slate-900 p-4">
                                <Input
                                    value={nickDraft}
                                    maxLength={60}
                                    onChange={(e) => setNickDraft(e.target.value)}
                                    placeholder={t('game.nickname_placeholder')}
                                    className="border-slate-700 bg-slate-950 text-white"
                                />
                                {nickError && <p className="text-xs text-rose-400">{nickError}</p>}
                                <div className="flex justify-end gap-2">
                                    <Button type="button" size="sm" variant="ghost" onClick={() => setEditingNick(false)}>
                                        {t('common.cancel')}
                                    </Button>
                                    <Button type="submit" size="sm">
                                        {t('common.save')}
                                    </Button>
                                </div>
                            </form>
                        ) : (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="border-slate-700 bg-slate-900 text-slate-200 hover:bg-slate-800"
                                onClick={() => {
                                    setNickDraft(me.nickname);
                                    setNickError(null);
                                    setEditingNick(true);
                                }}
                            >
                                <Pencil className="mr-1.5 h-3.5 w-3.5" />
                                Cambiar apodo
                            </Button>
                        )}
                    </div>
                )}

                {state.phase === 'QUESTION_INTRO' && question && (
                    <div className="space-y-4 text-center">
                        <div className="text-sm font-semibold tracking-widest text-indigo-400 uppercase">
                            {t('game.question_progress', { current: question.index + 1, total: question.total })}
                        </div>
                        <h1 className="text-3xl font-black">¡Prepárate!</h1>
                        {question.prompt && <p className="max-w-sm text-lg font-medium text-slate-200">{question.prompt}</p>}
                    </div>
                )}

                {(state.phase === 'QUESTION_ACTIVE' || state.phase === 'CLUE_ACTIVE') && question && (
                    <div className="flex w-full max-w-md flex-1 flex-col justify-between gap-4 py-2">
                        <div className="space-y-2 text-center">
                            <div className="flex items-center justify-between text-xs font-semibold text-slate-400">
                                <span>
                                    Pregunta {question.index + 1} / {question.total}
                                    {question.type === 'clues' && question.clue_index !== null
                                        ? ` · Pista ${question.clue_index + 1}/${question.total_clues}`
                                        : ''}
                                </span>
                                <span className="rounded-full bg-indigo-600 px-3 py-0.5 font-mono text-sm font-bold text-white">
                                    {remainingSeconds}s
                                </span>
                            </div>

                            {question.prompt && <h2 className="pt-2 text-lg font-bold text-white">{question.prompt}</h2>}
                        </div>

                        {submitError && (
                            <div className="rounded-lg border border-rose-500/40 bg-rose-500/15 p-3 text-center text-xs text-rose-200">
                                {submitError}
                            </div>
                        )}

                        {!me.can_edit_answer && me.has_answered ? (
                            <div className="flex flex-1 flex-col items-center justify-center gap-3 text-center">
                                <CheckCircle2 className="h-14 w-14 text-emerald-400" />
                                <p className="text-xl font-bold">¡Respuesta enviada!</p>
                                {me.last_submitted_text && (
                                    <p className="rounded-lg bg-slate-900 px-4 py-2 text-sm text-slate-300">«{me.last_submitted_text}»</p>
                                )}
                                <p className="text-xs text-slate-400">Esperando al resto de jugadores...</p>
                            </div>
                        ) : question.type === 'choice' && question.choice_config ? (
                            <div className="flex flex-1 flex-col justify-center gap-4">
                                <div className="grid flex-1 grid-cols-2 gap-3">
                                    {question.choice_config.options.map((opt) => {
                                        const isSelected = selectedIds.includes(opt.id);
                                        return (
                                            <button
                                                key={opt.id}
                                                type="button"
                                                disabled={submitting}
                                                onClick={() => handleChoiceTap(opt.id, question.choice_config!.requires_submit)}
                                                className={`flex min-h-[120px] items-center justify-center rounded-2xl border-4 text-5xl font-black shadow-lg transition ${OPTION_BG[opt.color]} ${
                                                    isSelected ? 'ring-4 ring-white' : ''
                                                }`}
                                            >
                                                {opt.label}
                                            </button>
                                        );
                                    })}
                                </div>

                                {question.choice_config.requires_submit && (
                                    <Button
                                        type="button"
                                        disabled={submitting || selectedIds.length === 0}
                                        onClick={() => sendAnswer({ selected_option_ids: selectedIds })}
                                        className="h-14 w-full text-lg font-bold"
                                    >
                                        {submitting && <LoaderCircle className="mr-2 h-5 w-5 animate-spin" />}
                                        {t('game.submit')} ({selectedIds.length})
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <form onSubmit={handleTextSubmit} className="flex flex-1 flex-col justify-center gap-4">
                                {me.has_answered && me.last_submitted_text && (
                                    <div className="rounded-lg border border-indigo-500/40 bg-indigo-950/60 p-3 text-center text-xs text-indigo-200">
                                        Última respuesta enviada: <strong>{me.last_submitted_text}</strong> (puedes modificarla)
                                    </div>
                                )}
                                <Input
                                    value={textAnswer}
                                    onChange={(e) => setTextAnswer(e.target.value)}
                                    placeholder="Escribe tu respuesta..."
                                    autoComplete="off"
                                    className="h-14 border-slate-700 bg-slate-900 text-lg text-white"
                                />
                                <Button type="submit" disabled={submitting || !textAnswer.trim()} className="h-14 w-full text-lg font-bold">
                                    {submitting && <LoaderCircle className="mr-2 h-5 w-5 animate-spin" />}
                                    {me.has_answered ? 'Actualizar respuesta' : t('game.submit')}
                                </Button>
                            </form>
                        )}
                    </div>
                )}

                {state.phase === 'EVALUATING' && (
                    <div className="space-y-3 text-center">
                        <LoaderCircle className="mx-auto h-12 w-12 animate-spin text-amber-400" />
                        <h2 className="text-2xl font-bold">Evaluando respuestas...</h2>
                        <p className="text-sm text-slate-400">El anfitrión está revisando las respuestas.</p>
                    </div>
                )}

                {state.phase === 'QUESTION_RESULTS' && me.last_question_outcome && (
                    <div
                        className={`w-full max-w-sm space-y-4 rounded-3xl border p-8 text-center shadow-xl ${
                            me.last_question_outcome.is_correct
                                ? 'border-emerald-500/50 bg-emerald-950/70'
                                : 'border-rose-500/50 bg-rose-950/70'
                        }`}
                    >
                        {me.last_question_outcome.is_correct ? (
                            <CheckCircle2 className="mx-auto h-16 w-16 text-emerald-400" />
                        ) : (
                            <XCircle className="mx-auto h-16 w-16 text-rose-400" />
                        )}
                        <h2 className="text-3xl font-black">{me.last_question_outcome.is_correct ? '¡Correcto!' : 'Incorrecto'}</h2>
                        <div className="font-mono text-4xl font-black text-white">+{me.last_question_outcome.points_total}</div>
                        {me.last_question_outcome.points_streak > 0 && (
                            <div className="text-sm font-semibold text-amber-300">
                                Base: {me.last_question_outcome.points_base} · Racha: +{me.last_question_outcome.points_streak}
                            </div>
                        )}
                    </div>
                )}

                {(state.phase === 'LEADERBOARD' || state.phase === 'PODIUM') && (
                    <div className="w-full max-w-sm space-y-5 text-center">
                        {state.phase === 'LEADERBOARD' && me.last_question_outcome && (
                            <div
                                className={`rounded-2xl border p-4 ${
                                    me.last_question_outcome.is_correct
                                        ? 'border-emerald-500/50 bg-emerald-950/60 text-emerald-200'
                                        : 'border-rose-500/50 bg-rose-950/60 text-rose-200'
                                }`}
                            >
                                <div className="text-lg font-black">
                                    {me.last_question_outcome.is_correct ? t('game.correct') : t('game.incorrect')} · +
                                    {me.last_question_outcome.points_total} pts
                                </div>
                            </div>
                        )}
                        <Trophy className="mx-auto h-16 w-16 text-amber-400" />
                        <div className="text-sm font-semibold text-indigo-400 uppercase">{t('game.your_rank')}</div>
                        <div className="text-6xl font-black">#{me.rank}</div>
                        <div className="font-mono text-2xl font-bold text-slate-200">{me.score} pts</div>
                    </div>
                )}

                {state.phase === 'FINISHED' && (
                    <div className="space-y-4 text-center">
                        <Trophy className="mx-auto h-16 w-16 text-amber-400" />
                        <h1 className="text-3xl font-black">Partida finalizada</h1>
                        <p className="text-lg text-slate-300">
                            Posición final: <strong>#{me.rank}</strong> · <strong>{me.score} pts</strong>
                        </p>
                        <Button asChild className="mt-4">
                            <Link href="/join">Unirse a otra partida</Link>
                        </Button>
                    </div>
                )}
            </main>
        </div>
    );
}

import { MediaPlayer } from '@/components/game/media-player';
import { useCountdown } from '@/hooks/use-countdown';
import { useTranslation } from '@/hooks/use-translation';
import { type OptionColor, type StageSnapshot } from '@/types/game';
import { CheckCircle2, Flame, Trophy, Users } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';

interface StageContentProps {
    state: StageSnapshot;
    clockOffsetMs: number;
}

const COLOR_STYLES: Record<OptionColor, string> = {
    red: 'bg-rose-600 border-rose-400 text-white',
    blue: 'bg-blue-600 border-blue-400 text-white',
    yellow: 'bg-amber-500 border-amber-300 text-slate-950',
    green: 'bg-emerald-600 border-emerald-400 text-white',
};

export function StageContent({ state, clockOffsetMs }: StageContentProps) {
    const { t } = useTranslation();
    const isTimed = state.phase === 'QUESTION_INTRO' || state.phase === 'QUESTION_ACTIVE' || state.phase === 'CLUE_ACTIVE';
    const phaseKey = `${state.phase}-${state.question?.index ?? 0}-${state.question?.current_clue_index ?? 0}`;

    const { remainingSeconds, progressPct } = useCountdown({
        phaseStartedAt: state.phase_started_at,
        durationMs: state.duration_ms,
        clockOffsetMs,
        phaseKey,
    });

    if (state.phase === 'LOBBY') {
        return (
            <div className="flex flex-1 flex-col items-center justify-center gap-8 p-8 text-center">
                <div className="space-y-2">
                    <p className="text-lg font-medium tracking-widest text-indigo-300 uppercase">{state.quiz_title ?? 'CD Quiz'}</p>
                    <h1 className="text-4xl font-extrabold tracking-tight text-white md:text-5xl">{t('game.join_heading')}</h1>
                </div>

                <div className="flex flex-col items-center gap-8 rounded-3xl border border-slate-700 bg-slate-900/90 p-8 shadow-2xl md:flex-row">
                    <div className="rounded-2xl bg-white p-4">
                        <QRCodeSVG value={state.lobby.join_url} size={210} />
                    </div>
                    <div className="space-y-3 text-left">
                        <div className="text-sm font-medium text-slate-400 uppercase">{t('game.enter_at')}</div>
                        <div className="font-mono text-xl font-semibold text-indigo-300">{state.lobby.join_url.replace(/\?.*$/, '')}</div>
                        <div className="pt-2 text-sm font-medium text-slate-400 uppercase">{t('game.pin')}</div>
                        <div className="font-mono text-6xl font-black tracking-[0.2em] text-white">{state.pin}</div>
                    </div>
                </div>

                <div className="w-full max-w-4xl space-y-4">
                    <div className="inline-flex items-center gap-2 rounded-full bg-slate-800 px-5 py-2 text-lg font-semibold text-white">
                        <Users className="h-5 w-5 text-indigo-400" />
                        {t('game.players_in_room', { count: state.players_count })}
                    </div>
                    <div className="flex flex-wrap justify-center gap-3">
                        {state.lobby.players.map((p) => (
                            <span
                                key={p.id}
                                className="rounded-xl border border-indigo-500/40 bg-indigo-950/80 px-4 py-2 text-lg font-bold text-white shadow"
                            >
                                {p.nickname}
                            </span>
                        ))}
                    </div>
                </div>
            </div>
        );
    }

    if (state.phase === 'FINISHED') {
        return (
            <div className="flex flex-1 flex-col items-center justify-center gap-6 p-8 text-center">
                {state.quiz_cover_url && (
                    <img src={state.quiz_cover_url} alt={state.quiz_title ?? 'CD Quiz'} className="max-h-[42vh] rounded-2xl object-contain shadow-2xl" />
                )}
                <h1 className="text-4xl font-black text-white md:text-6xl">{state.quiz_title ?? 'CD Quiz'}</h1>
                <p className="text-2xl font-semibold text-indigo-200">{t('game.finished')}</p>
            </div>
        );
    }

    if ((state.phase === 'LEADERBOARD' || state.phase === 'PODIUM') && state.leaderboard) {
        const isPodium = state.phase === 'PODIUM';
        const top3 = state.leaderboard.slice(0, 3);
        // Provisional ranking shows Top 5 with total points + points earned in this round
        const displayedRows = isPodium ? state.leaderboard.slice(0, 10) : state.leaderboard.slice(0, 5);

        return (
            <div className="flex flex-1 flex-col items-center justify-center gap-8 p-8">
                <div className="flex items-center gap-3">
                    <Trophy className="h-10 w-10 text-amber-400" />
                    <h1 className="text-4xl font-black text-white md:text-5xl">
                        {isPodium ? t('game.podium') : `${t('game.leaderboard')} — Top 5`}
                    </h1>
                </div>

                {isPodium && top3.length > 0 && (
                    <div className="grid w-full max-w-3xl grid-cols-3 items-end gap-4 pt-4">
                        {[top3[1], top3[0], top3[2]].map((entry, idx) => {
                            if (!entry) return <div key={idx} />;
                            const heights = ['h-40 bg-slate-700', 'h-56 bg-amber-500 text-slate-950', 'h-32 bg-amber-800'];
                            return (
                                <div key={entry.player_id} className="flex flex-col items-center gap-2">
                                    <div className="text-xl font-extrabold text-white">{entry.nickname}</div>
                                    <div className="text-sm font-semibold text-indigo-300">{entry.score} pts</div>
                                    <div className={`flex w-full items-center justify-center rounded-t-2xl text-4xl font-black ${heights[idx]}`}>
                                        #{entry.rank}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}

                <div className="w-full max-w-3xl space-y-3">
                    {displayedRows.map((row) => (
                        <div
                            key={row.player_id}
                            className="flex items-center justify-between rounded-2xl border border-slate-700 bg-slate-900/90 px-6 py-4 text-white"
                        >
                            <div className="flex items-center gap-4">
                                <span className="w-10 text-2xl font-black text-indigo-400">#{row.rank}</span>
                                <span className="text-2xl font-bold">{row.nickname}</span>
                                {row.streak >= 2 && (
                                    <span className="inline-flex items-center gap-1 rounded-full bg-orange-500/20 px-3 py-1 text-sm font-bold text-orange-300">
                                        <Flame className="h-4 w-4" /> ×{row.streak}
                                    </span>
                                )}
                            </div>
                            <div className="flex items-center gap-5">
                                <span
                                    className={`rounded-full px-3 py-1 font-mono text-base font-bold ${
                                        row.delta > 0 ? 'bg-emerald-500/20 text-emerald-300' : 'bg-slate-800 text-slate-400'
                                    }`}
                                >
                                    +{row.delta}
                                </span>
                                <span className="font-mono text-2xl font-black">{row.score} pts</span>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        );
    }

    const q = state.question;
    if (!q) return null;

    // 3-second Intro screen before showing options or first clue
    if (state.phase === 'QUESTION_INTRO') {
        const introImageUrl = q.media?.type === 'image' ? q.media.url : state.quiz_cover_url;
        return (
            <div className="flex flex-1 flex-col items-center justify-center gap-8 p-8 text-center">
                <div className="rounded-full bg-indigo-600/30 px-6 py-2 text-lg font-bold tracking-wider text-indigo-200 uppercase">
                    {t('game.question_progress', { current: q.index + 1, total: q.total })}
                </div>

                {introImageUrl && <img src={introImageUrl} alt="" className="max-h-[42vh] rounded-2xl object-contain shadow-2xl" />}

                <h1 className="max-w-5xl text-4xl font-black text-white md:text-6xl">{q.prompt}</h1>

                <div className="h-3 w-full max-w-xl overflow-hidden rounded-full bg-slate-800">
                    <div className="h-full bg-indigo-500 transition-all duration-100" style={{ width: `${progressPct}%` }} />
                </div>
            </div>
        );
    }

    return (
        <div className="flex flex-1 flex-col justify-between gap-4 p-6 md:p-8">
            <div className="space-y-2">
                <div className="flex items-center justify-between text-base font-bold text-slate-300 md:text-lg">
                    <div className="flex items-center gap-3">
                        <span>{t('game.question_progress', { current: q.index + 1, total: q.total })}</span>
                        {q.type === 'clues' && state.phase === 'CLUE_ACTIVE' && q.total_clues > 0 && (
                            <span className="rounded-full bg-indigo-600/40 px-3 py-0.5 text-sm text-indigo-200">
                                {(q.current_clue_index ?? 0) + 1} / {q.total_clues}
                            </span>
                        )}
                    </div>
                    <div className="flex items-center gap-5">
                        <span>{t('game.answers_progress', { answered: state.answered_count, total: state.players_count })}</span>
                        {isTimed && (
                            <span className="rounded-full bg-indigo-600 px-5 py-1 font-mono text-2xl font-black text-white">
                                {remainingSeconds}s
                            </span>
                        )}
                    </div>
                </div>
                {isTimed && (
                    <div className="h-2.5 w-full overflow-hidden rounded-full bg-slate-800">
                        <div className="h-full bg-indigo-500 transition-all duration-100" style={{ width: `${progressPct}%` }} />
                    </div>
                )}
            </div>

            {/* EVALUATING: immediately reveal correct answer text and/or solution image (never "Evaluando respuestas") */}
            {state.phase === 'EVALUATING' ? (
                <div className="flex flex-1 flex-col items-center justify-center gap-6 text-center">
                    <h2 className="max-w-5xl text-2xl font-bold text-slate-300 md:text-3xl">{q.prompt}</h2>

                    {state.solution?.answer_image_url && (
                        <img
                            src={state.solution.answer_image_url}
                            alt=""
                            className="max-h-[58vh] max-w-full rounded-2xl object-contain shadow-2xl"
                        />
                    )}

                    {(state.solution?.answer_text || (state.solution?.accepted_answers && state.solution.accepted_answers.length > 0)) && (
                        <div className="rounded-2xl border-2 border-emerald-400/60 bg-emerald-500/20 px-10 py-5 text-3xl font-black text-emerald-200 shadow-xl md:text-5xl">
                            {state.solution.answer_text || state.solution.accepted_answers[0]}
                        </div>
                    )}
                </div>
            ) : (
                <div className="flex flex-1 flex-col items-center justify-center gap-4 text-center">
                    <h2
                        key={q.type === 'clues' ? `clue-heading-${q.current_clue_index ?? 0}` : `q-heading-${q.index}`}
                        className={`max-w-5xl font-extrabold text-white ${
                            q.type === 'clues' ? 'text-2xl md:text-3xl' : 'text-3xl md:text-5xl'
                        }`}
                    >
                        {q.type === 'clues' && state.phase === 'CLUE_ACTIVE' && (q.current_clue_index ?? 0) > 0
                            ? t('game.next_clue')
                            : q.prompt}
                    </h2>

                    {q.media && <MediaPlayer media={q.media} large={q.type === 'text'} />}

                    {/* CLUE_ACTIVE: show ONLY the current clue (replaces previous) with maximum image size */}
                    {q.type === 'clues' && q.current_clue && (
                        <div className="flex w-full flex-1 flex-col items-center justify-center gap-4">
                            {q.current_clue.media && <MediaPlayer media={q.current_clue.media} large />}
                            {q.current_clue.text && (
                                <p className="max-w-4xl text-2xl font-bold text-indigo-100 md:text-4xl">{q.current_clue.text}</p>
                            )}
                        </div>
                    )}

                    {state.phase === 'QUESTION_RESULTS' && state.results && (
                        <div className="w-full max-w-4xl space-y-4">
                            <div className="flex justify-center gap-6 text-xl font-bold">
                                <span className="text-emerald-400">
                                    {t('game.correct')}: {state.results.correct_count}
                                </span>
                                <span className="text-rose-400">
                                    {t('game.incorrect')}: {state.results.incorrect_count}
                                </span>
                            </div>
                            {state.solution?.answer_image_url && (
                                <img
                                    src={state.solution.answer_image_url}
                                    alt=""
                                    className="mx-auto max-h-[45vh] rounded-2xl object-contain shadow-2xl"
                                />
                            )}
                            {q.type !== 'choice' && state.results.accepted_answers.length > 0 && (
                                <div className="rounded-2xl border border-emerald-500/50 bg-emerald-500/15 p-5 text-2xl font-extrabold text-emerald-300">
                                    {state.results.accepted_answers.join(' / ')}
                                </div>
                            )}
                        </div>
                    )}
                </div>
            )}

            {q.type === 'choice' && q.options && (
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    {q.options.map((opt) => {
                        const dist = state.results?.distribution.find((d) => d.id === opt.id);
                        const isResultPhase = state.phase === 'QUESTION_RESULTS';
                        const dimmed = isResultPhase && !dist?.is_correct;

                        return (
                            <div
                                key={opt.id}
                                className={`flex items-center justify-between rounded-2xl border-2 px-6 py-5 text-2xl font-bold shadow-lg transition ${COLOR_STYLES[opt.color]} ${dimmed ? 'opacity-35' : ''}`}
                            >
                                <div className="flex items-center gap-4">
                                    <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-black/25 text-2xl font-black">
                                        {opt.label}
                                    </span>
                                    <span>{opt.text}</span>
                                </div>
                                {isResultPhase && dist && (
                                    <div className="flex items-center gap-2 text-xl font-black">
                                        {dist.is_correct && <CheckCircle2 className="h-7 w-7" />}
                                        <span>{dist.count}</span>
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

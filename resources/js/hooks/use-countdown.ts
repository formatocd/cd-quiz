import { useEffect, useRef, useState } from 'react';

interface UseCountdownOptions {
    phaseStartedAt: string | null;
    durationMs: number | null;
    clockOffsetMs: number;
    phaseKey: string;
    graceMs?: number;
    onExpire?: () => void;
}

export function useCountdown({ phaseStartedAt, durationMs, clockOffsetMs, phaseKey, graceMs = 600, onExpire }: UseCountdownOptions) {
    const [remainingMs, setRemainingMs] = useState<number>(durationMs ?? 0);
    const expiredKeyRef = useRef<string | null>(null);

    useEffect(() => {
        if (!phaseStartedAt || !durationMs) {
            setRemainingMs(0);
            return;
        }

        const startMs = Date.parse(phaseStartedAt);
        if (Number.isNaN(startMs)) {
            setRemainingMs(0);
            return;
        }

        const update = () => {
            const serverNow = Date.now() + clockOffsetMs;
            const elapsed = serverNow - startMs;
            const left = Math.max(0, durationMs - elapsed);
            setRemainingMs(left);

            if (onExpire && elapsed >= durationMs + graceMs && expiredKeyRef.current !== phaseKey) {
                expiredKeyRef.current = phaseKey;
                onExpire();
            }
        };

        update();
        const id = window.setInterval(update, 100);

        return () => window.clearInterval(id);
    }, [phaseStartedAt, durationMs, clockOffsetMs, phaseKey, graceMs, onExpire]);

    const remainingSeconds = Math.ceil(remainingMs / 1000);
    const progressPct = durationMs && durationMs > 0 ? Math.max(0, Math.min(100, (remainingMs / durationMs) * 100)) : 0;

    return { remainingMs, remainingSeconds, progressPct };
}

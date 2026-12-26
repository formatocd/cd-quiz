import { type SharedData } from '@/types';
import { type GameRole } from '@/types/game';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

export type ConnectionStatus = 'connected' | 'reconnecting' | 'disconnected';

interface UseGameSessionOptions<T> {
    pin: string;
    role: GameRole;
    playerToken?: string | null;
    stageToken?: string | null;
    enabled?: boolean;
    initialState?: T | null;
}

export function useGameSession<T extends { version?: number; server_now?: string; phase?: string }>({
    pin,
    role,
    playerToken = null,
    stageToken = null,
    enabled = true,
    initialState = null,
}: UseGameSessionOptions<T>) {
    const { realtime } = usePage<SharedData>().props;
    const intervalMs = realtime?.polling_interval_ms ?? 1200;

    const [state, setState] = useState<T | null>(initialState);
    const [connectionStatus, setConnectionStatus] = useState<ConnectionStatus>('reconnecting');
    const [clockOffsetMs, setClockOffsetMs] = useState<number>(0);
    const [errorStatus, setErrorStatus] = useState<number | null>(null);

    const versionRef = useRef<number | null>(initialState?.version ?? null);
    const abortRef = useRef<AbortController | null>(null);

    const applySnapshot = useCallback((next: T) => {
        if (typeof next.version === 'number') {
            versionRef.current = next.version;
        }
        if (next.server_now) {
            const parsed = Date.parse(next.server_now);
            if (!Number.isNaN(parsed)) {
                setClockOffsetMs(parsed - Date.now());
            }
        }
        setState(next);
        setConnectionStatus('connected');
        setErrorStatus(null);
    }, []);

    const pollOnce = useCallback(
        async (forceFull = false) => {
            if (!enabled || !pin) return;

            abortRef.current?.abort();
            const controller = new AbortController();
            abortRef.current = controller;

            const params = new URLSearchParams({ role });
            if (!forceFull && versionRef.current !== null) {
                params.set('v', String(versionRef.current));
            }
            if (stageToken) {
                params.set('stage_token', stageToken);
            }

            const headers: Record<string, string> = { Accept: 'application/json' };
            if (playerToken) {
                headers['X-Player-Token'] = playerToken;
            }
            if (stageToken) {
                headers['X-Stage-Token'] = stageToken;
            }

            try {
                const res = await fetch(`/api/sessions/${encodeURIComponent(pin)}/state?${params.toString()}`, {
                    method: 'GET',
                    headers,
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                if (res.status === 204) {
                    setConnectionStatus('connected');
                    return;
                }

                if (!res.ok) {
                    setErrorStatus(res.status);
                    setConnectionStatus(res.status === 401 || res.status === 403 || res.status === 404 ? 'disconnected' : 'reconnecting');
                    return;
                }

                const json = (await res.json()) as T;
                applySnapshot(json);
            } catch (err) {
                if ((err as Error).name !== 'AbortError') {
                    setConnectionStatus('reconnecting');
                }
            }
        },
        [enabled, pin, role, playerToken, stageToken, applySnapshot],
    );

    useEffect(() => {
        if (!enabled || !pin) return;

        pollOnce(true);

        const timer = window.setInterval(() => {
            if (state?.phase === 'FINISHED') return;
            pollOnce(false);
        }, Math.max(500, intervalMs));

        return () => {
            window.clearInterval(timer);
            abortRef.current?.abort();
        };
    }, [enabled, pin, intervalMs, pollOnce, state?.phase]);

    return {
        state,
        setState: applySnapshot,
        connectionStatus,
        clockOffsetMs,
        errorStatus,
        refresh: () => pollOnce(true),
    };
}

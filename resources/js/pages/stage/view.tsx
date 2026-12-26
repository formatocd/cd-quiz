import { StageContent } from '@/components/game/stage-content';
import { useGameSession } from '@/hooks/use-game-session';
import { type StageSnapshot } from '@/types/game';
import { Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';

interface Props {
    pin: string;
    stageToken: string;
}

export default function StageView({ pin, stageToken }: Props) {
    const { state, clockOffsetMs, errorStatus } = useGameSession<StageSnapshot>({
        pin,
        role: 'stage',
        stageToken: stageToken || null,
    });

    if (errorStatus === 403 || errorStatus === 404) {
        return (
            <div className="flex min-h-screen items-center justify-center bg-slate-950 p-8 text-center text-white">
                <Head title={`Proyección ${pin} — CD Quiz`} />
                <div>
                    <h1 className="text-3xl font-bold">Proyección no disponible</h1>
                    <p className="mt-2 text-slate-400">Verifica el enlace de proyección o inicia sesión como Host.</p>
                </div>
            </div>
        );
    }

    if (!state) {
        return (
            <div className="flex min-h-screen items-center justify-center bg-slate-950 text-white">
                <Head title={`Proyección ${pin} — CD Quiz`} />
                <LoaderCircle className="h-12 w-12 animate-spin text-indigo-400" />
            </div>
        );
    }

    return (
        <div className="flex min-h-screen flex-col bg-gradient-to-br from-slate-950 via-indigo-950 to-slate-950 text-white">
            <Head title={`Proyección ${pin} — CD Quiz`} />
            <StageContent state={state} clockOffsetMs={clockOffsetMs} />
        </div>
    );
}

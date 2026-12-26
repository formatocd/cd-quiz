import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { Head, router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Props {
    initialPin: string;
}

export default function PlayerJoin({ initialPin }: Props) {
    const { t } = useTranslation();
    const [pin, setPin] = useState(initialPin.replace(/\D/g, '').slice(0, 6));
    const [nickname, setNickname] = useState(() => window.localStorage.getItem('cdquiz_last_nickname') ?? '');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const submit: FormEventHandler = async (e) => {
        e.preventDefault();
        setLoading(true);
        setError(null);

        try {
            const res = await fetch('/api/sessions/join', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ pin: pin.trim(), nickname: nickname.trim() }),
            });

            const json = await res.json();
            if (!res.ok) {
                const firstErr = json.errors ? (Object.values(json.errors)[0] as string[])?.[0] : json.message;
                setError(firstErr ?? 'No se pudo entrar en la sala.');
                return;
            }

            window.localStorage.setItem('cdquiz_last_nickname', nickname.trim());
            window.localStorage.setItem(`cdquiz_player_${json.pin}`, json.reconnect_token);
            router.visit(`/play/${json.pin}`);
        } catch {
            setError('Error de conexión con el servidor.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="flex min-h-screen flex-col items-center justify-center bg-slate-950 px-4 py-8 text-white">
            <Head title={`${t('nav.join')} — CD Quiz`} />

            <div className="absolute top-4 right-4">
                <LanguageSwitcher className="h-9 w-[130px] border-slate-700 bg-slate-900 text-white" />
            </div>

            <Card className="w-full max-w-md border-slate-800 bg-slate-900 text-white shadow-2xl">
                <CardHeader className="text-center">
                    <CardTitle className="text-3xl font-black tracking-tight">CD Quiz</CardTitle>
                    <CardDescription className="text-slate-400">{t('game.join_subtitle')}</CardDescription>
                </CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="space-y-5">
                        <div className="grid gap-2">
                            <Label htmlFor="pin" className="text-slate-200">
                                {t('game.pin')}
                            </Label>
                            <Input
                                id="pin"
                                inputMode="numeric"
                                pattern="\d{6}"
                                maxLength={6}
                                required
                                value={pin}
                                onChange={(e) => setPin(e.target.value.replace(/\D/g, '').slice(0, 6))}
                                placeholder="000000"
                                className="h-14 border-slate-700 bg-slate-950 text-center font-mono text-3xl font-black tracking-[0.3em] text-white"
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="nickname" className="text-slate-200">
                                {t('game.nickname')}
                            </Label>
                            <Input
                                id="nickname"
                                maxLength={60}
                                required
                                value={nickname}
                                onChange={(e) => setNickname(e.target.value)}
                                placeholder={t('game.nickname_placeholder')}
                                className="h-12 border-slate-700 bg-slate-950 text-lg text-white"
                            />
                        </div>

                        {error && (
                            <div className="rounded-lg border border-rose-500/40 bg-rose-500/15 p-3 text-center text-sm font-medium text-rose-200">
                                {error}
                            </div>
                        )}

                        <Button type="submit" disabled={loading || pin.length !== 6} className="h-14 w-full text-lg font-bold">
                            {loading && <LoaderCircle className="mr-2 h-5 w-5 animate-spin" />}
                            {t('game.join')}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>
    );
}

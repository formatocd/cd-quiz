import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Gamepad2, LayoutDashboard, LogIn, Sparkles, UserPlus } from 'lucide-react';

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;
    const { t } = useTranslation();

    return (
        <div className="flex min-h-screen flex-col bg-gradient-to-br from-slate-950 via-indigo-950 to-slate-950 text-white">
            <Head title="CD Quiz" />

            <header className="mx-auto flex w-full max-w-6xl items-center justify-between px-6 py-5">
                <div className="flex items-center gap-2 text-xl font-black tracking-tight">
                    <Sparkles className="h-6 w-6 text-indigo-400" />
                    <span>CD Quiz</span>
                </div>

                <div className="flex items-center gap-3">
                    <LanguageSwitcher className="h-9 w-[130px] border-slate-700 bg-slate-900 text-white" />
                    {auth.user ? (
                        <Button asChild>
                            <Link href="/dashboard">
                                <LayoutDashboard className="mr-2 h-4 w-4" />
                                {t('nav.dashboard')}
                            </Link>
                        </Button>
                    ) : (
                        <>
                            <Button variant="ghost" className="text-white hover:bg-white/10" asChild>
                                <Link href="/login">
                                    <LogIn className="mr-2 h-4 w-4" />
                                    {t('nav.login')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href="/register">
                                    <UserPlus className="mr-2 h-4 w-4" />
                                    {t('nav.register')}
                                </Link>
                            </Button>
                        </>
                    )}
                </div>
            </header>

            <main className="mx-auto flex flex-1 max-w-4xl flex-col items-center justify-center gap-8 px-6 text-center">
                <div className="inline-flex items-center gap-2 rounded-full border border-indigo-400/30 bg-indigo-500/10 px-4 py-1.5 text-xs font-semibold tracking-wider text-indigo-200 uppercase">
                    Live Interactive Quizzes
                </div>

                <h1 className="text-5xl font-black tracking-tight md:text-6xl">CD Quiz</h1>

                <p className="max-w-2xl text-lg text-slate-300">
                    {t('quizzes.subtitle')}
                </p>

                <div className="flex flex-wrap items-center justify-center gap-4 pt-2">
                    <Button size="lg" className="h-14 px-8 text-lg font-bold" asChild>
                        <Link href="/join">
                            <Gamepad2 className="mr-2 h-5 w-5" />
                            {t('nav.join')}
                        </Link>
                    </Button>

                    {auth.user ? (
                        <Button size="lg" variant="outline" className="h-14 border-slate-600 bg-transparent px-8 text-lg text-white hover:bg-white/10" asChild>
                            <Link href="/quizzes">{t('nav.quizzes')}</Link>
                        </Button>
                    ) : (
                        <Button size="lg" variant="outline" className="h-14 border-slate-600 bg-transparent px-8 text-lg text-white hover:bg-white/10" asChild>
                            <Link href="/login">{t('nav.login')}</Link>
                        </Button>
                    )}
                </div>
            </main>
        </div>
    );
}

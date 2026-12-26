import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { BarChart3, Download, FileSpreadsheet } from 'lucide-react';

interface HistorySessionRow {
    id: number;
    pin: string;
    quiz_title: string;
    screen_mode: 'single' | 'dual';
    offline_mode: boolean;
    players_count: number;
    questions_count: number;
    finished_at: string | null;
}

interface Props {
    sessions: {
        data: HistorySessionRow[];
    };
}

export default function HistoryIndex({ sessions }: Props) {
    const { t } = useTranslation();
    const breadcrumbs: BreadcrumbItem[] = [{ title: t('history.title'), href: '/history' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('history.title')} — CD Quiz`} />

            <div className="space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">{t('history.title')}</h1>
                    <p className="text-muted-foreground text-sm">{t('history.subtitle')}</p>
                </div>

                {sessions.data.length === 0 ? (
                    <Card>
                        <CardContent className="text-muted-foreground py-12 text-center text-sm">{t('history.empty')}</CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('history.finished_sessions')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="text-muted-foreground border-b text-xs uppercase">
                                        <tr>
                                            <th className="py-3 pr-4">Quiz</th>
                                            <th className="py-3 pr-4">PIN</th>
                                            <th className="py-3 pr-4">Modo</th>
                                            <th className="py-3 pr-4">Jugadores</th>
                                            <th className="py-3 pr-4">Fecha</th>
                                            <th className="py-3 text-right">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {sessions.data.map((s) => (
                                            <tr key={s.id} className="hover:bg-muted/40">
                                                <td className="py-3 pr-4 font-medium">{s.quiz_title}</td>
                                                <td className="py-3 pr-4 font-mono">{s.pin}</td>
                                                <td className="py-3 pr-4">
                                                    <div className="flex gap-1">
                                                        <Badge variant="secondary">{s.screen_mode === 'dual' ? '2 pantallas' : '1 pantalla'}</Badge>
                                                        {s.offline_mode && <Badge variant="outline">Sin conexión</Badge>}
                                                    </div>
                                                </td>
                                                <td className="py-3 pr-4">{s.players_count}</td>
                                                <td className="text-muted-foreground py-3 pr-4 text-xs">
                                                    {s.finished_at ? new Date(s.finished_at).toLocaleString() : '—'}
                                                </td>
                                                <td className="py-3 text-right">
                                                    <div className="inline-flex gap-1">
                                                        <Button size="sm" variant="outline" asChild>
                                                            <Link href={`/history/${s.id}`}>
                                                                <BarChart3 className="mr-1 h-3.5 w-3.5" />
                                                                Estadísticas
                                                            </Link>
                                                        </Button>
                                                        <Button size="sm" variant="ghost" title="Exportar CSV" asChild>
                                                            <a href={`/history/${s.id}/export?format=csv`}>
                                                                <Download className="h-4 w-4" />
                                                            </a>
                                                        </Button>
                                                        <Button size="sm" variant="ghost" title="Exportar Excel (.xlsx)" asChild>
                                                            <a href={`/history/${s.id}/export?format=xlsx`}>
                                                                <FileSpreadsheet className="h-4 w-4" />
                                                            </a>
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}

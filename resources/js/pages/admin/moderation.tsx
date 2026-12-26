import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { EyeOff, Search, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ModerationRow {
    id: number;
    title: string;
    status: string;
    visibility: string;
    questions_count: number;
    author_name: string;
    author_email: string;
}

interface Props {
    quizzes: { data: ModerationRow[] };
    filters: { search: string };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Administración', href: '/admin/users' },
    { title: 'Moderación', href: '/admin/moderation' },
];

export default function AdminModeration({ quizzes, filters }: Props) {
    const { flash } = usePage<SharedData>().props;
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.search ?? '');

    const handleSearch: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/admin/moderation', { search }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('admin.moderation_title')} — CD Quiz`} />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">{t('admin.moderation_title')}</h1>
                        <p className="text-muted-foreground text-sm">{t('admin.moderation_subtitle')}</p>
                    </div>
                    <form onSubmit={handleSearch} className="flex w-full max-w-xs gap-2">
                        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('common.search')} />
                        <Button type="submit" variant="secondary" size="icon">
                            <Search className="h-4 w-4" />
                        </Button>
                    </form>
                </div>

                {flash?.success && (
                    <div className="rounded-md border border-emerald-500/40 bg-emerald-500/10 p-3 text-sm text-emerald-700 dark:text-emerald-300">
                        {flash.success}
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Quizzes con visibilidad pública</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-muted-foreground border-b text-xs uppercase">
                                    <tr>
                                        <th className="py-3 pr-4">Quiz</th>
                                        <th className="py-3 pr-4">Autor</th>
                                        <th className="py-3 pr-4">Estado</th>
                                        <th className="py-3 pr-4">Preguntas</th>
                                        <th className="py-3 text-right">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {quizzes.data.map((quiz) => (
                                        <tr key={quiz.id} className="hover:bg-muted/40">
                                            <td className="py-3 pr-4 font-medium">{quiz.title}</td>
                                            <td className="py-3 pr-4">
                                                <div>{quiz.author_name}</div>
                                                <div className="text-muted-foreground text-xs">{quiz.author_email}</div>
                                            </td>
                                            <td className="py-3 pr-4">
                                                <Badge variant={quiz.status === 'published' ? 'default' : 'secondary'}>{quiz.status}</Badge>
                                            </td>
                                            <td className="py-3 pr-4">{quiz.questions_count}</td>
                                            <td className="py-3 text-right">
                                                <div className="inline-flex gap-1">
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => router.post(`/admin/moderation/${quiz.id}/unpublish`)}
                                                    >
                                                        <EyeOff className="mr-1 h-3.5 w-3.5" />
                                                        {t('admin.unpublish')}
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (window.confirm(`¿Eliminar definitivamente "${quiz.title}"?`)) {
                                                                router.delete(`/admin/moderation/${quiz.id}`);
                                                            }
                                                        }}
                                                    >
                                                        <Trash2 className="h-4 w-4 text-destructive" />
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
            </div>
        </AppLayout>
    );
}

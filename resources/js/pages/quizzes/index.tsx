import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Copy, Download, Edit, Play, Plus, Trash2, Upload } from 'lucide-react';
import { ChangeEvent, useRef } from 'react';

interface QuizListItem {
    id: number;
    title: string;
    description: string | null;
    cover_image_url: string | null;
    status: 'draft' | 'published';
    visibility: 'private' | 'public';
    questions_count: number;
    tags: string[];
    updated_at: string | null;
}

interface Props {
    quizzes: {
        data: QuizListItem[];
    };
}

export default function QuizzesIndex({ quizzes }: Props) {
    const { flash } = usePage<SharedData>().props;
    const { t } = useTranslation();
    const importRef = useRef<HTMLInputElement>(null);

    const breadcrumbs: BreadcrumbItem[] = [{ title: t('quizzes.title'), href: '/quizzes' }];

    const handleImport = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;

        router.post(
            '/quizzes/import',
            { file },
            {
                forceFormData: true,
                onFinish: () => {
                    if (importRef.current) importRef.current.value = '';
                },
            },
        );
    };

    const handleDuplicate = (id: number) => {
        router.post(`/quizzes/${id}/duplicate`);
    };

    const handleDelete = (quiz: QuizListItem) => {
        if (!window.confirm(`${t('common.delete')} "${quiz.title}"?`)) return;
        router.delete(`/quizzes/${quiz.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('quizzes.title')} — CD Quiz`} />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">{t('quizzes.title')}</h1>
                        <p className="text-muted-foreground text-sm">{t('quizzes.subtitle')}</p>
                    </div>
                    <div className="flex gap-2">
                        <input ref={importRef} type="file" accept=".zip,.json" className="hidden" onChange={handleImport} />
                        <Button type="button" variant="outline" onClick={() => importRef.current?.click()}>
                            <Upload className="mr-2 h-4 w-4" />
                            {t('quizzes.import')}
                        </Button>
                        <Button asChild>
                            <Link href="/quizzes/create">
                                <Plus className="mr-2 h-4 w-4" />
                                {t('quizzes.new')}
                            </Link>
                        </Button>
                    </div>
                </div>

                {flash?.success && (
                    <div className="rounded-md border border-emerald-500/40 bg-emerald-500/10 p-3 text-sm text-emerald-700 dark:text-emerald-300">
                        {flash.success}
                    </div>
                )}

                {quizzes.data.length === 0 ? (
                    <Card>
                        <CardContent className="py-12 text-center">
                            <p className="text-muted-foreground mb-4 text-sm">{t('quizzes.empty')}</p>
                            <Button asChild>
                                <Link href="/quizzes/create">{t('quizzes.create_first')}</Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {quizzes.data.map((quiz) => (
                            <Card key={quiz.id} className="flex flex-col justify-between overflow-hidden">
                                <div>
                                    {quiz.cover_image_url && (
                                        <img src={quiz.cover_image_url} alt={quiz.title} className="h-36 w-full object-cover" />
                                    )}
                                    <CardHeader>
                                        <div className="flex items-start justify-between gap-2">
                                            <CardTitle className="line-clamp-2 text-lg">{quiz.title}</CardTitle>
                                            <div className="flex shrink-0 gap-1">
                                                <Badge variant={quiz.status === 'published' ? 'default' : 'secondary'}>
                                                    {quiz.status === 'published' ? t('quizzes.published') : t('quizzes.draft')}
                                                </Badge>
                                                <Badge variant="outline">
                                                    {quiz.visibility === 'public' ? t('quizzes.public') : t('quizzes.private')}
                                                </Badge>
                                            </div>
                                        </div>
                                        {quiz.description && <CardDescription className="line-clamp-2">{quiz.description}</CardDescription>}
                                    </CardHeader>
                                </div>
                                <CardContent className="space-y-4">
                                    <div className="text-muted-foreground text-xs">
                                        {t('quizzes.questions_count', { count: quiz.questions_count })}
                                    </div>
                                    {quiz.tags.length > 0 && (
                                        <div className="flex flex-wrap gap-1">
                                            {quiz.tags.map((tag) => (
                                                <Badge key={tag} variant="secondary" className="text-xs">
                                                    #{tag}
                                                </Badge>
                                            ))}
                                        </div>
                                    )}
                                    <div className="flex flex-wrap items-center gap-1 border-t pt-3">
                                        {quiz.status === 'published' && (
                                            <Button size="sm" asChild>
                                                <Link href={`/host/launch/${quiz.id}`}>
                                                    <Play className="mr-1 h-3.5 w-3.5" />
                                                    {t('quizzes.launch')}
                                                </Link>
                                            </Button>
                                        )}
                                        <Button size="sm" variant="outline" asChild>
                                            <Link href={`/quizzes/${quiz.id}/edit`}>
                                                <Edit className="mr-1 h-3.5 w-3.5" />
                                                {t('common.edit')}
                                            </Link>
                                        </Button>
                                        <Button size="sm" variant="ghost" title={t('quizzes.duplicate')} onClick={() => handleDuplicate(quiz.id)}>
                                            <Copy className="h-3.5 w-3.5" />
                                        </Button>
                                        <Button size="sm" variant="ghost" title={t('quizzes.export')} asChild>
                                            <a href={`/quizzes/${quiz.id}/export`}>
                                                <Download className="h-3.5 w-3.5" />
                                            </a>
                                        </Button>
                                        <Button size="sm" variant="ghost" title={t('common.delete')} onClick={() => handleDelete(quiz)}>
                                            <Trash2 className="h-3.5 w-3.5 text-destructive" />
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Copy, Download, Play, Search, X } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface PublicQuizItem {
    id: number;
    title: string;
    description: string | null;
    cover_image_url: string | null;
    author: string;
    questions_count: number;
    tags: Array<{ name: string; slug: string }>;
}

interface Props {
    quizzes: {
        data: PublicQuizItem[];
    };
    tags: Array<{ name: string; slug: string }>;
    filters: {
        search: string;
        tag: string;
    };
}

export default function ExploreQuizzes({ quizzes, tags, filters }: Props) {
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.search ?? '');

    const breadcrumbs: BreadcrumbItem[] = [{ title: t('explore.title'), href: '/explore' }];

    const applyFilter = (nextSearch: string, nextTag: string) => {
        router.get('/explore', { search: nextSearch || undefined, tag: nextTag || undefined }, { preserveState: true, replace: true });
    };

    const handleSearch: FormEventHandler = (e) => {
        e.preventDefault();
        applyFilter(search, filters.tag);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('explore.title')} — CD Quiz`} />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">{t('explore.title')}</h1>
                        <p className="text-muted-foreground text-sm">{t('explore.subtitle')}</p>
                    </div>
                    <form onSubmit={handleSearch} className="flex w-full max-w-sm gap-2">
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder={t('explore.search_placeholder')}
                        />
                        <Button type="submit" variant="secondary" size="icon">
                            <Search className="h-4 w-4" />
                        </Button>
                    </form>
                </div>

                {tags.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2">
                        {tags.map((tag) => {
                            const active = filters.tag === tag.slug;
                            return (
                                <button key={tag.slug} type="button" onClick={() => applyFilter(search, active ? '' : tag.slug)}>
                                    <Badge variant={active ? 'default' : 'secondary'}>
                                        #{tag.name}
                                        {active && <X className="ml-1 h-3 w-3" />}
                                    </Badge>
                                </button>
                            );
                        })}
                    </div>
                )}

                {quizzes.data.length === 0 ? (
                    <Card>
                        <CardContent className="text-muted-foreground py-12 text-center text-sm">{t('explore.empty')}</CardContent>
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
                                        <CardTitle className="line-clamp-2 text-lg">{quiz.title}</CardTitle>
                                        <CardDescription>
                                            {t('explore.by_author', { author: quiz.author })} ·{' '}
                                            {t('quizzes.questions_count', { count: quiz.questions_count })}
                                        </CardDescription>
                                    </CardHeader>
                                </div>
                                <CardContent className="space-y-4">
                                    {quiz.description && <p className="text-muted-foreground line-clamp-2 text-sm">{quiz.description}</p>}
                                    <div className="flex flex-wrap gap-1">
                                        {quiz.tags.map((tagItem) => (
                                            <Badge key={tagItem.slug} variant="outline" className="text-xs">
                                                #{tagItem.name}
                                            </Badge>
                                        ))}
                                    </div>
                                    <div className="flex items-center gap-2 border-t pt-3">
                                        <Button size="sm" asChild>
                                            <Link href={`/host/launch/${quiz.id}`}>
                                                <Play className="mr-1 h-3.5 w-3.5" />
                                                {t('quizzes.launch')}
                                            </Link>
                                        </Button>
                                        <Button size="sm" variant="outline" onClick={() => router.post(`/quizzes/${quiz.id}/duplicate`)}>
                                            <Copy className="mr-1 h-3.5 w-3.5" />
                                            {t('quizzes.duplicate')}
                                        </Button>
                                        <Button size="sm" variant="ghost" asChild>
                                            <a href={`/quizzes/${quiz.id}/export`}>
                                                <Download className="mr-1 h-3.5 w-3.5" />
                                                {t('quizzes.export')}
                                            </a>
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

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { FormEventHandler } from 'react';

interface SystemSettingsPayload {
    max_questions_per_quiz: number;
    max_clues_per_question: number;
    max_prompt_length: number;
    max_option_length: number;
    max_answer_length: number;
    max_media_size_kb: number;
    allowed_media_mimes: string[];
    max_players_per_session: number;
    polling_interval_ms: number;
    grace_margin_ms: number;
}

interface Props {
    settings: SystemSettingsPayload;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Administración', href: '/admin/users' },
    { title: 'Límites globales', href: '/admin/settings' },
];

export default function AdminSettings({ settings }: Props) {
    const { flash } = usePage<SharedData>().props;
    const { t } = useTranslation();

    const form = useForm({
        ...settings,
        allowed_media_mimes_text: settings.allowed_media_mimes.join(', '),
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        const mimes = form.data.allowed_media_mimes_text
            .split(',')
            .map((m) => m.trim())
            .filter(Boolean);

        form.transform((current) => ({
            max_questions_per_quiz: Number(current.max_questions_per_quiz),
            max_clues_per_question: Number(current.max_clues_per_question),
            max_prompt_length: Number(current.max_prompt_length),
            max_option_length: Number(current.max_option_length),
            max_answer_length: Number(current.max_answer_length),
            max_media_size_kb: Number(current.max_media_size_kb),
            allowed_media_mimes: mimes,
            max_players_per_session: Number(current.max_players_per_session),
            polling_interval_ms: Number(current.polling_interval_ms),
            grace_margin_ms: Number(current.grace_margin_ms),
        }));

        form.put('/admin/settings', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('admin.settings_title')} — CD Quiz`} />

            <div className="max-w-4xl space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">{t('admin.settings_title')}</h1>
                    <p className="text-muted-foreground text-sm">{t('admin.settings_subtitle')}</p>
                </div>

                {flash?.success && (
                    <div className="rounded-md border border-emerald-500/40 bg-emerald-500/10 p-3 text-sm text-emerald-700 dark:text-emerald-300">
                        {flash.success}
                    </div>
                )}

                <form onSubmit={submit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Quizzes y textos</CardTitle>
                            <CardDescription>Límites aplicados en el editor y en la importación de paquetes.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="max_questions_per_quiz">Máximo de preguntas por quiz</Label>
                                <Input
                                    id="max_questions_per_quiz"
                                    type="number"
                                    min={1}
                                    value={form.data.max_questions_per_quiz}
                                    onChange={(e) => form.setData('max_questions_per_quiz', Number(e.target.value))}
                                />
                                <InputError message={form.errors.max_questions_per_quiz} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="max_clues_per_question">Máximo de pistas en Adivina con pistas</Label>
                                <Input
                                    id="max_clues_per_question"
                                    type="number"
                                    min={1}
                                    value={form.data.max_clues_per_question}
                                    onChange={(e) => form.setData('max_clues_per_question', Number(e.target.value))}
                                />
                                <InputError message={form.errors.max_clues_per_question} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="max_prompt_length">Longitud máxima del enunciado</Label>
                                <Input
                                    id="max_prompt_length"
                                    type="number"
                                    min={50}
                                    value={form.data.max_prompt_length}
                                    onChange={(e) => form.setData('max_prompt_length', Number(e.target.value))}
                                />
                                <InputError message={form.errors.max_prompt_length} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="max_option_length">Longitud máxima de opciones</Label>
                                <Input
                                    id="max_option_length"
                                    type="number"
                                    min={20}
                                    value={form.data.max_option_length}
                                    onChange={(e) => form.setData('max_option_length', Number(e.target.value))}
                                />
                                <InputError message={form.errors.max_option_length} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="max_answer_length">Longitud máxima de respuestas de texto</Label>
                                <Input
                                    id="max_answer_length"
                                    type="number"
                                    min={20}
                                    value={form.data.max_answer_length}
                                    onChange={(e) => form.setData('max_answer_length', Number(e.target.value))}
                                />
                                <InputError message={form.errors.max_answer_length} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Multimedia y partidas en directo</CardTitle>
                            <CardDescription>Parámetros de subidas y rendimiento en salas simultáneas.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="max_media_size_kb">Tamaño máximo multimedia (KB)</Label>
                                <Input
                                    id="max_media_size_kb"
                                    type="number"
                                    min={128}
                                    value={form.data.max_media_size_kb}
                                    onChange={(e) => form.setData('max_media_size_kb', Number(e.target.value))}
                                />
                                <InputError message={form.errors.max_media_size_kb} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="max_players_per_session">Máximo de jugadores por sala</Label>
                                <Input
                                    id="max_players_per_session"
                                    type="number"
                                    min={2}
                                    value={form.data.max_players_per_session}
                                    onChange={(e) => form.setData('max_players_per_session', Number(e.target.value))}
                                />
                                <InputError message={form.errors.max_players_per_session} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="polling_interval_ms">Intervalo de polling (ms)</Label>
                                <Input
                                    id="polling_interval_ms"
                                    type="number"
                                    min={500}
                                    value={form.data.polling_interval_ms}
                                    onChange={(e) => form.setData('polling_interval_ms', Number(e.target.value))}
                                />
                                <InputError message={form.errors.polling_interval_ms} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="grace_margin_ms">Margen de gracia de red (ms)</Label>
                                <Input
                                    id="grace_margin_ms"
                                    type="number"
                                    min={0}
                                    value={form.data.grace_margin_ms}
                                    onChange={(e) => form.setData('grace_margin_ms', Number(e.target.value))}
                                />
                                <InputError message={form.errors.grace_margin_ms} />
                            </div>
                            <div className="grid gap-2 sm:col-span-2">
                                <Label htmlFor="allowed_media_mimes_text">Tipos MIME permitidos (separados por comas)</Label>
                                <Input
                                    id="allowed_media_mimes_text"
                                    value={form.data.allowed_media_mimes_text}
                                    onChange={(e) => form.setData('allowed_media_mimes_text', e.target.value)}
                                />
                                <InputError message={form.errors.allowed_media_mimes} />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            <Save className="mr-2 h-4 w-4" />
                            {t('admin.save_limits')}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}

import InputError from '@/components/input-error';
import { MediaDropzone } from '@/components/media-dropzone';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { getCsrfHeaders } from '@/lib/csrf';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronDown, ChevronUp, Layers, ListChecks, Plus, Save, Settings2, Trash2, Type } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

type QuestionType = 'choice' | 'text' | 'clues';
type MediaType = 'none' | 'image' | 'audio' | 'video' | 'youtube';

interface OptionDraft {
    label: string;
    text: string;
    is_correct: boolean;
}

interface ClueDraft {
    text: string;
    media_type: MediaType;
    media_path: string | null;
    media_url?: string | null;
    media_start: number | null;
    media_end: number | null;
}

interface QuestionDraft {
    type: QuestionType;
    prompt: string;
    time_limit: number | null;
    clues_mode: 'locked' | 'editable';
    auto_eval_enabled: boolean;
    accepted_answers_text: string;
    answer_text: string;
    answer_image_path: string | null;
    answer_image_url?: string | null;
    media_type: MediaType;
    media_path: string | null;
    media_url?: string | null;
    media_start: number | null;
    media_end: number | null;
    options: OptionDraft[];
    clues: ClueDraft[];
}

interface EditorQuizProp {
    id: number;
    title: string;
    description: string;
    cover_image_path: string | null;
    cover_image_url: string | null;
    status: 'draft' | 'published';
    visibility: 'private' | 'public';
    default_time: number;
    default_clue_time: number;
    default_question_count: number | null;
    randomize_questions: boolean;
    show_question_on_mobile: boolean;
    streak_enabled: boolean;
    tags: string[];
    questions: Array<{
        type: QuestionType;
        prompt: string;
        time_limit: number | null;
        clues_mode: 'locked' | 'editable';
        auto_eval_enabled: boolean;
        accepted_answers: string[];
        answer_text: string;
        answer_image_path: string | null;
        answer_image_url: string | null;
        media_type: MediaType;
        media_path: string | null;
        media_url: string | null;
        media_start: number | null;
        media_end: number | null;
        options: OptionDraft[];
        clues: ClueDraft[];
    }>;
}

interface Props {
    quiz: EditorQuizProp | null;
    limits: {
        max_questions_per_quiz: number;
        max_clues_per_question: number;
        max_prompt_length: number;
        max_option_length: number;
        max_answer_length: number;
        max_media_size_kb: number;
    };
}

const OPTION_LABELS = ['A', 'B', 'C', 'D'];

function acceptForMediaType(type: MediaType): string {
    if (type === 'image') return 'image/*';
    if (type === 'audio') return 'audio/*';
    if (type === 'video') return 'video/*';
    return 'image/*,audio/*,video/*';
}

function createEmptyQuestion(type: QuestionType): QuestionDraft {
    return {
        type,
        prompt: '',
        time_limit: null,
        clues_mode: 'locked',
        auto_eval_enabled: false,
        accepted_answers_text: '',
        answer_text: '',
        answer_image_path: null,
        answer_image_url: null,
        media_type: 'none',
        media_path: null,
        media_url: null,
        media_start: null,
        media_end: null,
        options:
            type === 'choice'
                ? [
                      { label: 'A', text: '', is_correct: true },
                      { label: 'B', text: '', is_correct: false },
                  ]
                : [],
        clues:
            type === 'clues'
                ? [{ text: '', media_type: 'none', media_path: null, media_url: null, media_start: null, media_end: null }]
                : [],
    };
}

export default function QuizEditor({ quiz, limits }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const { t } = useTranslation();

    const [title, setTitle] = useState(quiz?.title ?? '');
    const [description, setDescription] = useState(quiz?.description ?? '');
    const [coverPath, setCoverPath] = useState<string | null>(quiz?.cover_image_path ?? null);
    const [coverUrl, setCoverUrl] = useState<string | null>(quiz?.cover_image_url ?? null);
    const [status, setStatus] = useState<'draft' | 'published'>(quiz?.status ?? 'draft');
    const [visibility, setVisibility] = useState<'private' | 'public'>(quiz?.visibility ?? 'private');
    const [defaultTime, setDefaultTime] = useState(quiz?.default_time ?? 20);
    const [defaultClueTime, setDefaultClueTime] = useState(quiz?.default_clue_time ?? 10);
    const [defaultQuestionCount, setDefaultQuestionCount] = useState<number | ''>(quiz?.default_question_count ?? '');
    const [randomizeQuestions, setRandomizeQuestions] = useState<boolean>(quiz?.randomize_questions ?? true);
    const [showOnMobile, setShowOnMobile] = useState(quiz?.show_question_on_mobile ?? false);
    const [streakEnabled, setStreakEnabled] = useState(quiz?.streak_enabled ?? true);
    const [tagsText, setTagsText] = useState((quiz?.tags ?? []).join(', '));
    const [saving, setSaving] = useState(false);
    const [uploadingKey, setUploadingKey] = useState<string | null>(null);
    const [settingsOpen, setSettingsOpen] = useState<boolean>(!quiz);

    const [questions, setQuestions] = useState<QuestionDraft[]>(() =>
        (quiz?.questions ?? []).map((q) => ({
            ...q,
            answer_text: q.answer_text ?? '',
            accepted_answers_text: (q.accepted_answers ?? []).join(', '),
        })),
    );
    const [selectedIndex, setSelectedIndex] = useState<number>(0);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('quizzes.title'), href: '/quizzes' },
        { title: quiz ? t('editor.edit_title') : t('editor.create_title'), href: quiz ? `/quizzes/${quiz.id}/edit` : '/quizzes/create' },
    ];

    const safeSelectedIndex = questions.length > 0 ? Math.min(selectedIndex, questions.length - 1) : -1;
    const activeQuestion = safeSelectedIndex >= 0 ? questions[safeSelectedIndex] : null;

    const addQuestion = (type: QuestionType) => {
        if (questions.length >= limits.max_questions_per_quiz) return;
        const nextIdx = questions.length;
        setQuestions((prev) => [...prev, createEmptyQuestion(type)]);
        setSelectedIndex(nextIdx);
    };

    const updateQuestion = (index: number, patch: Partial<QuestionDraft>) => {
        setQuestions((prev) => prev.map((q, i) => (i === index ? { ...q, ...patch } : q)));
    };

    const removeQuestion = (index: number) => {
        setQuestions((prev) => prev.filter((_, i) => i !== index));
        setSelectedIndex((prev) => Math.max(0, prev >= index ? prev - 1 : prev));
    };

    const moveQuestion = (index: number, direction: -1 | 1) => {
        const target = index + direction;
        if (target < 0 || target >= questions.length) return;
        setQuestions((prev) => {
            const copy = [...prev];
            [copy[index], copy[target]] = [copy[target], copy[index]];
            return copy;
        });
        setSelectedIndex(target);
    };

    const uploadLocalMedia = async (
        file: File,
        key: string,
        onUploaded: (res: { media_type: MediaType; media_path: string; url: string }) => void,
        imagesOnly = false,
    ) => {
        setUploadingKey(key);
        try {
            const formData = new FormData();
            formData.append('file', file);
            if (imagesOnly) {
                formData.append('images_only', '1');
            }

            const endpoint = quiz?.id ? `/quizzes/${quiz.id}/media` : '/quizzes/media/upload';

            const res = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: getCsrfHeaders(),
                body: formData,
            });

            const json = await res.json();
            if (!res.ok) {
                window.alert(json.errors?.file?.[0] ?? json.message ?? 'Upload error');
                return;
            }

            onUploaded({ media_type: json.media_type, media_path: json.media_path, url: json.url });
        } finally {
            setUploadingKey(null);
        }
    };

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        setSaving(true);

        const payload = {
            title,
            description,
            cover_image_path: coverPath,
            status,
            visibility,
            default_time: Number(defaultTime),
            default_clue_time: Number(defaultClueTime),
            default_question_count: defaultQuestionCount === '' ? null : Number(defaultQuestionCount),
            randomize_questions: randomizeQuestions,
            show_question_on_mobile: showOnMobile,
            streak_enabled: streakEnabled,
            tags: tagsText
                .split(',')
                .map((tag) => tag.trim())
                .filter(Boolean),
            questions: questions.map((q) => ({
                type: q.type,
                prompt: q.prompt,
                time_limit: q.time_limit ? Number(q.time_limit) : null,
                clues_mode: q.type === 'clues' ? q.clues_mode : null,
                auto_eval_enabled: q.type !== 'choice' ? q.auto_eval_enabled : false,
                accepted_answers:
                    q.type !== 'choice'
                        ? q.accepted_answers_text
                              .split(',')
                              .map((a) => a.trim())
                              .filter(Boolean)
                        : [],
                answer_text: q.type !== 'choice' ? q.answer_text : null,
                answer_image_path: q.type !== 'choice' ? q.answer_image_path : null,
                media_type: q.type === 'clues' ? 'none' : q.media_type,
                media_path: q.type === 'clues' ? null : q.media_path,
                media_start: q.type === 'clues' ? null : q.media_start,
                media_end: q.type === 'clues' ? null : q.media_end,
                options: q.type === 'choice' ? q.options : [],
                clues: q.type === 'clues' ? q.clues : [],
            })),
        };

        if (quiz?.id) {
            router.put(`/quizzes/${quiz.id}`, payload, {
                preserveState: false,
                onFinish: () => setSaving(false),
            });
        } else {
            router.post('/quizzes', payload, {
                preserveState: false,
                onFinish: () => setSaving(false),
            });
        }
    };

    const typeLabel = (type: QuestionType) =>
        type === 'choice' ? t('editor.add_choice') : type === 'text' ? t('editor.add_text') : t('editor.add_clues');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${quiz ? t('editor.edit_title') : t('editor.create_title')} — CD Quiz`} />

            <form onSubmit={handleSubmit} className="flex flex-col gap-4 p-4 lg:p-6">
                {/* Sticky top bar */}
                <div className="bg-background/95 sticky top-0 z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 shadow-xs backdrop-blur">
                    <div className="flex min-w-0 items-center gap-3">
                        <h1 className="truncate text-lg font-bold tracking-tight">
                            {title || (quiz ? t('editor.edit_title') : t('editor.create_title'))}
                        </h1>
                        <Badge variant={status === 'published' ? 'default' : 'secondary'}>
                            {status === 'published' ? t('quizzes.published') : t('quizzes.draft')}
                        </Badge>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setSettingsOpen((prev) => !prev)}
                        >
                            <Settings2 className="mr-1.5 h-3.5 w-3.5" />
                            {t('editor.general_settings')}
                            {settingsOpen ? <ChevronUp className="ml-1 h-3.5 w-3.5" /> : <ChevronDown className="ml-1 h-3.5 w-3.5" />}
                        </Button>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button type="button" size="sm" variant="outline" asChild>
                            <Link href="/quizzes">{t('common.back')}</Link>
                        </Button>
                        <Button type="submit" size="sm" disabled={saving}>
                            <Save className="mr-1.5 h-4 w-4" />
                            {saving ? t('common.saving') : t('editor.save_quiz')}
                        </Button>
                    </div>
                </div>

                {flash?.success && (
                    <div className="rounded-md border border-emerald-500/40 bg-emerald-500/10 px-4 py-2.5 text-sm text-emerald-700 dark:text-emerald-300">
                        {flash.success}
                    </div>
                )}

                {Object.keys(errors ?? {}).length > 0 && (
                    <div className="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-2.5 text-sm text-destructive">
                        {Object.values(errors)[0]}
                    </div>
                )}

                {/* Collapsible General Settings — compact 2-column grid */}
                {settingsOpen && (
                    <Card>
                        <CardContent className="grid gap-4 p-4 lg:grid-cols-3">
                            <div className="grid gap-3 sm:grid-cols-2 lg:col-span-2">
                                <div className="grid gap-1.5 sm:col-span-2">
                                    <Label htmlFor="title">{t('editor.quiz_title')}</Label>
                                    <Input
                                        id="title"
                                        required
                                        value={title}
                                        onChange={(e) => setTitle(e.target.value)}
                                        placeholder={t('editor.quiz_title_placeholder')}
                                    />
                                    <InputError message={errors?.title} />
                                </div>
                                <div className="grid gap-1.5 sm:col-span-2">
                                    <Label htmlFor="description">{t('editor.description')}</Label>
                                    <Input
                                        id="description"
                                        value={description}
                                        onChange={(e) => setDescription(e.target.value)}
                                        placeholder={t('editor.description_placeholder')}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label>{t('editor.status')}</Label>
                                    <Select value={status} onValueChange={(v) => setStatus(v as 'draft' | 'published')}>
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="draft">{t('quizzes.draft')}</SelectItem>
                                            <SelectItem value="published">{t('quizzes.published')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="grid gap-1.5">
                                    <Label>{t('editor.visibility')}</Label>
                                    <Select value={visibility} onValueChange={(v) => setVisibility(v as 'private' | 'public')}>
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="private">{t('quizzes.private')}</SelectItem>
                                            <SelectItem value="public">{t('editor.visibility_public')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="default_time">{t('editor.default_time')}</Label>
                                    <Input
                                        id="default_time"
                                        type="number"
                                        min={5}
                                        value={defaultTime}
                                        onChange={(e) => setDefaultTime(Number(e.target.value))}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="default_clue_time">{t('editor.default_clue_time')}</Label>
                                    <Input
                                        id="default_clue_time"
                                        type="number"
                                        min={5}
                                        value={defaultClueTime}
                                        onChange={(e) => setDefaultClueTime(Number(e.target.value))}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="default_question_count">Máximo de preguntas a formular (vacío = todas)</Label>
                                    <Input
                                        id="default_question_count"
                                        type="number"
                                        min={1}
                                        max={limits.max_questions_per_quiz}
                                        value={defaultQuestionCount}
                                        onChange={(e) => setDefaultQuestionCount(e.target.value === '' ? '' : Number(e.target.value))}
                                        placeholder="Todas"
                                    />
                                </div>
                                <div className="flex items-end pb-2">
                                    <div className="flex items-center space-x-2">
                                        <Checkbox
                                            id="randomize_questions"
                                            checked={randomizeQuestions}
                                            onCheckedChange={(v) => setRandomizeQuestions(Boolean(v))}
                                        />
                                        <Label htmlFor="randomize_questions" className="text-xs">
                                            Selección aleatoria de preguntas
                                        </Label>
                                    </div>
                                </div>
                                <div className="grid gap-1.5 sm:col-span-2">
                                    <Label htmlFor="tags">{t('editor.tags')}</Label>
                                    <Input
                                        id="tags"
                                        value={tagsText}
                                        onChange={(e) => setTagsText(e.target.value)}
                                        placeholder={t('editor.tags_placeholder')}
                                    />
                                </div>
                                <div className="flex items-center space-x-2">
                                    <Checkbox id="show_on_mobile" checked={showOnMobile} onCheckedChange={(v) => setShowOnMobile(Boolean(v))} />
                                    <Label htmlFor="show_on_mobile" className="text-xs">
                                        {t('editor.show_on_mobile')}
                                    </Label>
                                </div>
                                <div className="flex items-center space-x-2">
                                    <Checkbox id="streak_enabled" checked={streakEnabled} onCheckedChange={(v) => setStreakEnabled(Boolean(v))} />
                                    <Label htmlFor="streak_enabled" className="text-xs">
                                        {t('editor.streak_enabled')}
                                    </Label>
                                </div>
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label>{t('editor.cover_image')}</Label>
                                <MediaDropzone
                                    accept="image/*"
                                    uploading={uploadingKey === 'cover'}
                                    previewType={coverUrl ? 'image' : 'none'}
                                    previewUrl={coverUrl}
                                    label={uploadingKey === 'cover' ? t('common.uploading') : t('editor.upload_cover')}
                                    hint="Arrastra o haz clic (JPG, PNG, WEBP, GIF)"
                                    removeLabel={t('common.remove')}
                                    onFileSelected={(file) =>
                                        uploadLocalMedia(
                                            file,
                                            'cover',
                                            (res) => {
                                                setCoverPath(res.media_path);
                                                setCoverUrl(res.url);
                                            },
                                            true,
                                        )
                                    }
                                    onRemove={() => {
                                        setCoverPath(null);
                                        setCoverUrl(null);
                                    }}
                                />
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Master-Detail Editor: Sticky Questions Sidebar + Active Question Canvas */}
                <div className="grid items-start gap-4 lg:grid-cols-[270px_1fr]">
                    {/* Left Sticky Rail: Questions list + Always-accessible Add buttons */}
                    <aside className="space-y-3 lg:sticky lg:top-20">
                        <Card>
                            <CardHeader className="p-3 pb-2">
                                <CardTitle className="text-sm">
                                    {t('editor.questions_heading', { count: questions.length, max: limits.max_questions_per_quiz })}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 p-3 pt-0">
                                <div className="grid gap-1.5">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        className="justify-start text-xs"
                                        disabled={questions.length >= limits.max_questions_per_quiz}
                                        onClick={() => addQuestion('choice')}
                                    >
                                        <ListChecks className="mr-1.5 h-3.5 w-3.5" />+ {t('editor.add_choice')}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        className="justify-start text-xs"
                                        disabled={questions.length >= limits.max_questions_per_quiz}
                                        onClick={() => addQuestion('text')}
                                    >
                                        <Type className="mr-1.5 h-3.5 w-3.5" />+ {t('editor.add_text')}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        className="justify-start text-xs"
                                        disabled={questions.length >= limits.max_questions_per_quiz}
                                        onClick={() => addQuestion('clues')}
                                    >
                                        <Layers className="mr-1.5 h-3.5 w-3.5" />+ {t('editor.add_clues')}
                                    </Button>
                                </div>

                                <div className="max-h-[55vh] space-y-1.5 overflow-y-auto border-t pt-2 pr-1">
                                    {questions.length === 0 ? (
                                        <p className="text-muted-foreground py-4 text-center text-xs">Añade tu primera pregunta arriba.</p>
                                    ) : (
                                        questions.map((q, idx) => {
                                            const active = idx === safeSelectedIndex;
                                            return (
                                                <div
                                                    key={idx}
                                                    onClick={() => setSelectedIndex(idx)}
                                                    className={`group flex cursor-pointer items-center justify-between gap-2 rounded-lg border px-2.5 py-2 text-xs transition ${
                                                        active
                                                            ? 'border-primary bg-primary/10 font-semibold'
                                                            : 'hover:bg-muted/60 border-transparent bg-muted/20'
                                                    }`}
                                                >
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex items-center gap-1.5">
                                                            <span className="text-muted-foreground font-mono">#{idx + 1}</span>
                                                            <span className="truncate">{q.prompt || '(Sin enunciado)'}</span>
                                                        </div>
                                                        <div className="text-muted-foreground mt-0.5 text-[10px]">
                                                            {typeLabel(q.type)}
                                                            {q.type === 'clues' ? ` · ${q.clues.length} pista(s)` : ''}
                                                        </div>
                                                    </div>
                                                    <div className="flex shrink-0 items-center opacity-70 group-hover:opacity-100">
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            className="h-6 w-6"
                                                            disabled={idx === 0}
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                moveQuestion(idx, -1);
                                                            }}
                                                        >
                                                            <ArrowUp className="h-3 w-3" />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            className="h-6 w-6"
                                                            disabled={idx === questions.length - 1}
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                moveQuestion(idx, 1);
                                                            }}
                                                        >
                                                            <ArrowDown className="h-3 w-3" />
                                                        </Button>
                                                    </div>
                                                </div>
                                            );
                                        })
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </aside>

                    {/* Right Main Canvas: Active Question + Clearly Separated Clues/Options */}
                    <div className="min-w-0 space-y-4">
                        {!activeQuestion ? (
                            <Card>
                                <CardContent className="text-muted-foreground py-16 text-center text-sm">
                                    Selecciona o añade una pregunta desde el panel izquierdo para empezar a editarla.
                                </CardContent>
                            </Card>
                        ) : (
                            <>
                                {/* SECTION 1: Question & Solution (Distinct Indigo Border) */}
                                <Card className="border-l-4 border-l-indigo-500">
                                    <CardHeader className="flex flex-row items-center justify-between gap-2 p-4 pb-3">
                                        <div className="flex items-center gap-2">
                                            <Badge variant="secondary" className="font-mono">
                                                #{safeSelectedIndex + 1}
                                            </Badge>
                                            <Badge>{typeLabel(activeQuestion.type)}</Badge>
                                            <span className="text-muted-foreground text-xs font-semibold uppercase tracking-wide">
                                                Datos de la pregunta y solución
                                            </span>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="text-destructive hover:text-destructive"
                                            onClick={() => removeQuestion(safeSelectedIndex)}
                                        >
                                            <Trash2 className="mr-1 h-4 w-4" />
                                            {t('common.delete')}
                                        </Button>
                                    </CardHeader>

                                    <CardContent className="space-y-4 p-4 pt-0">
                                        <div className="grid gap-3 sm:grid-cols-4">
                                            <div className="grid gap-1.5 sm:col-span-3">
                                                <Label>{t('editor.prompt')}</Label>
                                                <Input
                                                    required
                                                    maxLength={limits.max_prompt_length}
                                                    value={activeQuestion.prompt}
                                                    onChange={(e) => updateQuestion(safeSelectedIndex, { prompt: e.target.value })}
                                                    placeholder={t('editor.prompt_placeholder')}
                                                />
                                            </div>
                                            <div className="grid gap-1.5">
                                                <Label>{t('editor.time_optional')}</Label>
                                                <Input
                                                    type="number"
                                                    min={5}
                                                    value={activeQuestion.time_limit ?? ''}
                                                    onChange={(e) =>
                                                        updateQuestion(safeSelectedIndex, {
                                                            time_limit: e.target.value ? Number(e.target.value) : null,
                                                        })
                                                    }
                                                    placeholder={t('editor.time_default', {
                                                        sec: activeQuestion.type === 'clues' ? defaultClueTime : defaultTime,
                                                    })}
                                                />
                                            </div>
                                        </div>

                                        {/* Non-clues question media */}
                                        {activeQuestion.type !== 'clues' && (
                                            <div className="space-y-2 rounded-lg border bg-muted/20 p-3">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <Label className="text-xs font-semibold uppercase">{t('editor.media_optional')}</Label>
                                                    <Select
                                                        value={activeQuestion.media_type}
                                                        onValueChange={(v) =>
                                                            updateQuestion(safeSelectedIndex, {
                                                                media_type: v as MediaType,
                                                                media_path: v === 'none' ? null : activeQuestion.media_path,
                                                                media_url: v === 'none' ? null : activeQuestion.media_url,
                                                            })
                                                        }
                                                    >
                                                        <SelectTrigger className="h-8 w-[150px] text-xs">
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="none">{t('editor.media_none')}</SelectItem>
                                                            <SelectItem value="youtube">{t('editor.media_youtube')}</SelectItem>
                                                            <SelectItem value="image">{t('editor.media_image')}</SelectItem>
                                                            <SelectItem value="audio">{t('editor.media_audio')}</SelectItem>
                                                            <SelectItem value="video">{t('editor.media_video')}</SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </div>

                                                {activeQuestion.media_type === 'youtube' ? (
                                                    <Input
                                                        value={activeQuestion.media_path ?? ''}
                                                        onChange={(e) => updateQuestion(safeSelectedIndex, { media_path: e.target.value })}
                                                        placeholder="https://www.youtube.com/watch?v=..."
                                                    />
                                                ) : (
                                                    <MediaDropzone
                                                        compact
                                                        accept={acceptForMediaType(activeQuestion.media_type)}
                                                        uploading={uploadingKey === `q-${safeSelectedIndex}`}
                                                        previewType={activeQuestion.media_type}
                                                        previewUrl={activeQuestion.media_url}
                                                        label={
                                                            uploadingKey === `q-${safeSelectedIndex}` ? t('common.uploading') : t('common.upload_file')
                                                        }
                                                        hint="Arrastra imagen, audio o vídeo, o haz clic"
                                                        removeLabel={t('common.remove')}
                                                        onFileSelected={(file) =>
                                                            uploadLocalMedia(file, `q-${safeSelectedIndex}`, (res) =>
                                                                updateQuestion(safeSelectedIndex, {
                                                                    media_type: res.media_type,
                                                                    media_path: res.media_path,
                                                                    media_url: res.url,
                                                                }),
                                                            )
                                                        }
                                                        onRemove={() =>
                                                            updateQuestion(safeSelectedIndex, {
                                                                media_type: 'none',
                                                                media_path: null,
                                                                media_url: null,
                                                                media_start: null,
                                                                media_end: null,
                                                            })
                                                        }
                                                    />
                                                )}

                                                {(activeQuestion.media_type === 'audio' ||
                                                    activeQuestion.media_type === 'video' ||
                                                    activeQuestion.media_type === 'youtube') && (
                                                    <div className="grid grid-cols-2 gap-2">
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            placeholder={t('editor.media_start')}
                                                            value={activeQuestion.media_start ?? ''}
                                                            onChange={(e) =>
                                                                updateQuestion(safeSelectedIndex, {
                                                                    media_start: e.target.value !== '' ? Number(e.target.value) : null,
                                                                })
                                                            }
                                                        />
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            placeholder={t('editor.media_end')}
                                                            value={activeQuestion.media_end ?? ''}
                                                            onChange={(e) =>
                                                                updateQuestion(safeSelectedIndex, {
                                                                    media_end: e.target.value !== '' ? Number(e.target.value) : null,
                                                                })
                                                            }
                                                        />
                                                    </div>
                                                )}
                                            </div>
                                        )}

                                        {/* Choice Options */}
                                        {activeQuestion.type === 'choice' && (
                                            <div className="space-y-2 rounded-lg border bg-muted/20 p-3">
                                                <div className="flex items-center justify-between">
                                                    <Label className="text-xs font-semibold uppercase">{t('editor.options_label')}</Label>
                                                    {activeQuestion.options.length < 4 && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 text-xs"
                                                            onClick={() =>
                                                                updateQuestion(safeSelectedIndex, {
                                                                    options: [
                                                                        ...activeQuestion.options,
                                                                        {
                                                                            label: OPTION_LABELS[activeQuestion.options.length],
                                                                            text: '',
                                                                            is_correct: false,
                                                                        },
                                                                    ],
                                                                })
                                                            }
                                                        >
                                                            <Plus className="mr-1 h-3.5 w-3.5" />
                                                            {t('editor.add_option')}
                                                        </Button>
                                                    )}
                                                </div>
                                                <div className="grid gap-2 sm:grid-cols-2">
                                                    {activeQuestion.options.map((opt, optIndex) => (
                                                        <div key={optIndex} className="flex items-center gap-2">
                                                            <Badge variant="outline" className="w-7 justify-center">
                                                                {OPTION_LABELS[optIndex]}
                                                            </Badge>
                                                            <Checkbox
                                                                checked={opt.is_correct}
                                                                onCheckedChange={(checked) => {
                                                                    const next = activeQuestion.options.map((o, i) =>
                                                                        i === optIndex ? { ...o, is_correct: Boolean(checked) } : o,
                                                                    );
                                                                    updateQuestion(safeSelectedIndex, { options: next });
                                                                }}
                                                            />
                                                            <Input
                                                                required
                                                                maxLength={limits.max_option_length}
                                                                value={opt.text}
                                                                onChange={(e) => {
                                                                    const next = activeQuestion.options.map((o, i) =>
                                                                        i === optIndex ? { ...o, text: e.target.value } : o,
                                                                    );
                                                                    updateQuestion(safeSelectedIndex, { options: next });
                                                                }}
                                                                placeholder={t('editor.option_placeholder', { label: OPTION_LABELS[optIndex] })}
                                                            />
                                                            {activeQuestion.options.length > 2 && (
                                                                <Button
                                                                    type="button"
                                                                    size="icon"
                                                                    variant="ghost"
                                                                    className="h-8 w-8 shrink-0"
                                                                    onClick={() =>
                                                                        updateQuestion(safeSelectedIndex, {
                                                                            options: activeQuestion.options
                                                                                .filter((_, i) => i !== optIndex)
                                                                                .map((o, i) => ({ ...o, label: OPTION_LABELS[i] })),
                                                                        })
                                                                    }
                                                                >
                                                                    <Trash2 className="h-3.5 w-3.5 text-destructive" />
                                                                </Button>
                                                            )}
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        {/* Text & Clues: Solution Config + Solution Image in 2 columns */}
                                        {activeQuestion.type !== 'choice' && (
                                            <div className="grid gap-4 rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-3 lg:grid-cols-2">
                                                <div className="space-y-3">
                                                    <div className="text-xs font-semibold text-emerald-400 uppercase">Respuesta</div>

                                                    <div className="grid gap-1.5">
                                                        <Label className="text-xs">Texto de la respuesta (se muestra en pantalla)</Label>
                                                        <Input
                                                            value={activeQuestion.answer_text}
                                                            onChange={(e) =>
                                                                updateQuestion(safeSelectedIndex, { answer_text: e.target.value })
                                                            }
                                                            placeholder="Ej. The Matrix (1999)"
                                                        />
                                                    </div>

                                                    {activeQuestion.type === 'clues' && (
                                                        <div className="grid gap-1.5">
                                                            <Label className="text-xs">{t('editor.clues_mode')}</Label>
                                                            <Select
                                                                value={activeQuestion.clues_mode}
                                                                onValueChange={(v) =>
                                                                    updateQuestion(safeSelectedIndex, { clues_mode: v as 'locked' | 'editable' })
                                                                }
                                                            >
                                                                <SelectTrigger className="h-9 text-xs">
                                                                    <SelectValue />
                                                                </SelectTrigger>
                                                                <SelectContent>
                                                                    <SelectItem value="locked">{t('editor.clues_mode_locked')}</SelectItem>
                                                                    <SelectItem value="editable">{t('editor.clues_mode_editable')}</SelectItem>
                                                                </SelectContent>
                                                            </Select>
                                                        </div>
                                                    )}

                                                    <div className="grid gap-1.5">
                                                        <Label className="text-xs">{t('editor.accepted_answers')}</Label>
                                                        <Input
                                                            value={activeQuestion.accepted_answers_text}
                                                            onChange={(e) =>
                                                                updateQuestion(safeSelectedIndex, { accepted_answers_text: e.target.value })
                                                            }
                                                            placeholder={t('editor.accepted_answers_placeholder')}
                                                        />
                                                    </div>

                                                    <div className="flex items-center space-x-2">
                                                        <Checkbox
                                                            id={`autoeval-${safeSelectedIndex}`}
                                                            checked={activeQuestion.auto_eval_enabled}
                                                            onCheckedChange={(v) =>
                                                                updateQuestion(safeSelectedIndex, { auto_eval_enabled: Boolean(v) })
                                                            }
                                                        />
                                                        <Label htmlFor={`autoeval-${safeSelectedIndex}`} className="text-xs">
                                                            {t('editor.auto_eval')}
                                                        </Label>
                                                    </div>
                                                </div>

                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">Imagen de la respuesta final (opcional)</Label>
                                                    <MediaDropzone
                                                        compact
                                                        accept="image/*"
                                                        uploading={uploadingKey === `q-${safeSelectedIndex}-ans`}
                                                        previewType={activeQuestion.answer_image_url ? 'image' : 'none'}
                                                        previewUrl={activeQuestion.answer_image_url}
                                                        label={
                                                            uploadingKey === `q-${safeSelectedIndex}-ans`
                                                                ? t('common.uploading')
                                                                : 'Arrastra o haz clic para subir imagen solución'
                                                        }
                                                        hint="Se proyecta al terminar la prueba (p. ej. póster)"
                                                        removeLabel={t('common.remove')}
                                                        onFileSelected={(file) =>
                                                            uploadLocalMedia(
                                                                file,
                                                                `q-${safeSelectedIndex}-ans`,
                                                                (res) =>
                                                                    updateQuestion(safeSelectedIndex, {
                                                                        answer_image_path: res.media_path,
                                                                        answer_image_url: res.url,
                                                                    }),
                                                                true,
                                                            )
                                                        }
                                                        onRemove={() =>
                                                            updateQuestion(safeSelectedIndex, {
                                                                answer_image_path: null,
                                                                answer_image_url: null,
                                                            })
                                                        }
                                                    />
                                                </div>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>

                                {/* SECTION 2: Clues Grid (Clearly Separated Amber Accent + 2-Column Grid) */}
                                {activeQuestion.type === 'clues' && (
                                    <Card className="border-l-4 border-l-amber-500">
                                        <CardHeader className="flex flex-row items-center justify-between gap-2 p-4 pb-3">
                                            <div className="flex items-center gap-2">
                                                <Layers className="h-4 w-4 text-amber-400" />
                                                <CardTitle className="text-sm font-bold uppercase tracking-wide">
                                                    {t('editor.clues_label', {
                                                        count: activeQuestion.clues.length,
                                                        max: limits.max_clues_per_question,
                                                    })}
                                                </CardTitle>
                                            </div>
                                            {activeQuestion.clues.length < limits.max_clues_per_question && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="secondary"
                                                    onClick={() =>
                                                        updateQuestion(safeSelectedIndex, {
                                                            clues: [
                                                                ...activeQuestion.clues,
                                                                {
                                                                    text: '',
                                                                    media_type: 'none',
                                                                    media_path: null,
                                                                    media_url: null,
                                                                    media_start: null,
                                                                    media_end: null,
                                                                },
                                                            ],
                                                        })
                                                    }
                                                >
                                                    <Plus className="mr-1 h-3.5 w-3.5" />
                                                    {t('editor.add_clue')}
                                                </Button>
                                            )}
                                        </CardHeader>

                                        <CardContent className="p-4 pt-0">
                                            <div className="grid gap-3 xl:grid-cols-2">
                                                {activeQuestion.clues.map((clue, cIndex) => (
                                                    <div key={cIndex} className="space-y-2 rounded-lg border bg-muted/20 p-3">
                                                        <div className="flex items-center justify-between gap-2">
                                                            <Badge variant="outline" className="border-amber-500/40 text-amber-300">
                                                                {t('editor.clue_number', { num: cIndex + 1 })}
                                                            </Badge>
                                                            <div className="flex items-center gap-1.5">
                                                                <Select
                                                                    value={clue.media_type}
                                                                    onValueChange={(v) => {
                                                                        const next = activeQuestion.clues.map((c, i) =>
                                                                            i === cIndex
                                                                                ? {
                                                                                      ...c,
                                                                                      media_type: v as MediaType,
                                                                                      media_path: v === 'none' ? null : c.media_path,
                                                                                      media_url: v === 'none' ? null : c.media_url,
                                                                                  }
                                                                                : c,
                                                                        );
                                                                        updateQuestion(safeSelectedIndex, { clues: next });
                                                                    }}
                                                                >
                                                                    <SelectTrigger className="h-7 w-[130px] text-xs">
                                                                        <SelectValue />
                                                                    </SelectTrigger>
                                                                    <SelectContent>
                                                                        <SelectItem value="none">{t('editor.media_none')}</SelectItem>
                                                                        <SelectItem value="youtube">{t('editor.media_youtube')}</SelectItem>
                                                                        <SelectItem value="image">{t('editor.media_image')}</SelectItem>
                                                                        <SelectItem value="audio">{t('editor.media_audio')}</SelectItem>
                                                                        <SelectItem value="video">{t('editor.media_video')}</SelectItem>
                                                                    </SelectContent>
                                                                </Select>

                                                                {activeQuestion.clues.length > 1 && (
                                                                    <Button
                                                                        type="button"
                                                                        size="icon"
                                                                        variant="ghost"
                                                                        className="h-7 w-7"
                                                                        onClick={() =>
                                                                            updateQuestion(safeSelectedIndex, {
                                                                                clues: activeQuestion.clues.filter((_, i) => i !== cIndex),
                                                                            })
                                                                        }
                                                                    >
                                                                        <Trash2 className="h-3.5 w-3.5 text-destructive" />
                                                                    </Button>
                                                                )}
                                                            </div>
                                                        </div>

                                                        <Input
                                                            value={clue.text}
                                                            onChange={(e) => {
                                                                const next = activeQuestion.clues.map((c, i) =>
                                                                    i === cIndex ? { ...c, text: e.target.value } : c,
                                                                );
                                                                updateQuestion(safeSelectedIndex, { clues: next });
                                                            }}
                                                            placeholder={t('editor.clue_placeholder')}
                                                            className="h-8 text-xs"
                                                        />

                                                        {clue.media_type === 'youtube' ? (
                                                            <Input
                                                                value={clue.media_path ?? ''}
                                                                onChange={(e) => {
                                                                    const next = activeQuestion.clues.map((c, i) =>
                                                                        i === cIndex ? { ...c, media_path: e.target.value } : c,
                                                                    );
                                                                    updateQuestion(safeSelectedIndex, { clues: next });
                                                                }}
                                                                placeholder="https://www.youtube.com/watch?v=..."
                                                                className="h-8 text-xs"
                                                            />
                                                        ) : (
                                                            <MediaDropzone
                                                                compact
                                                                accept={acceptForMediaType(clue.media_type)}
                                                                uploading={uploadingKey === `q-${safeSelectedIndex}-c-${cIndex}`}
                                                                previewType={clue.media_type}
                                                                previewUrl={clue.media_url}
                                                                label={
                                                                    uploadingKey === `q-${safeSelectedIndex}-c-${cIndex}`
                                                                        ? t('common.uploading')
                                                                        : t('common.upload_file')
                                                                }
                                                                hint="Arrastra imagen, audio o vídeo"
                                                                removeLabel={t('common.remove')}
                                                                onFileSelected={(file) =>
                                                                    uploadLocalMedia(file, `q-${safeSelectedIndex}-c-${cIndex}`, (res) => {
                                                                        const next = activeQuestion.clues.map((c, i) =>
                                                                            i === cIndex
                                                                                ? {
                                                                                      ...c,
                                                                                      media_type: res.media_type,
                                                                                      media_path: res.media_path,
                                                                                      media_url: res.url,
                                                                                  }
                                                                                : c,
                                                                        );
                                                                        updateQuestion(safeSelectedIndex, { clues: next });
                                                                    })
                                                                }
                                                                onRemove={() => {
                                                                    const next = activeQuestion.clues.map((c, i) =>
                                                                        i === cIndex
                                                                            ? {
                                                                                  ...c,
                                                                                  media_type: 'none' as MediaType,
                                                                                  media_path: null,
                                                                                  media_url: null,
                                                                                  media_start: null,
                                                                                  media_end: null,
                                                                              }
                                                                            : c,
                                                                    );
                                                                    updateQuestion(safeSelectedIndex, { clues: next });
                                                                }}
                                                            />
                                                        )}

                                                        {(clue.media_type === 'audio' ||
                                                            clue.media_type === 'video' ||
                                                            clue.media_type === 'youtube') && (
                                                            <div className="grid grid-cols-2 gap-2">
                                                                <Input
                                                                    type="number"
                                                                    min={0}
                                                                    placeholder={t('editor.media_start')}
                                                                    className="h-8 text-xs"
                                                                    value={clue.media_start ?? ''}
                                                                    onChange={(e) => {
                                                                        const next = activeQuestion.clues.map((c, i) =>
                                                                            i === cIndex
                                                                                ? {
                                                                                      ...c,
                                                                                      media_start:
                                                                                          e.target.value !== '' ? Number(e.target.value) : null,
                                                                                  }
                                                                                : c,
                                                                        );
                                                                        updateQuestion(safeSelectedIndex, { clues: next });
                                                                    }}
                                                                />
                                                                <Input
                                                                    type="number"
                                                                    min={0}
                                                                    placeholder={t('editor.media_end')}
                                                                    className="h-8 text-xs"
                                                                    value={clue.media_end ?? ''}
                                                                    onChange={(e) => {
                                                                        const next = activeQuestion.clues.map((c, i) =>
                                                                            i === cIndex
                                                                                ? {
                                                                                      ...c,
                                                                                      media_end:
                                                                                          e.target.value !== '' ? Number(e.target.value) : null,
                                                                                  }
                                                                                : c,
                                                                        );
                                                                        updateQuestion(safeSelectedIndex, { clues: next });
                                                                    }}
                                                                />
                                                            </div>
                                                        )}
                                                    </div>
                                                ))}

                                                {/* Quick "+ Add clue" tile right inside the grid */}
                                                {activeQuestion.clues.length < limits.max_clues_per_question && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            updateQuestion(safeSelectedIndex, {
                                                                clues: [
                                                                    ...activeQuestion.clues,
                                                                    {
                                                                        text: '',
                                                                        media_type: 'none',
                                                                        media_path: null,
                                                                        media_url: null,
                                                                        media_start: null,
                                                                        media_end: null,
                                                                    },
                                                                ],
                                                            })
                                                        }
                                                        className="border-muted-foreground/30 text-muted-foreground hover:border-amber-500/60 hover:bg-amber-500/5 hover:text-amber-300 flex min-h-[120px] flex-col items-center justify-center gap-1.5 rounded-lg border-2 border-dashed text-sm font-medium transition"
                                                    >
                                                        <Plus className="h-5 w-5" />
                                                        {t('editor.add_clue')}
                                                    </button>
                                                )}
                                            </div>
                                        </CardContent>
                                    </Card>
                                )}
                            </>
                        )}
                    </div>
                </div>
            </form>
        </AppLayout>
    );
}

import InputError from '@/components/input-error';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { getCsrfHeaders } from '@/lib/csrf';
import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, Database, LoaderCircle, Rocket, Server, ShieldCheck, XCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Requirements {
    passed: boolean;
    php: { current: string; minimum: string; ok: boolean };
    extensions: Array<{ name: string; ok: boolean }>;
    permissions: Array<{ path: string; ok: boolean }>;
}

interface Defaults {
    app_name: string;
    app_url: string;
    app_locale: string;
    db_connection: string;
    db_host: string;
    db_port: string;
    db_database: string;
    db_username: string;
    realtime_driver: string;
}

interface Props {
    requirements: Requirements;
    defaults: Defaults;
}

export default function InstallWizard({ requirements, defaults }: Props) {
    const [step, setStep] = useState<number>(1);
    const [testingDb, setTestingDb] = useState(false);
    const [dbStatus, setDbStatus] = useState<{ ok: boolean; message: string } | null>(null);

    const { data, setData, post, processing, errors } = useForm({
        app_name: defaults.app_name || 'CD Quiz',
        app_url: defaults.app_url || window.location.origin,
        app_locale: defaults.app_locale || 'es',
        db_connection: defaults.db_connection || 'mysql',
        db_host: defaults.db_host || '127.0.0.1',
        db_port: defaults.db_port || '3306',
        db_database: defaults.db_database || 'cd_quiz',
        db_username: defaults.db_username || 'root',
        db_password: '',
        realtime_driver: defaults.realtime_driver || 'polling',
        smtp_enabled: false,
        mail_host: '',
        mail_port: '587',
        mail_username: '',
        mail_password: '',
        mail_from_address: '',
        admin_name: '',
        admin_username: '',
        admin_email: '',
        admin_password: '',
        admin_password_confirmation: '',
    });

    const handleDriverChange = (driver: string) => {
        setData('db_connection', driver);
        setDbStatus(null);
        if (driver === 'pgsql') {
            setData('db_port', '5432');
        } else if (driver === 'mysql' || driver === 'mariadb') {
            setData('db_port', '3306');
        } else if (driver === 'sqlite') {
            setData('db_database', 'database/database.sqlite');
        }
    };

    const testDatabase = async () => {
        setTestingDb(true);
        setDbStatus(null);

        try {
            const res = await fetch('/install/test-db', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    ...getCsrfHeaders(),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    db_connection: data.db_connection,
                    db_host: data.db_host,
                    db_port: data.db_port,
                    db_database: data.db_database,
                    db_username: data.db_username,
                    db_password: data.db_password,
                }),
            });

            const json = await res.json();
            setDbStatus({ ok: Boolean(json.ok), message: json.message ?? 'Error al comprobar la conexión.' });
        } catch {
            setDbStatus({ ok: false, message: 'No se pudo contactar con el servidor.' });
        } finally {
            setTestingDb(false);
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/install/complete');
    };

    const stepItems = [
        { num: 1, title: 'Requisitos', icon: Server },
        { num: 2, title: 'Base de datos', icon: Database },
        { num: 3, title: 'Superadmin y opciones', icon: ShieldCheck },
        { num: 4, title: 'Instalar', icon: Rocket },
    ];

    return (
        <div className="min-h-screen bg-muted/40 px-4 py-10">
            <Head title="Instalación — CD Quiz" />

            <div className="mx-auto max-w-3xl space-y-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">CD Quiz — Asistente de instalación</h1>
                        <p className="text-muted-foreground text-sm">Configura tu instancia en pocos pasos sin necesidad de acceso SSH.</p>
                    </div>
                    <LanguageSwitcher />
                </div>

                <div className="grid grid-cols-4 gap-2">
                    {stepItems.map(({ num, title, icon: Icon }) => (
                        <button
                            key={num}
                            type="button"
                            onClick={() => num < step && setStep(num)}
                            className={`flex items-center gap-2 rounded-lg border p-3 text-left text-xs font-medium transition ${
                                step === num
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : step > num
                                      ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                      : 'bg-background text-muted-foreground'
                            }`}
                        >
                            <Icon className="h-4 w-4 shrink-0" />
                            <span className="truncate">
                                {num}. {title}
                            </span>
                        </button>
                    ))}
                </div>

                <form onSubmit={submit}>
                    {step === 1 && (
                        <Card>
                            <CardHeader>
                                <CardTitle>1. Comprobación de requisitos del servidor</CardTitle>
                                <CardDescription>Verificamos la versión de PHP, extensiones y permisos de escritura.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex items-center justify-between rounded-md border p-3 text-sm">
                                    <span>
                                        PHP {requirements.php.current} (mínimo {requirements.php.minimum})
                                    </span>
                                    {requirements.php.ok ? (
                                        <CheckCircle2 className="h-5 w-5 text-emerald-600" />
                                    ) : (
                                        <XCircle className="h-5 w-5 text-destructive" />
                                    )}
                                </div>

                                <div>
                                    <h3 className="mb-2 text-sm font-semibold">Extensiones PHP</h3>
                                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                        {requirements.extensions.map((ext) => (
                                            <div key={ext.name} className="flex items-center justify-between rounded-md border px-3 py-2 text-xs">
                                                <span>{ext.name}</span>
                                                {ext.ok ? (
                                                    <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                                ) : (
                                                    <XCircle className="h-4 w-4 text-destructive" />
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div>
                                    <h3 className="mb-2 text-sm font-semibold">Permisos de escritura</h3>
                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        {requirements.permissions.map((perm) => (
                                            <div key={perm.path} className="flex items-center justify-between rounded-md border px-3 py-2 text-xs">
                                                <code>{perm.path}</code>
                                                {perm.ok ? (
                                                    <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                                ) : (
                                                    <XCircle className="h-4 w-4 text-destructive" />
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div className="flex justify-end pt-2">
                                    <Button type="button" disabled={!requirements.passed} onClick={() => setStep(2)}>
                                        Continuar
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {step === 2 && (
                        <Card>
                            <CardHeader>
                                <CardTitle>2. Base de datos</CardTitle>
                                <CardDescription>CD Quiz funciona con MariaDB, MySQL, PostgreSQL o SQLite.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="db_connection">Motor de base de datos</Label>
                                    <Select value={data.db_connection} onValueChange={handleDriverChange}>
                                        <SelectTrigger id="db_connection">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="mariadb">MariaDB</SelectItem>
                                            <SelectItem value="mysql">MySQL</SelectItem>
                                            <SelectItem value="pgsql">PostgreSQL</SelectItem>
                                            <SelectItem value="sqlite">SQLite (portátil / local)</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>

                                {data.db_connection === 'sqlite' ? (
                                    <div className="grid gap-2">
                                        <Label htmlFor="db_database">Ruta del archivo SQLite</Label>
                                        <Input
                                            id="db_database"
                                            value={data.db_database}
                                            onChange={(e) => setData('db_database', e.target.value)}
                                            placeholder="database/database.sqlite"
                                        />
                                        <InputError message={errors.db_database} />
                                    </div>
                                ) : (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="db_host">Servidor (Host)</Label>
                                            <Input id="db_host" value={data.db_host} onChange={(e) => setData('db_host', e.target.value)} />
                                            <InputError message={errors.db_host} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="db_port">Puerto</Label>
                                            <Input id="db_port" value={data.db_port} onChange={(e) => setData('db_port', e.target.value)} />
                                            <InputError message={errors.db_port} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="db_database">Nombre de la base de datos</Label>
                                            <Input id="db_database" value={data.db_database} onChange={(e) => setData('db_database', e.target.value)} />
                                            <InputError message={errors.db_database} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="db_username">Usuario</Label>
                                            <Input id="db_username" value={data.db_username} onChange={(e) => setData('db_username', e.target.value)} />
                                            <InputError message={errors.db_username} />
                                        </div>
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="db_password">Contraseña</Label>
                                            <Input
                                                id="db_password"
                                                type="password"
                                                value={data.db_password}
                                                onChange={(e) => setData('db_password', e.target.value)}
                                            />
                                        </div>
                                    </div>
                                )}

                                {dbStatus && (
                                    <div
                                        className={`rounded-md border p-3 text-sm ${
                                            dbStatus.ok
                                                ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                : 'border-destructive/40 bg-destructive/10 text-destructive'
                                        }`}
                                    >
                                        {dbStatus.message}
                                    </div>
                                )}

                                <div className="flex items-center justify-between pt-2">
                                    <Button type="button" variant="outline" onClick={() => setStep(1)}>
                                        Atrás
                                    </Button>
                                    <div className="flex gap-2">
                                        <Button type="button" variant="secondary" disabled={testingDb} onClick={testDatabase}>
                                            {testingDb && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                                            Probar conexión
                                        </Button>
                                        <Button type="button" onClick={() => setStep(3)}>
                                            Continuar
                                        </Button>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {step === 3 && (
                        <Card>
                            <CardHeader>
                                <CardTitle>3. Cuenta de Superadministrador y opciones</CardTitle>
                                <CardDescription>Crea el primer administrador y ajusta el transporte en tiempo real o SMTP.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="app_name">Nombre de la aplicación</Label>
                                        <Input id="app_name" value={data.app_name} onChange={(e) => setData('app_name', e.target.value)} />
                                        <InputError message={errors.app_name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="app_url">URL pública</Label>
                                        <Input id="app_url" value={data.app_url} onChange={(e) => setData('app_url', e.target.value)} />
                                        <InputError message={errors.app_url} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="app_locale">Idioma por defecto</Label>
                                        <Select value={data.app_locale} onValueChange={(v) => setData('app_locale', v)}>
                                            <SelectTrigger id="app_locale">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="es">Español</SelectItem>
                                                <SelectItem value="en">English</SelectItem>
                                                <SelectItem value="it">Italiano</SelectItem>
                                                <SelectItem value="fr">Français</SelectItem>
                                                <SelectItem value="de">Deutsch</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="realtime_driver">Driver de tiempo real</Label>
                                        <Select value={data.realtime_driver} onValueChange={(v) => setData('realtime_driver', v)}>
                                            <SelectTrigger id="realtime_driver">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="polling">Polling (hosting compartido — recomendado)</SelectItem>
                                                <SelectItem value="reverb">Laravel Reverb (WebSockets propios)</SelectItem>
                                                <SelectItem value="pusher">Pusher / Ably (externo)</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                </div>

                                <div className="space-y-4 border-t pt-4">
                                    <h3 className="text-sm font-semibold">Superadministrador inicial</h3>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="admin_name">Nombre</Label>
                                            <Input id="admin_name" required value={data.admin_name} onChange={(e) => setData('admin_name', e.target.value)} />
                                            <InputError message={errors.admin_name} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="admin_username">Nombre de usuario / Nick</Label>
                                            <Input
                                                id="admin_username"
                                                required
                                                value={data.admin_username}
                                                onChange={(e) => setData('admin_username', e.target.value)}
                                                placeholder="Ej. carlos_admin"
                                            />
                                            <InputError message={errors.admin_username} />
                                        </div>
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="admin_email">Correo electrónico</Label>
                                            <Input
                                                id="admin_email"
                                                type="email"
                                                required
                                                value={data.admin_email}
                                                onChange={(e) => setData('admin_email', e.target.value)}
                                            />
                                            <InputError message={errors.admin_email} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="admin_password">Contraseña</Label>
                                            <Input
                                                id="admin_password"
                                                type="password"
                                                required
                                                value={data.admin_password}
                                                onChange={(e) => setData('admin_password', e.target.value)}
                                            />
                                            <InputError message={errors.admin_password} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="admin_password_confirmation">Confirmar contraseña</Label>
                                            <Input
                                                id="admin_password_confirmation"
                                                type="password"
                                                required
                                                value={data.admin_password_confirmation}
                                                onChange={(e) => setData('admin_password_confirmation', e.target.value)}
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className="space-y-3 border-t pt-4">
                                    <div className="flex items-center space-x-2">
                                        <Checkbox
                                            id="smtp_enabled"
                                            checked={data.smtp_enabled}
                                            onCheckedChange={(checked) => setData('smtp_enabled', Boolean(checked))}
                                        />
                                        <Label htmlFor="smtp_enabled">Configurar servidor SMTP (opcional; sin SMTP el Superadmin gestiona contraseñas)</Label>
                                    </div>

                                    {data.smtp_enabled && (
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="mail_host">SMTP Host</Label>
                                                <Input id="mail_host" value={data.mail_host} onChange={(e) => setData('mail_host', e.target.value)} />
                                                <InputError message={errors.mail_host} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="mail_port">Puerto</Label>
                                                <Input id="mail_port" value={data.mail_port} onChange={(e) => setData('mail_port', e.target.value)} />
                                                <InputError message={errors.mail_port} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="mail_username">Usuario SMTP</Label>
                                                <Input id="mail_username" value={data.mail_username} onChange={(e) => setData('mail_username', e.target.value)} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="mail_password">Contraseña SMTP</Label>
                                                <Input
                                                    id="mail_password"
                                                    type="password"
                                                    value={data.mail_password}
                                                    onChange={(e) => setData('mail_password', e.target.value)}
                                                />
                                            </div>
                                            <div className="grid gap-2 sm:col-span-2">
                                                <Label htmlFor="mail_from_address">Dirección remitente</Label>
                                                <Input
                                                    id="mail_from_address"
                                                    type="email"
                                                    value={data.mail_from_address}
                                                    onChange={(e) => setData('mail_from_address', e.target.value)}
                                                />
                                                <InputError message={errors.mail_from_address} />
                                            </div>
                                        </div>
                                    )}
                                </div>

                                <div className="flex justify-between pt-2">
                                    <Button type="button" variant="outline" onClick={() => setStep(2)}>
                                        Atrás
                                    </Button>
                                    <Button type="button" onClick={() => setStep(4)}>
                                        Revisar e instalar
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {step === 4 && (
                        <Card>
                            <CardHeader>
                                <CardTitle>4. Confirmar instalación</CardTitle>
                                <CardDescription>
                                    Se escribirá la configuración, se ejecutarán las migraciones y se bloqueará este asistente.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <dl className="grid grid-cols-2 gap-3 rounded-md border p-4 text-sm">
                                    <dt className="text-muted-foreground">Aplicación</dt>
                                    <dd className="font-medium">{data.app_name}</dd>
                                    <dt className="text-muted-foreground">Base de datos</dt>
                                    <dd className="font-medium">
                                        {data.db_connection.toUpperCase()} ({data.db_database})
                                    </dd>
                                    <dt className="text-muted-foreground">Tiempo real</dt>
                                    <dd className="font-medium">{data.realtime_driver}</dd>
                                    <dt className="text-muted-foreground">Superadministrador</dt>
                                    <dd className="font-medium">
                                        {data.admin_name} (@{data.admin_username} · {data.admin_email})
                                    </dd>
                                    <dt className="text-muted-foreground">SMTP</dt>
                                    <dd className="font-medium">{data.smtp_enabled ? `${data.mail_host}:${data.mail_port}` : 'Desactivado'}</dd>
                                </dl>

                                {Object.keys(errors).length > 0 && (
                                    <div className="space-y-1 rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">
                                        {Object.values(errors).map((msg, i) => (
                                            <div key={i}>{msg}</div>
                                        ))}
                                    </div>
                                )}

                                <div className="flex justify-between pt-2">
                                    <Button type="button" variant="outline" onClick={() => setStep(3)}>
                                        Atrás
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        {processing && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                                        Instalar CD Quiz
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    )}
                </form>
            </div>
        </div>
    );
}

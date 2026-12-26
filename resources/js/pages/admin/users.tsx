import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { KeyRound, Plus, Search, Shield, Trash2, UserCheck, UserX } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface AdminUserRow {
    id: number;
    name: string;
    username: string | null;
    email: string;
    role: 'superadmin' | 'creator';
    locale: string;
    is_active: boolean;
    oauth_provider: string | null;
    created_at: string | null;
}

interface Props {
    users: {
        data: AdminUserRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: {
        search: string;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Administración', href: '/admin/users' },
    { title: 'Usuarios', href: '/admin/users' },
];

export default function AdminUsers({ users, filters }: Props) {
    const { auth, flash } = usePage<SharedData>().props;
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.search ?? '');
    const [createOpen, setCreateOpen] = useState(false);
    const [resetTarget, setResetTarget] = useState<AdminUserRow | null>(null);

    const createForm = useForm({
        name: '',
        username: '',
        email: '',
        password: '',
        role: 'creator' as 'creator' | 'superadmin',
        locale: 'es',
    });

    const resetForm = useForm({
        password: '',
        password_confirmation: '',
    });

    const handleSearch: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/admin/users', { search }, { preserveState: true, replace: true });
    };

    const handleCreate: FormEventHandler = (e) => {
        e.preventDefault();
        createForm.post('/admin/users', {
            onSuccess: () => {
                createForm.reset();
                setCreateOpen(false);
            },
        });
    };

    const handleResetPassword: FormEventHandler = (e) => {
        e.preventDefault();
        if (!resetTarget) return;

        resetForm.post(`/admin/users/${resetTarget.id}/reset-password`, {
            onSuccess: () => {
                resetForm.reset();
                setResetTarget(null);
            },
        });
    };

    const toggleActive = (user: AdminUserRow) => {
        router.patch(`/admin/users/${user.id}`, { is_active: !user.is_active }, { preserveScroll: true });
    };

    const toggleRole = (user: AdminUserRow) => {
        const nextRole = user.role === 'superadmin' ? 'creator' : 'superadmin';
        router.patch(`/admin/users/${user.id}`, { role: nextRole }, { preserveScroll: true });
    };

    const deleteUser = (user: AdminUserRow) => {
        if (!window.confirm(`¿Eliminar permanentemente a ${user.email}?`)) return;
        router.delete(`/admin/users/${user.id}`, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('admin.users_title')} — CD Quiz`} />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">{t('admin.users_title')}</h1>
                        <p className="text-muted-foreground text-sm">{t('admin.users_subtitle')}</p>
                    </div>
                    <Button onClick={() => setCreateOpen(true)}>
                        <Plus className="mr-2 h-4 w-4" />
                        {t('admin.new_user')}
                    </Button>
                </div>

                {flash?.success && (
                    <div className="rounded-md border border-emerald-500/40 bg-emerald-500/10 p-3 text-sm text-emerald-700 dark:text-emerald-300">
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">{flash.error}</div>
                )}

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between gap-4">
                        <div>
                            <CardTitle>{t('admin.registered_accounts')}</CardTitle>
                            <CardDescription>{users.data.length}</CardDescription>
                        </div>
                        <form onSubmit={handleSearch} className="flex w-full max-w-xs gap-2">
                            <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('common.search')} />
                            <Button type="submit" variant="secondary" size="icon">
                                <Search className="h-4 w-4" />
                            </Button>
                        </form>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-muted-foreground border-b text-xs uppercase">
                                    <tr>
                                        <th className="py-3 pr-4">{t('admin.user')}</th>
                                        <th className="py-3 pr-4">{t('admin.role')}</th>
                                        <th className="py-3 pr-4">{t('admin.status')}</th>
                                        <th className="py-3 pr-4">OAuth</th>
                                        <th className="py-3 text-right">{t('common.actions')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {users.data.map((user) => {
                                        const isSelf = auth.user?.id === user.id;
                                        return (
                                            <tr key={user.id} className="hover:bg-muted/40">
                                                <td className="py-3 pr-4">
                                                    <div className="font-medium">
                                                        {user.name}{' '}
                                                        {user.username && <span className="text-muted-foreground text-xs">@{user.username}</span>}
                                                    </div>
                                                    <div className="text-muted-foreground text-xs">{user.email}</div>
                                                </td>
                                                <td className="py-3 pr-4">
                                                    <Badge variant={user.role === 'superadmin' ? 'default' : 'secondary'}>
                                                        {user.role === 'superadmin' ? 'Superadmin' : 'Creador'}
                                                    </Badge>
                                                </td>
                                                <td className="py-3 pr-4">
                                                    <Badge variant={user.is_active ? 'outline' : 'destructive'}>
                                                        {user.is_active ? 'Activo' : 'Desactivado'}
                                                    </Badge>
                                                </td>
                                                <td className="text-muted-foreground py-3 pr-4 text-xs">{user.oauth_provider ?? 'Local'}</td>
                                                <td className="py-3 text-right">
                                                    <div className="inline-flex items-center gap-1">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            title="Restablecer contraseña"
                                                            onClick={() => setResetTarget(user)}
                                                        >
                                                            <KeyRound className="h-4 w-4" />
                                                        </Button>
                                                        {!isSelf && (
                                                            <>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    title="Cambiar rol"
                                                                    onClick={() => toggleRole(user)}
                                                                >
                                                                    <Shield className="h-4 w-4" />
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    title={user.is_active ? 'Desactivar' : 'Activar'}
                                                                    onClick={() => toggleActive(user)}
                                                                >
                                                                    {user.is_active ? (
                                                                        <UserX className="h-4 w-4 text-amber-600" />
                                                                    ) : (
                                                                        <UserCheck className="h-4 w-4 text-emerald-600" />
                                                                    )}
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    title="Eliminar usuario"
                                                                    onClick={() => deleteUser(user)}
                                                                >
                                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                                </Button>
                                                            </>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Nuevo usuario</DialogTitle>
                        <DialogDescription>Crea una cuenta directamente sin necesidad de correo SMTP.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleCreate} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="new_name">Nombre</Label>
                            <Input id="new_name" required value={createForm.data.name} onChange={(e) => createForm.setData('name', e.target.value)} />
                            <InputError message={createForm.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="new_username">Username (opcional)</Label>
                            <Input
                                id="new_username"
                                value={createForm.data.username}
                                onChange={(e) => createForm.setData('username', e.target.value)}
                                placeholder="Se genera automáticamente si se deja vacío"
                            />
                            <InputError message={createForm.errors.username} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="new_email">Email</Label>
                            <Input
                                id="new_email"
                                type="email"
                                required
                                value={createForm.data.email}
                                onChange={(e) => createForm.setData('email', e.target.value)}
                            />
                            <InputError message={createForm.errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="new_password">Contraseña</Label>
                            <Input
                                id="new_password"
                                type="password"
                                required
                                value={createForm.data.password}
                                onChange={(e) => createForm.setData('password', e.target.value)}
                            />
                            <InputError message={createForm.errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="new_role">Rol</Label>
                            <Select value={createForm.data.role} onValueChange={(v) => createForm.setData('role', v as 'creator' | 'superadmin')}>
                                <SelectTrigger id="new_role">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="creator">Creador / Host</SelectItem>
                                    <SelectItem value="superadmin">Superadministrador</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={createForm.processing}>
                                Crear usuario
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={resetTarget !== null} onOpenChange={(open) => !open && setResetTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Restablecer contraseña</DialogTitle>
                        <DialogDescription>Define una nueva contraseña para {resetTarget?.email}.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleResetPassword} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="reset_password">Nueva contraseña</Label>
                            <Input
                                id="reset_password"
                                type="password"
                                required
                                value={resetForm.data.password}
                                onChange={(e) => resetForm.setData('password', e.target.value)}
                            />
                            <InputError message={resetForm.errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="reset_password_confirmation">Confirmar contraseña</Label>
                            <Input
                                id="reset_password_confirmation"
                                type="password"
                                required
                                value={resetForm.data.password_confirmation}
                                onChange={(e) => resetForm.setData('password_confirmation', e.target.value)}
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setResetTarget(null)}>
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={resetForm.processing}>
                                Guardar nueva contraseña
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

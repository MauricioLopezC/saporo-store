import { Head, Link, router, usePage } from '@inertiajs/react';
import { PencilIcon, PlusIcon, TrashIcon } from 'lucide-react';
import { useState } from 'react';
import UserController, {
    index as usersIndex,
} from '@/actions/App/Http/Controllers/Users/UserController';
import ConfirmDialog from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export default function UsersIndex({
    users,
    roles,
}: {
    users: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Users.UserData
    >;
    roles: App.Data.Shared.EnumOptionData[];
}) {
    const { flash, auth } = usePage().props;

    const roleLabel = (value: string) =>
        roles.find((r) => r.value === value)?.label ?? value;

    const isAdmin = auth.user.role === 'admin';
    const [deletingUser, setDeletingUser] =
        useState<App.Data.Users.UserData | null>(null);

    function handleDelete(user: App.Data.Users.UserData) {
        setDeletingUser(user);
    }

    function confirmDelete() {
        if (!deletingUser) {
            return;
        }

        router.delete(UserController.destroy.url(deletingUser), {
            preserveScroll: true,
            onFinish: () => setDeletingUser(null),
        });
    }

    return (
        <>
            <Head title="Usuarios" />

            <div className="space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Usuarios
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {users.meta.total} usuario
                            {users.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={UserController.create.url()}>
                            <PlusIcon />
                            Nuevo usuario
                        </Link>
                    </Button>
                </div>

                {flash.success && (
                    <div className="rounded-md border border-border bg-muted/40 px-4 py-3 text-sm text-foreground">
                        {flash.success}
                    </div>
                )}

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Listado de usuarios"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Nombre
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Correo
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Rol
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Sucursal por defecto
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {users.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay usuarios registrados.
                                    </td>
                                </tr>
                            )}
                            {users.data.map((user) => (
                                <tr key={user.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3 font-medium">
                                        {user.name}
                                        {user.id === auth.user.id && (
                                            <span className="ml-2 text-xs text-muted-foreground">
                                                (tú)
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {user.email}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                user.role === 'admin'
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {roleLabel(user.role)}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {user.default_branch?.name ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center justify-end gap-2">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={UserController.edit.url(
                                                        user,
                                                    )}
                                                >
                                                    <PencilIcon />
                                                    <span className="sr-only">
                                                        Editar
                                                    </span>
                                                </Link>
                                            </Button>
                                            {isAdmin &&
                                                user.id !== auth.user.id && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        className="text-destructive hover:text-destructive"
                                                        onClick={() =>
                                                            handleDelete(user)
                                                        }
                                                    >
                                                        <TrashIcon />
                                                        <span className="sr-only">
                                                            Eliminar
                                                        </span>
                                                    </Button>
                                                )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {users.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {users.links.map((link, i) => (
                            <Button
                                key={i}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                asChild={!!link.url && !link.active}
                            >
                                {link.url && !link.active ? (
                                    <Link
                                        href={link.url}
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : (
                                    <span
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                )}
                            </Button>
                        ))}
                    </div>
                )}
            </div>

            <ConfirmDialog
                open={deletingUser !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingUser(null);
                    }
                }}
                title="Eliminar usuario"
                description={
                    deletingUser
                        ? `¿Eliminar al usuario "${deletingUser.name}"? Esta acción no se puede deshacer.`
                        : ''
                }
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [{ title: 'Usuarios', href: usersIndex.url() }],
};

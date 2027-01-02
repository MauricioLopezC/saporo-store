import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { PencilIcon, PlusIcon, TrashIcon } from 'lucide-react';
import { useState } from 'react';
import BranchController, {
    index as branchesIndex,
} from '@/actions/App/Http/Controllers/Branches/BranchController';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function BranchesIndex({
    branches,
}: {
    branches: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Branches.BranchData
    >;
}) {
    const { flash } = usePage().props;

    const [formOpen, setFormOpen] = useState(false);
    const [editingBranch, setEditingBranch] =
        useState<App.Data.Branches.BranchData | null>(null);
    const [deletingBranch, setDeletingBranch] =
        useState<App.Data.Branches.BranchData | null>(null);

    const form = useForm({
        name: '',
        sale_prefix: '',
        address: '',
        phone: '',
        is_active: true,
    });

    function openCreate() {
        setEditingBranch(null);
        form.setData({
            name: '',
            sale_prefix: '',
            address: '',
            phone: '',
            is_active: true,
        });
        form.clearErrors();
        setFormOpen(true);
    }

    function openEdit(branch: App.Data.Branches.BranchData) {
        setEditingBranch(branch);
        form.setData({
            name: branch.name,
            sale_prefix: branch.sale_prefix ?? '',
            address: branch.address,
            phone: branch.phone ?? '',
            is_active: branch.is_active,
        });
        form.clearErrors();
        setFormOpen(true);
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();

        if (editingBranch) {
            form.put(BranchController.update.url(editingBranch), {
                preserveScroll: true,
                onSuccess: () => setFormOpen(false),
            });

            return;
        }

        form.post(BranchController.store.url(), {
            preserveScroll: true,
            onSuccess: () => setFormOpen(false),
        });
    }

    function confirmDelete() {
        if (!deletingBranch) {
            return;
        }

        router.delete(BranchController.destroy.url(deletingBranch), {
            preserveScroll: true,
            onFinish: () => setDeletingBranch(null),
        });
    }

    return (
        <>
            <Head title="Sucursales" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Sucursales
                        </h1>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {branches.meta.total} sucursal
                            {branches.meta.total !== 1 ? 'es' : ''} registrada
                            {branches.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    <Button type="button" onClick={openCreate}>
                        <PlusIcon className="size-4" aria-hidden="true" />
                        Nueva sucursal
                    </Button>
                </div>

                {(flash as { success?: string }).success && (
                    <div className="rounded-md border border-border bg-muted/40 px-4 py-3 text-sm text-foreground">
                        {(flash as { success?: string }).success}
                    </div>
                )}

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Listado de sucursales"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Nombre
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Prefijo
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Dirección
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Teléfono
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Estado
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {branches.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay sucursales registradas.
                                    </td>
                                </tr>
                            )}
                            {branches.data.map((branch) => (
                                <tr
                                    key={branch.id}
                                    className="hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3 font-medium">
                                        {branch.name}
                                    </td>
                                    <td className="px-4 py-3 font-mono text-xs">
                                        {branch.sale_prefix ? (
                                            <Badge variant="outline">
                                                {branch.sale_prefix}
                                            </Badge>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                VTA
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {branch.address}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {branch.phone ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                branch.is_active
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {branch.is_active
                                                ? 'Activa'
                                                : 'Inactiva'}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center justify-end gap-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => openEdit(branch)}
                                            >
                                                <PencilIcon
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                <span className="sr-only">
                                                    Editar
                                                </span>
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="text-destructive hover:text-destructive"
                                                onClick={() =>
                                                    setDeletingBranch(branch)
                                                }
                                            >
                                                <TrashIcon
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                <span className="sr-only">
                                                    Eliminar
                                                </span>
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {branches.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {branches.links.map((link, i) => (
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

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            {editingBranch
                                ? 'Editar sucursal'
                                : 'Nueva sucursal'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingBranch
                                ? `Modificando "${editingBranch.name}"`
                                : 'Registrá una nueva sucursal de la ferretería.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="branch-name">Nombre</Label>
                                <Input
                                    id="branch-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    autoComplete="off"
                                    placeholder="Ej: Sucursal Centro"
                                    required
                                    autoFocus
                                />
                                <InputError message={form.errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="branch-prefix">
                                    Prefijo de venta
                                </Label>
                                <Input
                                    id="branch-prefix"
                                    value={form.data.sale_prefix}
                                    onChange={(e) =>
                                        form.setData(
                                            'sale_prefix',
                                            e.target.value,
                                        )
                                    }
                                    autoComplete="off"
                                    maxLength={10}
                                    placeholder="Ej: SUC1"
                                />
                                <p className="text-xs text-muted-foreground">
                                    Opcional. Si se omite, se usa VTA.
                                </p>
                                <InputError message={form.errors.sale_prefix} />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="branch-address">Dirección</Label>
                            <Input
                                id="branch-address"
                                value={form.data.address}
                                onChange={(e) =>
                                    form.setData('address', e.target.value)
                                }
                                autoComplete="street-address"
                                placeholder="Ej: Av. Principal #123"
                                required
                            />
                            <InputError message={form.errors.address} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="branch-phone">Teléfono</Label>
                            <Input
                                id="branch-phone"
                                value={form.data.phone}
                                onChange={(e) =>
                                    form.setData('phone', e.target.value)
                                }
                                autoComplete="tel"
                                placeholder="Opcional"
                            />
                            <InputError message={form.errors.phone} />
                        </div>

                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="branch-is-active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', Boolean(checked))
                                }
                            />
                            <Label htmlFor="branch-is-active">
                                Sucursal activa
                            </Label>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setFormOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Guardando...'
                                    : editingBranch
                                      ? 'Guardar cambios'
                                      : 'Registrar sucursal'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deletingBranch !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingBranch(null);
                    }
                }}
                title="Eliminar sucursal"
                description={
                    deletingBranch
                        ? `¿Eliminar la sucursal "${deletingBranch.name}"? Esta acción no se puede deshacer.`
                        : ''
                }
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
    );
}

BranchesIndex.layout = {
    breadcrumbs: [{ title: 'Sucursales', href: branchesIndex.url() }],
};

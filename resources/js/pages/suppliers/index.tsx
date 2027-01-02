import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { PencilIcon, PlusIcon, TrashIcon } from 'lucide-react';
import { useState } from 'react';
import SupplierController, {
    index as suppliersIndex,
} from '@/actions/App/Http/Controllers/Suppliers/SupplierController';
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

export default function SuppliersIndex({
    suppliers,
}: {
    suppliers: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Suppliers.SupplierData
    >;
}) {
    const { flash } = usePage().props;

    const [formOpen, setFormOpen] = useState(false);
    const [editingSupplier, setEditingSupplier] =
        useState<App.Data.Suppliers.SupplierData | null>(null);
    const [deletingSupplier, setDeletingSupplier] =
        useState<App.Data.Suppliers.SupplierData | null>(null);

    const form = useForm({
        name: '',
        contact_name: '',
        email: '',
        phone: '',
        address: '',
        is_active: true,
    });

    function openCreate() {
        setEditingSupplier(null);
        form.setData({
            name: '',
            contact_name: '',
            email: '',
            phone: '',
            address: '',
            is_active: true,
        });
        form.clearErrors();
        setFormOpen(true);
    }

    function openEdit(supplier: App.Data.Suppliers.SupplierData) {
        setEditingSupplier(supplier);
        form.setData({
            name: supplier.name,
            contact_name: supplier.contact_name ?? '',
            email: supplier.email ?? '',
            phone: supplier.phone ?? '',
            address: supplier.address ?? '',
            is_active: supplier.is_active,
        });
        form.clearErrors();
        setFormOpen(true);
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();

        if (editingSupplier) {
            form.put(SupplierController.update.url(editingSupplier), {
                preserveScroll: true,
                onSuccess: () => setFormOpen(false),
            });

            return;
        }

        form.post(SupplierController.store.url(), {
            preserveScroll: true,
            onSuccess: () => setFormOpen(false),
        });
    }

    function confirmDelete() {
        if (!deletingSupplier) {
            return;
        }

        router.delete(SupplierController.destroy.url(deletingSupplier), {
            preserveScroll: true,
            onFinish: () => setDeletingSupplier(null),
        });
    }

    return (
        <>
            <Head title="Proveedores" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Proveedores
                        </h1>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {suppliers.meta.total} proveedor
                            {suppliers.meta.total !== 1 ? 'es' : ''} registrado
                            {suppliers.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    <Button type="button" onClick={openCreate}>
                        <PlusIcon className="size-4" aria-hidden="true" />
                        Nuevo proveedor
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
                    aria-label="Listado de proveedores"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Nombre
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Contacto
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Email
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
                            {suppliers.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay proveedores registrados.
                                    </td>
                                </tr>
                            )}
                            {suppliers.data.map((supplier) => (
                                <tr
                                    key={supplier.id}
                                    className="hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3 font-medium">
                                        {supplier.name}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {supplier.contact_name ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {supplier.email ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {supplier.phone ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                supplier.is_active
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {supplier.is_active
                                                ? 'Activo'
                                                : 'Inactivo'}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center justify-end gap-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    openEdit(supplier)
                                                }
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
                                                    setDeletingSupplier(
                                                        supplier,
                                                    )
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

                {suppliers.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {suppliers.links.map((link, i) => (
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
                            {editingSupplier
                                ? 'Editar proveedor'
                                : 'Nuevo proveedor'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingSupplier
                                ? `Modificando "${editingSupplier.name}"`
                                : 'Registrá un nuevo proveedor.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="sup-name">Nombre</Label>
                                <Input
                                    id="sup-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    autoComplete="organization"
                                    placeholder="Ej: Distribuidora ABC"
                                    required
                                    autoFocus
                                />
                                <InputError message={form.errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="sup-contact">
                                    Nombre de contacto
                                </Label>
                                <Input
                                    id="sup-contact"
                                    value={form.data.contact_name}
                                    onChange={(e) =>
                                        form.setData(
                                            'contact_name',
                                            e.target.value,
                                        )
                                    }
                                    autoComplete="name"
                                    placeholder="Opcional"
                                />
                                <InputError
                                    message={form.errors.contact_name}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="sup-email">Email</Label>
                                <Input
                                    id="sup-email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    autoComplete="email"
                                    placeholder="Opcional"
                                />
                                <InputError message={form.errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="sup-phone">Teléfono</Label>
                                <Input
                                    id="sup-phone"
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData('phone', e.target.value)
                                    }
                                    autoComplete="tel"
                                    placeholder="Opcional"
                                />
                                <InputError message={form.errors.phone} />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="sup-address">Dirección</Label>
                            <Input
                                id="sup-address"
                                value={form.data.address}
                                onChange={(e) =>
                                    form.setData('address', e.target.value)
                                }
                                autoComplete="street-address"
                                placeholder="Opcional"
                            />
                            <InputError message={form.errors.address} />
                        </div>

                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="sup-is-active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', Boolean(checked))
                                }
                            />
                            <Label htmlFor="sup-is-active">
                                Proveedor activo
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
                                    : editingSupplier
                                      ? 'Guardar cambios'
                                      : 'Registrar proveedor'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deletingSupplier !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingSupplier(null);
                    }
                }}
                title="Eliminar proveedor"
                description={
                    deletingSupplier
                        ? `¿Eliminar el proveedor "${deletingSupplier.name}"? Esta acción no se puede deshacer.`
                        : ''
                }
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
    );
}

SuppliersIndex.layout = {
    breadcrumbs: [{ title: 'Proveedores', href: suppliersIndex.url() }],
};

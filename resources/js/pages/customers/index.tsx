import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { EyeIcon, PencilIcon, PlusIcon, TrashIcon } from 'lucide-react';
import { useState } from 'react';
import CustomerController, {
    index as customersIndex,
} from '@/actions/App/Http/Controllers/Customers/CustomerController';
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

export default function CustomersIndex({
    customers,
}: {
    customers: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Customers.CustomerData
    >;
}) {
    const { flash } = usePage().props;

    const [formOpen, setFormOpen] = useState(false);
    const [editingCustomer, setEditingCustomer] =
        useState<App.Data.Customers.CustomerData | null>(null);
    const [deletingCustomer, setDeletingCustomer] =
        useState<App.Data.Customers.CustomerData | null>(null);

    const form = useForm({
        name: '',
        email: '',
        phone: '',
        address: '',
        is_active: true,
    });

    function openCreate() {
        setEditingCustomer(null);
        form.setData({
            name: '',
            email: '',
            phone: '',
            address: '',
            is_active: true,
        });
        form.clearErrors();
        setFormOpen(true);
    }

    function openEdit(customer: App.Data.Customers.CustomerData) {
        setEditingCustomer(customer);
        form.setData({
            name: customer.name,
            email: customer.email ?? '',
            phone: customer.phone ?? '',
            address: customer.address ?? '',
            is_active: customer.is_active,
        });
        form.clearErrors();
        setFormOpen(true);
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();

        if (editingCustomer) {
            form.put(CustomerController.update.url(editingCustomer), {
                preserveScroll: true,
                onSuccess: () => setFormOpen(false),
            });

            return;
        }

        form.post(CustomerController.store.url(), {
            preserveScroll: true,
            onSuccess: () => setFormOpen(false),
        });
    }

    function confirmDelete() {
        if (!deletingCustomer) {
            return;
        }

        router.delete(CustomerController.destroy.url(deletingCustomer), {
            preserveScroll: true,
            onFinish: () => setDeletingCustomer(null),
        });
    }

    return (
        <>
            <Head title="Clientes" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Clientes
                        </h1>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {customers.meta.total} cliente
                            {customers.meta.total !== 1 ? 's' : ''} registrado
                            {customers.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    <Button type="button" onClick={openCreate}>
                        <PlusIcon className="size-4" aria-hidden="true" />
                        Nuevo cliente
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
                    aria-label="Listado de clientes"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Nombre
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
                            {customers.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay clientes registrados.
                                    </td>
                                </tr>
                            )}
                            {customers.data.map((customer) => (
                                <tr
                                    key={customer.id}
                                    className="hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3 font-medium">
                                        {customer.name}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {customer.email}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {customer.phone}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                customer.is_active
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {customer.is_active
                                                ? 'Activo'
                                                : 'Inactivo'}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center justify-end gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={CustomerController.show.url(
                                                        customer,
                                                    )}
                                                >
                                                    <EyeIcon
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    <span className="sr-only">
                                                        Ver
                                                    </span>
                                                </Link>
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    openEdit(customer)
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
                                                    setDeletingCustomer(
                                                        customer,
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

                {customers.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {customers.links.map((link, i) => (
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
                            {editingCustomer
                                ? 'Editar cliente'
                                : 'Nuevo cliente'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingCustomer
                                ? `Modificando "${editingCustomer.name}"`
                                : 'Registrá un nuevo cliente de la ferretería.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="cust-name">Nombre completo</Label>
                            <Input
                                id="cust-name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                autoComplete="name"
                                placeholder="Ej: Juan Pérez"
                                required
                                autoFocus
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="cust-email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="cust-email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    autoComplete="email"
                                    placeholder="juan@ejemplo.com"
                                    required
                                />
                                <InputError message={form.errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="cust-phone">Teléfono</Label>
                                <Input
                                    id="cust-phone"
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData('phone', e.target.value)
                                    }
                                    autoComplete="tel"
                                    placeholder="Ej: +54 11 5555-0100"
                                    required
                                />
                                <InputError message={form.errors.phone} />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="cust-address">Dirección</Label>
                            <Input
                                id="cust-address"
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
                                id="cust-is-active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', Boolean(checked))
                                }
                            />
                            <Label htmlFor="cust-is-active">
                                Cliente activo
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
                                    : editingCustomer
                                      ? 'Guardar cambios'
                                      : 'Registrar cliente'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deletingCustomer !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingCustomer(null);
                    }
                }}
                title="Eliminar cliente"
                description={
                    deletingCustomer
                        ? `¿Eliminar al cliente "${deletingCustomer.name}"? Esta acción no se puede deshacer.`
                        : ''
                }
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
    );
}

CustomersIndex.layout = {
    breadcrumbs: [{ title: 'Clientes', href: customersIndex.url() }],
};

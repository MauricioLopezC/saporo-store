import { Head, Link, router, usePage } from '@inertiajs/react';
import { EyeIcon, PlusIcon, TrashIcon } from 'lucide-react';
import { useState } from 'react';
import SaleController, {
    index as salesIndex,
} from '@/actions/App/Http/Controllers/Sales/SaleController';
import ConfirmDialog from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const statusVariant: Record<string, 'default' | 'secondary' | 'destructive'> = {
    COMPLETED: 'default',
    PENDING: 'secondary',
    CANCELLED: 'destructive',
};

export default function SalesIndex({
    sales,
    branches,
    filters,
    statuses,
}: {
    sales: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Sales.SaleData
    >;
    branches: App.Data.Shared.OptionData[];
    filters: { status?: string; branch_id?: string };
    statuses: App.Data.Shared.EnumOptionData[];
}) {
    const { flash } = usePage().props;
    const [deletingSale, setDeletingSale] =
        useState<App.Data.Sales.SaleData | null>(null);

    function handleFilter(key: string, value: string) {
        router.get(
            salesIndex.url(),
            { ...filters, [key]: value || undefined },
            { preserveState: true, replace: true },
        );
    }

    function handleDelete(sale: App.Data.Sales.SaleData) {
        setDeletingSale(sale);
    }

    function confirmDelete() {
        if (!deletingSale) {
            return;
        }

        router.delete(SaleController.destroy.url(deletingSale), {
            preserveScroll: true,
            onFinish: () => setDeletingSale(null),
        });
    }

    return (
        <>
            <Head title="Ventas" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Ventas
                        </h1>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {sales.meta.total} venta
                            {sales.meta.total !== 1 ? 's' : ''} registrada
                            {sales.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <Select
                            value={filters.status ?? 'all'}
                            onValueChange={(value) =>
                                handleFilter(
                                    'status',
                                    value === 'all' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                aria-label="Filtrar por estado"
                                className="w-44"
                            >
                                <SelectValue placeholder="Todos los estados" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todos los estados
                                </SelectItem>
                                {statuses.map((s) => (
                                    <SelectItem key={s.value} value={s.value}>
                                        {s.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select
                            value={filters.branch_id ?? 'all'}
                            onValueChange={(value) =>
                                handleFilter(
                                    'branch_id',
                                    value === 'all' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                aria-label="Filtrar por sucursal"
                                className="w-48"
                            >
                                <SelectValue placeholder="Todas las sucursales" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todas las sucursales
                                </SelectItem>
                                {branches.map((b) => (
                                    <SelectItem key={b.id} value={String(b.id)}>
                                        {b.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Button asChild>
                            <Link href={SaleController.create.url()}>
                                <PlusIcon
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Nueva venta
                            </Link>
                        </Button>
                    </div>
                </div>

                {(flash as { success?: string }).success && (
                    <div className="rounded-md border border-border bg-muted/40 px-4 py-3 text-sm text-foreground">
                        {(flash as { success?: string }).success}
                    </div>
                )}

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Listado de ventas"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    N° Venta
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Sucursal
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Cliente
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Usuario
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Total
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Pago
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Estado
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Fecha
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {sales.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={9}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay ventas registradas.
                                    </td>
                                </tr>
                            )}
                            {sales.data.map((sale) => (
                                <tr key={sale.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3 font-mono text-xs font-medium">
                                        {sale.sale_number}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {sale.branch?.name ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {sale.customer?.name ??
                                            'Consumidor final'}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {sale.user?.name ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium tabular-nums">
                                        ${Number(sale.total).toFixed(2)}
                                    </td>
                                    <td className="px-4 py-3">
                                        {sale.payments &&
                                        sale.payments.length > 0 ? (
                                            <div className="flex flex-wrap gap-1">
                                                {sale.payments.map((p) => (
                                                    <Badge
                                                        key={p.id}
                                                        variant="outline"
                                                        className="text-xs font-normal"
                                                    >
                                                        {p.payment_method_label}
                                                    </Badge>
                                                ))}
                                            </div>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                statusVariant[sale.status] ??
                                                'secondary'
                                            }
                                        >
                                            {statuses.find(
                                                (s) => s.value === sale.status,
                                            )?.label ?? sale.status}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-xs text-muted-foreground">
                                        {sale.created_at
                                            ? new Date(
                                                  sale.created_at,
                                              ).toLocaleDateString('es', {
                                                  day: 'numeric',
                                                  month: 'short',
                                                  year: 'numeric',
                                              })
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center justify-end gap-2">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={SaleController.show.url(
                                                        sale,
                                                    )}
                                                >
                                                    <EyeIcon />
                                                    <span className="sr-only">
                                                        Ver
                                                    </span>
                                                </Link>
                                            </Button>
                                            {sale.status === 'PENDING' && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="text-destructive hover:text-destructive"
                                                    onClick={() =>
                                                        handleDelete(sale)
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

                {sales.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {sales.links.map((link, i) => (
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
                open={deletingSale !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingSale(null);
                    }
                }}
                title="Eliminar venta"
                description={
                    deletingSale
                        ? `¿Eliminar la venta "${deletingSale.sale_number}"? Esta acción no se puede deshacer.`
                        : ''
                }
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
    );
}

SalesIndex.layout = {
    breadcrumbs: [{ title: 'Ventas', href: salesIndex.url() }],
};

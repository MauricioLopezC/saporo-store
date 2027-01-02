import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ClipboardListIcon,
    EyeIcon,
    PencilIcon,
    PlusIcon,
    SearchIcon,
    TrashIcon,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import PurchaseController, {
    index as purchasesIndex,
} from '@/actions/App/Http/Controllers/Purchases/PurchaseController';
import ConfirmDialog from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const statusVariant: Record<
    string,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    DRAFT: 'secondary',
    ORDERED: 'outline',
    RECEIVED: 'default',
    CANCELLED: 'destructive',
};

export default function PurchasesIndex({
    purchases,
    branches,
    suppliers,
    statuses,
    filters,
    lowStockGroups = [],
}: {
    purchases: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Purchases.PurchaseData
    >;
    branches: App.Data.Shared.OptionData[];
    suppliers: App.Data.Shared.OptionData[];
    statuses: App.Data.Shared.EnumOptionData[];
    filters: {
        search?: string;
        status?: string;
        branch_id?: string;
        supplier_id?: string;
    };
    lowStockGroups?: App.Data.Purchases.LowStockSupplierGroupData[];
}) {
    const { flash } = usePage().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const [prevFilterSearch, setPrevFilterSearch] = useState(filters.search);
    const isFirstRender = useRef(true);

    if (prevFilterSearch !== filters.search) {
        setPrevFilterSearch(filters.search);
        setSearch(filters.search ?? '');
    }

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;

            return;
        }

        if (search === (filters.search ?? '')) {
            return;
        }

        const timeout = setTimeout(() => {
            router.get(
                purchasesIndex.url(),
                { ...filters, search: search || undefined },
                { preserveState: true, replace: true },
            );
        }, 300);

        return () => clearTimeout(timeout);
    }, [search, filters]);

    function handleFilter(key: string, value: string) {
        router.get(
            purchasesIndex.url(),
            { ...filters, [key]: value || undefined },
            { preserveState: true, replace: true },
        );
    }

    const [deletingPurchase, setDeletingPurchase] =
        useState<App.Data.Purchases.PurchaseData | null>(null);

    function handleDelete(purchase: App.Data.Purchases.PurchaseData) {
        setDeletingPurchase(purchase);
    }

    function confirmDelete() {
        if (!deletingPurchase) {
            return;
        }

        router.delete(PurchaseController.destroy.url(deletingPurchase), {
            preserveScroll: true,
            onFinish: () => setDeletingPurchase(null),
        });
    }

    return (
        <>
            <Head title="Compras" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Compras a proveedores
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {purchases.meta.total} compra
                            {purchases.meta.total !== 1 ? 's' : ''} registrada
                            {purchases.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={PurchaseController.create.url()}>
                            <PlusIcon />
                            Nueva compra
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <div className="relative w-64">
                        <SearchIcon className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            placeholder="Buscar N° compra o comprobante..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="pl-9"
                        />
                    </div>
                    <Select
                        value={filters.status ?? 'all'}
                        onValueChange={(value) =>
                            handleFilter('status', value === 'all' ? '' : value)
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
                        value={filters.supplier_id ?? 'all'}
                        onValueChange={(value) =>
                            handleFilter(
                                'supplier_id',
                                value === 'all' ? '' : value,
                            )
                        }
                    >
                        <SelectTrigger
                            aria-label="Filtrar por proveedor"
                            className="w-48"
                        >
                            <SelectValue placeholder="Todos los proveedores" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todos los proveedores
                            </SelectItem>
                            {suppliers.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.name}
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
                </div>

                {(flash as any).success && (
                    <div className="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800/30 dark:bg-green-900/20 dark:text-green-400">
                        {(flash as any).success}
                    </div>
                )}

                {(flash as any).error && (
                    <div className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800/30 dark:bg-red-900/20 dark:text-red-400">
                        {(flash as any).error}
                    </div>
                )}

                {lowStockGroups.length > 0 && (
                    <div className="rounded-md border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-800/40 dark:bg-amber-950/20">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2 text-sm font-medium text-amber-900 dark:text-amber-200">
                                <ClipboardListIcon className="size-4" />
                                Reposición rápida desde alertas de stock bajo
                            </div>
                            <span className="text-xs text-amber-800/80 dark:text-amber-300/80">
                                Seleccioná un proveedor para crear un borrador
                                prellenado
                            </span>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {lowStockGroups.map((group) => (
                                <Button
                                    key={`${group.branch_id}-${group.supplier_id}`}
                                    variant="outline"
                                    size="sm"
                                    asChild
                                    className="bg-background"
                                >
                                    <Link
                                        href={PurchaseController.create.url({
                                            query: {
                                                from_low_stock: '1',
                                                branch_id: group.branch_id,
                                                supplier_id: group.supplier_id,
                                            },
                                        })}
                                    >
                                        {group.supplier_name} (
                                        {group.branch_name}) ·{' '}
                                        {group.items_count}{' '}
                                        {group.items_count === 1
                                            ? 'prod.'
                                            : 'prods.'}
                                    </Link>
                                </Button>
                            ))}
                        </div>
                    </div>
                )}

                <div className="rounded-md border">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    N° Compra
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Proveedor
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Sucursal
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Comprobante
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Total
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
                            {purchases.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={8}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay compras registradas.
                                    </td>
                                </tr>
                            )}
                            {purchases.data.map((purchase) => {
                                const canEdit =
                                    purchase.status === 'DRAFT' ||
                                    purchase.status === 'ORDERED';
                                const canDelete =
                                    purchase.status === 'DRAFT' ||
                                    purchase.status === 'CANCELLED';

                                return (
                                    <tr
                                        key={purchase.id}
                                        className="hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-3 font-mono text-xs font-medium">
                                            <Link
                                                href={PurchaseController.show.url(
                                                    purchase,
                                                )}
                                                className="hover:underline"
                                            >
                                                {purchase.purchase_number}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3 font-medium">
                                            {purchase.supplier?.name ?? '—'}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {purchase.branch?.name ?? '—'}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                            {purchase.invoice_number ?? '—'}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">
                                            ${Number(purchase.total).toFixed(2)}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    statusVariant[
                                                        purchase.status
                                                    ] ?? 'secondary'
                                                }
                                            >
                                                {purchase.status_label}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-xs text-muted-foreground">
                                            {purchase.created_at
                                                ? new Date(
                                                      purchase.created_at,
                                                  ).toLocaleDateString('es', {
                                                      day: 'numeric',
                                                      month: 'short',
                                                      year: 'numeric',
                                                  })
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    asChild
                                                >
                                                    <Link
                                                        href={PurchaseController.show.url(
                                                            purchase,
                                                        )}
                                                    >
                                                        <EyeIcon />
                                                        <span className="sr-only">
                                                            Ver
                                                        </span>
                                                    </Link>
                                                </Button>
                                                {canEdit && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={PurchaseController.edit.url(
                                                                purchase,
                                                            )}
                                                        >
                                                            <PencilIcon />
                                                            <span className="sr-only">
                                                                Editar
                                                            </span>
                                                        </Link>
                                                    </Button>
                                                )}
                                                {canDelete && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        className="text-destructive hover:text-destructive"
                                                        onClick={() =>
                                                            handleDelete(
                                                                purchase,
                                                            )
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
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {purchases.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {purchases.links.map((link, i) => (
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
                                        preserveScroll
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
                open={deletingPurchase !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingPurchase(null);
                    }
                }}
                title="Eliminar compra"
                description={
                    deletingPurchase
                        ? `¿Eliminar la compra "${deletingPurchase.purchase_number}"? Esta acción no se puede deshacer.`
                        : ''
                }
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
    );
}

PurchasesIndex.layout = {
    breadcrumbs: [{ title: 'Compras', href: purchasesIndex.url() }],
};

import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowUpDownIcon,
    ClipboardListIcon,
    Settings2Icon,
    PlusIcon,
    SearchIcon,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ProductStockController from '@/actions/App/Http/Controllers/Inventory/ProductStockController';
import { index as stockIndex } from '@/actions/App/Http/Controllers/Inventory/ProductStockController';
import StockMovementController from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
import PurchaseController from '@/actions/App/Http/Controllers/Purchases/PurchaseController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export default function ProductStockIndex({
    stocks,
    branches,
    filters,
    lowStockGroups = [],
}: {
    stocks: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Inventory.ProductStockData
    >;
    branches: App.Data.Shared.OptionData[];
    filters: { search?: string; branch_id?: string; low_stock?: string };
    lowStockGroups?: App.Data.Purchases.LowStockSupplierGroupData[];
}) {
    const { auth, flash } = usePage().props;
    const canManageProductStock = Boolean(auth.can?.manageProductStock);
    const canManagePurchases = Boolean(auth.can?.managePurchases);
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
                stockIndex.url(),
                { ...filters, search: search || undefined },
                { preserveState: true, replace: true },
            );
        }, 300);

        return () => clearTimeout(timeout);
    }, [search, filters]);

    function handleFilter(key: string, value: string) {
        router.get(
            stockIndex.url(),
            { ...filters, [key]: value || undefined },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Inventario" />

            <div className="space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Inventario
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {stocks.meta.total} registro
                            {stocks.meta.total !== 1 ? 's' : ''} de stock
                        </p>
                    </div>
                    <div className="flex items-center gap-3">
                        <div className="relative w-64">
                            <SearchIcon className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                placeholder="Buscar por nombre, SKU o ubicación..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="pl-9"
                            />
                        </div>
                        <select
                            value={filters.branch_id ?? ''}
                            onChange={(e) =>
                                handleFilter('branch_id', e.target.value)
                            }
                            className="rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:outline-none"
                        >
                            <option value="">Todas las sucursales</option>
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                        </select>
                        <Button
                            variant={
                                filters.low_stock ? 'destructive' : 'outline'
                            }
                            size="sm"
                            onClick={() =>
                                handleFilter(
                                    'low_stock',
                                    filters.low_stock ? '' : '1',
                                )
                            }
                        >
                            Stock bajo
                        </Button>
                        {canManageProductStock && (
                            <Button asChild>
                                <Link
                                    href={ProductStockController.create.url()}
                                >
                                    <PlusIcon />
                                    Nuevo stock
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {(flash as any).success && (
                    <div className="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800/30 dark:bg-green-900/20 dark:text-green-400">
                        {(flash as any).success}
                    </div>
                )}

                {canManagePurchases && lowStockGroups.length > 0 && (
                    <div className="rounded-md border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-800/40 dark:bg-amber-950/20">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2 text-sm font-medium text-amber-900 dark:text-amber-200">
                                <ClipboardListIcon className="size-4" />
                                Reposición rápida por proveedor (stock bajo)
                            </div>
                            <span className="text-xs text-amber-800/80 dark:text-amber-300/80">
                                Generá un borrador de compra prellenado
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
                                    SKU
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Producto
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Sucursal
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Ubicación
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Stock
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Stock mínimo
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Alerta
                                </th>
                                {canManageProductStock && (
                                    <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                        Acciones
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {stocks.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={canManageProductStock ? 8 : 7}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        {search
                                            ? 'No se encontraron registros.'
                                            : 'No hay registros de stock.'}
                                    </td>
                                </tr>
                            )}
                            {stocks.data.map((item) => (
                                <tr key={item.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                        {item.product.sku}
                                    </td>
                                    <td className="px-4 py-3 font-medium">
                                        {item.product.name}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {item.branch.name}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {item.location ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        {item.stock}
                                    </td>
                                    <td className="px-4 py-3 text-right text-muted-foreground tabular-nums">
                                        {item.min_stock}
                                    </td>
                                    <td className="px-4 py-3">
                                        {item.stock <= item.min_stock && (
                                            <Badge variant="destructive">
                                                Stock bajo
                                            </Badge>
                                        )}
                                    </td>
                                    {canManageProductStock && (
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    title="Registrar movimiento"
                                                    asChild
                                                >
                                                    <Link
                                                        href={StockMovementController.create.url(
                                                            {
                                                                query: {
                                                                    product_id:
                                                                        item
                                                                            .product
                                                                            .id,
                                                                    branch_id:
                                                                        item
                                                                            .branch
                                                                            .id,
                                                                },
                                                            },
                                                        )}
                                                    >
                                                        <ArrowUpDownIcon
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                        <span className="sr-only">
                                                            Registrar movimiento
                                                        </span>
                                                    </Link>
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    title="Configurar"
                                                    asChild
                                                >
                                                    <Link
                                                        href={ProductStockController.edit.url(
                                                            item.id,
                                                        )}
                                                    >
                                                        <Settings2Icon
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                        <span className="sr-only">
                                                            Configurar
                                                        </span>
                                                    </Link>
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {stocks.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {stocks.links.map((link, i) => (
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
        </>
    );
}

ProductStockIndex.layout = {
    breadcrumbs: [{ title: 'Inventario', href: stockIndex.url() }],
};

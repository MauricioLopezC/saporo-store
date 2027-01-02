import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowUpDownIcon,
    ClipboardListIcon,
    PlusIcon,
    SearchIcon,
    Settings2Icon,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ProductStockController, {
    index as stockIndex,
} from '@/actions/App/Http/Controllers/Inventory/ProductStockController';
import StockMovementController from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
import PurchaseController from '@/actions/App/Http/Controllers/Purchases/PurchaseController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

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
    const [configuringStock, setConfiguringStock] =
        useState<App.Data.Inventory.ProductStockData | null>(null);
    const isFirstRender = useRef(true);

    const configForm = useForm({
        min_stock: '',
        location: '',
    });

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

    function openConfigure(item: App.Data.Inventory.ProductStockData) {
        setConfiguringStock(item);
        configForm.setData({
            min_stock: String(item.min_stock),
            location: item.location ?? '',
        });
        configForm.clearErrors();
    }

    function handleConfigureSubmit(e: React.FormEvent) {
        e.preventDefault();

        if (!configuringStock) {
            return;
        }

        configForm.put(ProductStockController.update.url(configuringStock.id), {
            preserveScroll: true,
            onSuccess: () => setConfiguringStock(null),
        });
    }

    return (
        <>
            <Head title="Inventario" />

            <div className="space-y-6 p-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Inventario
                        </h1>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {stocks.meta.total} registro
                            {stocks.meta.total !== 1 ? 's' : ''} de stock
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="relative w-full sm:w-64">
                            <SearchIcon
                                className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                placeholder="Buscar por nombre, SKU o ubicación..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="pl-9"
                            />
                        </div>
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
                                {branches.map((branch) => (
                                    <SelectItem
                                        key={branch.id}
                                        value={String(branch.id)}
                                    >
                                        {branch.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Button
                            type="button"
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
                                    <PlusIcon
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Nuevo stock
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {(flash as { success?: string }).success && (
                    <div className="rounded-md border border-border bg-muted/40 px-4 py-3 text-sm text-foreground">
                        {(flash as { success?: string }).success}
                    </div>
                )}

                {canManagePurchases && lowStockGroups.length > 0 && (
                    <div className="rounded-md border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-800/40 dark:bg-amber-950/20">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2 text-sm font-medium text-amber-900 dark:text-amber-200">
                                <ClipboardListIcon
                                    className="size-4"
                                    aria-hidden="true"
                                />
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

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Listado de inventario"
                    className="saporo-table-scroll rounded-md border"
                >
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
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    title="Configurar"
                                                    onClick={() =>
                                                        openConfigure(item)
                                                    }
                                                >
                                                    <Settings2Icon
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    <span className="sr-only">
                                                        Configurar
                                                    </span>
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

            <Dialog
                open={configuringStock !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setConfiguringStock(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Configurar stock</DialogTitle>
                        <DialogDescription>
                            {configuringStock
                                ? `${configuringStock.product.name} · ${configuringStock.branch.name}`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>

                    {configuringStock && (
                        <form
                            onSubmit={handleConfigureSubmit}
                            className="space-y-4"
                        >
                            <div className="flex items-center justify-between gap-3 rounded-lg border border-border bg-muted/30 p-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        Stock actual
                                    </p>
                                    <p className="text-xl font-semibold tabular-nums">
                                        {configuringStock.stock}
                                    </p>
                                </div>
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={StockMovementController.create.url(
                                            {
                                                query: {
                                                    product_id:
                                                        configuringStock.product
                                                            .id,
                                                    branch_id:
                                                        configuringStock.branch
                                                            .id,
                                                },
                                            },
                                        )}
                                    >
                                        <ArrowUpDownIcon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Mover stock
                                    </Link>
                                </Button>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="cfg-min-stock">
                                    Stock mínimo
                                </Label>
                                <Input
                                    id="cfg-min-stock"
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    value={configForm.data.min_stock}
                                    onChange={(e) =>
                                        configForm.setData(
                                            'min_stock',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    autoFocus
                                    className="tabular-nums"
                                />
                                <InputError
                                    message={configForm.errors.min_stock}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="cfg-location">
                                    Ubicación en depósito / góndola
                                </Label>
                                <Input
                                    id="cfg-location"
                                    type="text"
                                    maxLength={100}
                                    value={configForm.data.location}
                                    onChange={(e) =>
                                        configForm.setData(
                                            'location',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Ej: Pasillo 2 - Estante B"
                                />
                                <InputError
                                    message={configForm.errors.location}
                                />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setConfiguringStock(null)}
                                >
                                    Cancelar
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={configForm.processing}
                                >
                                    {configForm.processing
                                        ? 'Guardando...'
                                        : 'Guardar configuración'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

ProductStockIndex.layout = {
    breadcrumbs: [{ title: 'Inventario', href: stockIndex.url() }],
};

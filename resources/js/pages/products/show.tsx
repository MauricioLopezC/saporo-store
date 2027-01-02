import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangleIcon,
    ArrowLeftIcon,
    ArrowUpDownIcon,
    PencilIcon,
    TrashIcon,
} from 'lucide-react';
import { useState } from 'react';
import ProductController, {
    index as productsIndex,
} from '@/actions/App/Http/Controllers/Catalog/ProductController';
import StockMovementController from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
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

type ProductBranchStock = {
    id: number;
    branch: App.Data.Shared.OptionData;
    stock: number;
    min_stock: number;
    location: string | null;
    is_low_stock: boolean;
};

type KardexSummary = {
    total_in: number;
    total_out: number;
    net_change: number;
};

const movementTypeVariants: Record<
    string,
    'default' | 'destructive' | 'secondary' | 'outline'
> = {
    IN: 'default',
    OUT: 'destructive',
    ADJUSTMENT: 'secondary',
    TRANSFER_OUT: 'outline',
    TRANSFER_IN: 'outline',
};

const movementTypeLabels: Record<string, string> = {
    IN: 'Entrada',
    OUT: 'Salida',
    ADJUSTMENT: 'Ajuste',
    TRANSFER_OUT: 'Transferencia salida',
    TRANSFER_IN: 'Transferencia entrada',
};

export default function ProductsShow({
    product,
    priceChanges = [],
    stocks = [],
    kardex,
    kardexSummary = { total_in: 0, total_out: 0, net_change: 0 },
    branches = [],
    movementTypes = [],
    kardexFilters = {},
}: {
    product: App.Data.Catalog.ProductData;
    priceChanges?: App.Data.Catalog.PriceChangeData[];
    stocks?: ProductBranchStock[];
    kardex?: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Inventory.StockMovementData
    >;
    kardexSummary?: KardexSummary;
    branches?: App.Data.Shared.OptionData[];
    movementTypes?: App.Data.Shared.EnumOptionData[];
    kardexFilters?: {
        branch_id?: string;
        type?: string;
        date_from?: string;
        date_to?: string;
    };
}) {
    const { auth } = usePage().props;
    const canManageProducts = Boolean(auth.can?.manageProducts);
    const canViewProductCost = Boolean(auth.can?.viewProductCost);
    const canCreateStockMovements = Boolean(auth.can?.createStockMovements);
    const [deleteOpen, setDeleteOpen] = useState(false);

    function confirmDelete() {
        router.delete(ProductController.destroy.url(product), {
            onFinish: () => setDeleteOpen(false),
        });
    }

    function handleKardexFilter(key: string, value: string) {
        router.get(
            ProductController.show.url(product),
            {
                ...kardexFilters,
                [key]: value || undefined,
                kardex_page: undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['kardex', 'kardexSummary', 'kardexFilters'],
            },
        );
    }

    function clearKardexFilters() {
        router.get(
            ProductController.show.url(product),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['kardex', 'kardexSummary', 'kardexFilters'],
            },
        );
    }

    const hasActiveKardexFilters = Boolean(
        kardexFilters.branch_id ||
        kardexFilters.type ||
        kardexFilters.date_from ||
        kardexFilters.date_to,
    );

    return (
        <>
            <Head title={product.name} />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-center gap-3">
                        <Button variant="ghost" size="icon" asChild>
                            <Link href={productsIndex.url()}>
                                <ArrowLeftIcon aria-hidden="true" />
                                <span className="sr-only">Volver</span>
                            </Link>
                        </Button>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="font-heading text-xl font-semibold tracking-tight">
                                    {product.name}
                                </h1>
                                <Badge
                                    variant={
                                        product.is_active
                                            ? 'default'
                                            : 'secondary'
                                    }
                                >
                                    {product.is_active ? 'Activo' : 'Inactivo'}
                                </Badge>
                            </div>
                            <p className="font-mono text-xs text-muted-foreground">
                                {product.sku}
                            </p>
                        </div>
                    </div>

                    {canManageProducts && (
                        <div className="flex gap-2">
                            <Button variant="outline" asChild>
                                <Link
                                    href={ProductController.edit.url(product)}
                                >
                                    <PencilIcon aria-hidden="true" />
                                    Editar
                                </Link>
                            </Button>
                            <Button
                                variant="destructive"
                                onClick={() => setDeleteOpen(true)}
                            >
                                <TrashIcon aria-hidden="true" />
                                Eliminar
                            </Button>
                        </div>
                    )}
                </div>

                <div className="grid gap-6 md:grid-cols-2">
                    <div className="divide-y rounded-md border">
                        <SectionTitle>Información general</SectionTitle>
                        <Row label="SKU" value={product.sku} />
                        <Row
                            label="Código de barras"
                            value={product.barcode ?? '—'}
                        />
                        <Row label="Nombre" value={product.name} />
                        <Row
                            label="Descripción"
                            value={product.description ?? '—'}
                        />
                        <Row label="Unidad" value={product.unit} />
                        <Row
                            label="Categoría"
                            value={product.category?.name ?? '—'}
                        />
                        <Row
                            label="Proveedor"
                            value={product.supplier?.name ?? '—'}
                        />
                    </div>

                    <div className="divide-y rounded-md border">
                        <SectionTitle>Precios</SectionTitle>
                        <Row
                            label="Precio de venta"
                            value={`$${Number(product.price).toFixed(2)}`}
                        />
                        {canViewProductCost && (
                            <>
                                <Row
                                    label="Costo"
                                    value={
                                        product.cost
                                            ? `$${Number(product.cost).toFixed(2)}`
                                            : '—'
                                    }
                                />
                                {product.cost && (
                                    <Row
                                        label="Margen"
                                        value={`${(((Number(product.price) - Number(product.cost)) / Number(product.cost)) * 100).toFixed(1)}%`}
                                    />
                                )}
                            </>
                        )}
                        <Row
                            label="Registrado el"
                            value={
                                product.created_at
                                    ? new Date(
                                          product.created_at,
                                      ).toLocaleDateString('es', {
                                          day: 'numeric',
                                          month: 'long',
                                          year: 'numeric',
                                      })
                                    : '—'
                            }
                        />
                    </div>
                </div>

                {/* Stock por sucursal */}
                <div className="overflow-hidden rounded-md border">
                    <div className="flex items-center justify-between bg-muted/50 px-4 py-2">
                        <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Stock por sucursal
                        </span>
                        {canCreateStockMovements && (
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={StockMovementController.create.url({
                                        query: { product_id: product.id },
                                    })}
                                >
                                    <ArrowUpDownIcon
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    Nuevo movimiento
                                </Link>
                            </Button>
                        )}
                    </div>
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Stock por sucursal"
                        className="saporo-table-scroll"
                    >
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b bg-muted/30">
                                    <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                        Sucursal
                                    </th>
                                    <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                        Ubicación
                                    </th>
                                    <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                        Stock actual
                                    </th>
                                    <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                        Stock mínimo
                                    </th>
                                    <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                        Estado
                                    </th>
                                    {canCreateStockMovements && (
                                        <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                            Acción
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {stocks.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={
                                                canCreateStockMovements ? 6 : 5
                                            }
                                            className="px-4 py-6 text-center text-muted-foreground"
                                        >
                                            Sin stock registrado en sucursales.
                                        </td>
                                    </tr>
                                )}
                                {stocks.map((item) => (
                                    <tr
                                        key={item.id}
                                        className="hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-2.5 font-medium">
                                            {item.branch.name}
                                        </td>
                                        <td className="px-4 py-2.5 text-muted-foreground">
                                            {item.location ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5 text-right font-medium tabular-nums">
                                            {item.stock}
                                        </td>
                                        <td className="px-4 py-2.5 text-right text-muted-foreground tabular-nums">
                                            {item.min_stock}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {item.is_low_stock ? (
                                                <Badge
                                                    variant="destructive"
                                                    className="gap-1"
                                                >
                                                    <AlertTriangleIcon
                                                        className="size-3"
                                                        aria-hidden="true"
                                                    />
                                                    Stock bajo
                                                </Badge>
                                            ) : (
                                                <Badge variant="secondary">
                                                    OK
                                                </Badge>
                                            )}
                                        </td>
                                        {canCreateStockMovements && (
                                            <td className="px-4 py-2.5 text-right">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link
                                                        href={StockMovementController.create.url(
                                                            {
                                                                query: {
                                                                    product_id:
                                                                        product.id,
                                                                    branch_id:
                                                                        item
                                                                            .branch
                                                                            .id,
                                                                },
                                                            },
                                                        )}
                                                    >
                                                        Movimiento
                                                    </Link>
                                                </Button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Kárdex de stock */}
                {kardex && (
                    <div className="space-y-4 overflow-hidden rounded-md border">
                        <SectionTitle>Kárdex de stock</SectionTitle>

                        <div className="space-y-4 px-4 pb-4">
                            <div className="flex flex-wrap items-center gap-3">
                                <Select
                                    value={kardexFilters.branch_id ?? 'all'}
                                    onValueChange={(value) =>
                                        handleKardexFilter(
                                            'branch_id',
                                            value === 'all' ? '' : value,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        aria-label="Filtrar kárdex por sucursal"
                                        className="w-48"
                                    >
                                        <SelectValue placeholder="Todas las sucursales" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas las sucursales
                                        </SelectItem>
                                        {branches.map((b) => (
                                            <SelectItem
                                                key={b.id}
                                                value={String(b.id)}
                                            >
                                                {b.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>

                                <Select
                                    value={kardexFilters.type ?? 'all'}
                                    onValueChange={(value) =>
                                        handleKardexFilter(
                                            'type',
                                            value === 'all' ? '' : value,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        aria-label="Filtrar kárdex por tipo"
                                        className="w-44"
                                    >
                                        <SelectValue placeholder="Todos los tipos" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos los tipos
                                        </SelectItem>
                                        {movementTypes.map((t) => (
                                            <SelectItem
                                                key={t.value}
                                                value={t.value}
                                            >
                                                {t.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>

                                <Input
                                    type="date"
                                    value={kardexFilters.date_from ?? ''}
                                    onChange={(e) =>
                                        handleKardexFilter(
                                            'date_from',
                                            e.target.value,
                                        )
                                    }
                                    aria-label="Desde fecha"
                                    className="w-40"
                                />

                                <Input
                                    type="date"
                                    value={kardexFilters.date_to ?? ''}
                                    onChange={(e) =>
                                        handleKardexFilter(
                                            'date_to',
                                            e.target.value,
                                        )
                                    }
                                    aria-label="Hasta fecha"
                                    className="w-40"
                                />

                                {hasActiveKardexFilters && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={clearKardexFilters}
                                    >
                                        Limpiar filtros
                                    </Button>
                                )}
                            </div>

                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="rounded-md border border-border bg-muted/20 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        Entradas del período
                                    </p>
                                    <p className="mt-1 text-lg font-semibold text-primary tabular-nums">
                                        +{kardexSummary.total_in}
                                    </p>
                                </div>
                                <div className="rounded-md border border-border bg-muted/20 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        Salidas del período
                                    </p>
                                    <p className="mt-1 text-lg font-semibold text-destructive tabular-nums">
                                        -{kardexSummary.total_out}
                                    </p>
                                </div>
                                <div className="rounded-md border border-border bg-muted/20 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        Variación neta
                                    </p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {kardexSummary.net_change > 0
                                            ? `+${kardexSummary.net_change}`
                                            : kardexSummary.net_change}
                                    </p>
                                </div>
                            </div>

                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Kárdex de stock del producto"
                                className="saporo-table-scroll rounded-md border"
                            >
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30">
                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                Fecha
                                            </th>
                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                Sucursal
                                            </th>
                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                Tipo
                                            </th>
                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                Motivo
                                            </th>
                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                Documento
                                            </th>
                                            <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                                Variación
                                            </th>
                                            <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                                Anterior
                                            </th>
                                            <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                                Resultante
                                            </th>
                                            <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                                Usuario
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {kardex.data.length === 0 && (
                                            <tr>
                                                <td
                                                    colSpan={9}
                                                    className="px-4 py-8 text-center text-muted-foreground"
                                                >
                                                    Sin movimientos de stock
                                                    para los filtros aplicados.
                                                </td>
                                            </tr>
                                        )}
                                        {kardex.data.map((movement) => (
                                            <tr
                                                key={movement.id}
                                                className="hover:bg-muted/30"
                                            >
                                                <td className="px-4 py-2.5 text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                                    {movement.created_at
                                                        ? new Date(
                                                              movement.created_at,
                                                          ).toLocaleString(
                                                              'es-AR',
                                                              {
                                                                  dateStyle:
                                                                      'short',
                                                                  timeStyle:
                                                                      'short',
                                                              },
                                                          )
                                                        : '—'}
                                                </td>
                                                <td className="px-4 py-2.5 text-muted-foreground">
                                                    {movement.branch.name}
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <Badge
                                                        variant={
                                                            movementTypeVariants[
                                                                movement.type
                                                            ] ?? 'outline'
                                                        }
                                                    >
                                                        {movementTypeLabels[
                                                            movement.type
                                                        ] ?? movement.type}
                                                    </Badge>
                                                </td>
                                                <td className="max-w-[200px] truncate px-4 py-2.5 text-muted-foreground">
                                                    {movement.reason ??
                                                        movement.reason_code_label ??
                                                        '—'}
                                                </td>
                                                <td className="px-4 py-2.5 font-mono text-xs whitespace-nowrap">
                                                    {movement.reference_label &&
                                                    movement.reference_url ? (
                                                        <Link
                                                            href={
                                                                movement.reference_url
                                                            }
                                                            className="text-primary hover:underline"
                                                        >
                                                            {
                                                                movement.reference_label
                                                            }
                                                        </Link>
                                                    ) : (
                                                        <span className="text-muted-foreground">
                                                            —
                                                        </span>
                                                    )}
                                                </td>
                                                <td
                                                    className={`px-4 py-2.5 text-right font-medium tabular-nums ${
                                                        movement.delta >= 0
                                                            ? 'text-primary'
                                                            : 'text-destructive'
                                                    }`}
                                                >
                                                    {movement.delta > 0
                                                        ? `+${movement.delta}`
                                                        : movement.delta}
                                                </td>
                                                <td className="px-4 py-2.5 text-right text-muted-foreground tabular-nums">
                                                    {movement.previous_stock}
                                                </td>
                                                <td className="px-4 py-2.5 text-right font-medium tabular-nums">
                                                    {movement.current_stock}
                                                </td>
                                                <td className="px-4 py-2.5 text-muted-foreground">
                                                    {movement.user.name}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {kardex.meta.last_page > 1 && (
                                <div className="flex items-center justify-center gap-1">
                                    {kardex.links.map((link, i) => (
                                        <Button
                                            key={i}
                                            variant={
                                                link.active
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            size="sm"
                                            disabled={!link.url}
                                            asChild={!!link.url && !link.active}
                                        >
                                            {link.url && !link.active ? (
                                                <Link
                                                    href={link.url}
                                                    preserveState
                                                    preserveScroll
                                                    only={[
                                                        'kardex',
                                                        'kardexSummary',
                                                        'kardexFilters',
                                                    ]}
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
                    </div>
                )}

                <div className="overflow-hidden rounded-md border">
                    <SectionTitle>Historial de precios</SectionTitle>
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Historial de precios"
                        className="saporo-table-scroll"
                    >
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b bg-muted/30">
                                    <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                        Fecha
                                    </th>
                                    <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                        Usuario
                                    </th>
                                    <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                        Precio
                                    </th>
                                    {canViewProductCost && (
                                        <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                            Costo
                                        </th>
                                    )}
                                    <th className="px-4 py-2.5 text-right font-medium text-muted-foreground">
                                        Porcentaje
                                    </th>
                                    <th className="px-4 py-2.5 text-left font-medium text-muted-foreground">
                                        Motivo
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {priceChanges.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={canViewProductCost ? 6 : 5}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            Sin cambios de precio registrados.
                                        </td>
                                    </tr>
                                )}
                                {priceChanges.map((change) => (
                                    <tr
                                        key={change.id}
                                        className="hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground">
                                            {change.created_at
                                                ? new Date(
                                                      change.created_at,
                                                  ).toLocaleString('es', {
                                                      day: '2-digit',
                                                      month: '2-digit',
                                                      year: 'numeric',
                                                      hour: '2-digit',
                                                      minute: '2-digit',
                                                  })
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {change.user?.name ?? 'Sistema'}
                                        </td>
                                        <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums">
                                            <span className="text-muted-foreground">
                                                $
                                                {Number(
                                                    change.previous_price,
                                                ).toFixed(2)}
                                            </span>
                                            <span className="mx-1.5 text-muted-foreground">
                                                →
                                            </span>
                                            <span className="font-medium">
                                                $
                                                {Number(
                                                    change.new_price,
                                                ).toFixed(2)}
                                            </span>
                                        </td>
                                        {canViewProductCost && (
                                            <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums">
                                                {change.previous_cost !==
                                                    null ||
                                                change.new_cost !== null ? (
                                                    <>
                                                        <span className="text-muted-foreground">
                                                            {change.previous_cost !==
                                                            null
                                                                ? `$${Number(change.previous_cost).toFixed(2)}`
                                                                : '—'}
                                                        </span>
                                                        <span className="mx-1.5 text-muted-foreground">
                                                            →
                                                        </span>
                                                        <span className="font-medium">
                                                            {change.new_cost !==
                                                            null
                                                                ? `$${Number(change.new_cost).toFixed(2)}`
                                                                : '—'}
                                                        </span>
                                                    </>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                        )}
                                        <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums">
                                            {change.percentage !== null ? (
                                                <Badge
                                                    variant={
                                                        Number(
                                                            change.percentage,
                                                        ) >= 0
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {Number(change.percentage) >
                                                    0
                                                        ? '+'
                                                        : ''}
                                                    {Number(
                                                        change.percentage,
                                                    ).toFixed(2)}
                                                    %
                                                </Badge>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2.5 text-muted-foreground">
                                            {change.reason ?? '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <ConfirmDialog
                open={deleteOpen}
                onOpenChange={setDeleteOpen}
                title="Eliminar producto"
                description={`¿Eliminar el producto "${product.name}"? Esta acción no se puede deshacer.`}
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
    );
}

function SectionTitle({ children }: { children: React.ReactNode }) {
    return (
        <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
            {children}
        </div>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-baseline gap-4 px-4 py-3">
            <span className="w-36 shrink-0 text-sm text-muted-foreground">
                {label}
            </span>
            <span className="text-sm font-medium">{value}</span>
        </div>
    );
}

ProductsShow.layout = {
    breadcrumbs: [
        { title: 'Productos', href: productsIndex.url() },
        { title: 'Detalle', href: '#' },
    ],
};

import { Head, Link, router, usePage } from '@inertiajs/react';
import { PlusIcon, SearchIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ProductController from '@/actions/App/Http/Controllers/Catalog/ProductController';
import StockMovementController, {
    index as movementsIndex,
} from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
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

const typeVariants: Record<
    string,
    'default' | 'destructive' | 'secondary' | 'outline'
> = {
    IN: 'default',
    OUT: 'destructive',
    ADJUSTMENT: 'secondary',
    TRANSFER_OUT: 'outline',
    TRANSFER_IN: 'outline',
};

const typeLabels: Record<string, string> = {
    IN: 'Entrada',
    OUT: 'Salida',
    ADJUSTMENT: 'Ajuste',
    TRANSFER_OUT: 'Transferencia salida',
    TRANSFER_IN: 'Transferencia entrada',
};

export default function StockMovementsIndex({
    movements,
    branches,
    users = [],
    types,
    filters,
}: {
    movements: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Inventory.StockMovementData
    >;
    branches: App.Data.Shared.OptionData[];
    users?: App.Data.Shared.OptionData[];
    types: App.Data.Shared.EnumOptionData[];
    filters: {
        search?: string;
        product_id?: string;
        user_id?: string;
        type?: string;
        branch_id?: string;
        date_from?: string;
        date_to?: string;
    };
}) {
    const { auth, flash } = usePage().props;
    const canCreateStockMovements = Boolean(auth.can?.createStockMovements);
    const [search, setSearch] = useState(filters.search ?? '');
    const isFirstRender = useRef(true);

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
                movementsIndex.url(),
                { ...filters, search: search || undefined },
                { preserveState: true, replace: true },
            );
        }, 300);

        return () => clearTimeout(timeout);
    }, [search, filters]);

    function handleFilter(key: string, value: string) {
        router.get(
            movementsIndex.url(),
            { ...filters, [key]: value || undefined },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Movimientos de stock" />

            <div className="space-y-6 p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Movimientos de stock
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {movements.meta.total} movimiento
                            {movements.meta.total !== 1 ? 's' : ''} registrado
                            {movements.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    {canCreateStockMovements && (
                        <Button asChild>
                            <Link href={StockMovementController.create.url()}>
                                <PlusIcon
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Nuevo movimiento
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap gap-3">
                    <div className="relative w-60">
                        <SearchIcon
                            className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            placeholder="Buscar producto o SKU..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="pl-9"
                        />
                    </div>

                    <Select
                        value={filters.type ?? 'all'}
                        onValueChange={(value) =>
                            handleFilter('type', value === 'all' ? '' : value)
                        }
                    >
                        <SelectTrigger
                            aria-label="Filtrar por tipo"
                            className="w-44"
                        >
                            <SelectValue placeholder="Todos los tipos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos los tipos</SelectItem>
                            {types.map((t) => (
                                <SelectItem key={t.value} value={t.value}>
                                    {t.label}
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

                    <Select
                        value={filters.user_id ?? 'all'}
                        onValueChange={(value) =>
                            handleFilter(
                                'user_id',
                                value === 'all' ? '' : value,
                            )
                        }
                    >
                        <SelectTrigger
                            aria-label="Filtrar por usuario"
                            className="w-48"
                        >
                            <SelectValue placeholder="Todos los usuarios" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todos los usuarios
                            </SelectItem>
                            {users.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>
                                    {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Input
                        type="date"
                        value={filters.date_from ?? ''}
                        onChange={(e) =>
                            handleFilter('date_from', e.target.value)
                        }
                        aria-label="Fecha desde"
                        className="w-40"
                    />

                    <Input
                        type="date"
                        value={filters.date_to ?? ''}
                        onChange={(e) =>
                            handleFilter('date_to', e.target.value)
                        }
                        aria-label="Fecha hasta"
                        className="w-40"
                    />
                </div>

                {(flash as { success?: string }).success && (
                    <div className="rounded-md border border-border bg-muted/40 px-4 py-3 text-sm text-foreground">
                        {(flash as { success?: string }).success}
                    </div>
                )}

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Listado de movimientos de stock"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Fecha
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Producto
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Sucursal
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Tipo
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Documento
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Variación
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Anterior
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Nuevo
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Motivo
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Usuario
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {movements.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={10}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay movimientos de stock.
                                    </td>
                                </tr>
                            )}
                            {movements.data.map((movement) => (
                                <tr
                                    key={movement.id}
                                    className="hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                        {movement.created_at
                                            ? new Date(
                                                  movement.created_at,
                                              ).toLocaleString('es-AR', {
                                                  year: 'numeric',
                                                  month: '2-digit',
                                                  day: '2-digit',
                                                  hour: '2-digit',
                                                  minute: '2-digit',
                                              })
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Link
                                            href={ProductController.show.url(
                                                movement.product.id,
                                            )}
                                            className="font-medium hover:underline"
                                        >
                                            {movement.product.name}
                                        </Link>
                                        <div className="font-mono text-xs text-muted-foreground">
                                            {movement.product.sku}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {movement.branch.name}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                typeVariants[movement.type] ??
                                                'outline'
                                            }
                                        >
                                            {typeLabels[movement.type] ??
                                                movement.type}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                        {movement.reference_label &&
                                        movement.reference_url ? (
                                            <Link
                                                href={movement.reference_url}
                                                className="text-primary hover:underline"
                                            >
                                                {movement.reference_label}
                                            </Link>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </td>
                                    <td
                                        className={`px-4 py-3 text-right font-medium tabular-nums ${
                                            movement.delta >= 0
                                                ? 'text-primary'
                                                : 'text-destructive'
                                        }`}
                                    >
                                        {movement.delta > 0
                                            ? `+${movement.delta}`
                                            : movement.delta}
                                    </td>
                                    <td className="px-4 py-3 text-right text-muted-foreground tabular-nums">
                                        {movement.previous_stock}
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium tabular-nums">
                                        {movement.current_stock}
                                    </td>
                                    <td className="max-w-[200px] truncate px-4 py-3 text-muted-foreground">
                                        {movement.reason ??
                                            movement.reason_code_label ??
                                            '—'}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {movement.user.name}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {movements.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {movements.links.map((link, i) => (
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
        </>
    );
}

StockMovementsIndex.layout = {
    breadcrumbs: [
        { title: 'Movimientos de stock', href: movementsIndex.url() },
    ],
};

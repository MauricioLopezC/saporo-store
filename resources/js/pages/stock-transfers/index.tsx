import { Head, Link, router, usePage } from '@inertiajs/react';
import { EyeIcon, PlusIcon, SearchIcon } from 'lucide-react';
import { useState } from 'react';
import StockTransferController, {
    index as transfersIndex,
} from '@/actions/App/Http/Controllers/Inventory/StockTransferController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export default function StockTransferIndex({
    transfers,
    branches,
    filters,
}: {
    transfers: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Inventory.StockTransferData
    >;
    branches: App.Data.Shared.OptionData[];
    filters: {
        search?: string;
        from_branch_id?: string;
        to_branch_id?: string;
    };
}) {
    const { auth, flash } = usePage().props;
    const canCreateTransfers = Boolean(auth.can?.createStockTransfers);
    const [search, setSearch] = useState(filters.search ?? '');

    function applyFilters(next: Record<string, string | undefined>) {
        router.get(
            transfersIndex.url(),
            { ...filters, ...next },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Transferencias de stock" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Transferencias entre sucursales
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {transfers.meta.total} transferencia
                            {transfers.meta.total !== 1 ? 's' : ''} registrada
                            {transfers.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                applyFilters({ search: search || undefined });
                            }}
                            className="relative w-56"
                        >
                            <SearchIcon
                                className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                placeholder="N° transferencia..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="pl-9"
                            />
                        </form>
                        <Select
                            value={filters.from_branch_id ?? 'all'}
                            onValueChange={(value) =>
                                applyFilters({
                                    from_branch_id:
                                        value === 'all' ? undefined : value,
                                })
                            }
                        >
                            <SelectTrigger
                                aria-label="Filtrar por sucursal origen"
                                className="w-44"
                            >
                                <SelectValue placeholder="Origen: todas" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Origen: todas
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
                        <Select
                            value={filters.to_branch_id ?? 'all'}
                            onValueChange={(value) =>
                                applyFilters({
                                    to_branch_id:
                                        value === 'all' ? undefined : value,
                                })
                            }
                        >
                            <SelectTrigger
                                aria-label="Filtrar por sucursal destino"
                                className="w-44"
                            >
                                <SelectValue placeholder="Destino: todas" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Destino: todas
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
                        {canCreateTransfers && (
                            <Button asChild>
                                <Link
                                    href={StockTransferController.create.url()}
                                >
                                    <PlusIcon
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Nueva transferencia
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

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Listado de transferencias entre sucursales"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Comprobante
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Fecha
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Origen
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Destino
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Ítems
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Usuario
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {transfers.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay transferencias registradas.
                                    </td>
                                </tr>
                            )}
                            {transfers.data.map((transfer) => (
                                <tr
                                    key={transfer.id}
                                    className="hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3 font-mono text-xs font-medium">
                                        <Link
                                            href={StockTransferController.show.url(
                                                transfer.id,
                                            )}
                                            className="text-primary hover:underline"
                                        >
                                            {transfer.transfer_number}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap text-muted-foreground tabular-nums">
                                        {transfer.created_at
                                            ? new Date(
                                                  transfer.created_at,
                                              ).toLocaleString('es-AR', {
                                                  dateStyle: 'short',
                                                  timeStyle: 'short',
                                              })
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        {transfer.from_branch.name}
                                    </td>
                                    <td className="px-4 py-3">
                                        {transfer.to_branch.name}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        {transfer.items_count}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {transfer.user.name}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            asChild
                                        >
                                            <Link
                                                href={StockTransferController.show.url(
                                                    transfer.id,
                                                )}
                                            >
                                                <EyeIcon
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                <span className="sr-only">
                                                    Ver transferencia
                                                </span>
                                            </Link>
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {transfers.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {transfers.links.map((link, i) => (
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

StockTransferIndex.layout = {
    breadcrumbs: [{ title: 'Transferencias', href: transfersIndex.url() }],
};

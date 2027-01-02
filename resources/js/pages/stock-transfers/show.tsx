import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, ArrowRightIcon } from 'lucide-react';
import ProductController from '@/actions/App/Http/Controllers/Catalog/ProductController';
import { index as transfersIndex } from '@/actions/App/Http/Controllers/Inventory/StockTransferController';
import { Button } from '@/components/ui/button';

export default function StockTransferShow({
    transfer,
}: {
    transfer: App.Data.Inventory.StockTransferData;
}) {
    const { flash } = usePage().props;
    const items = transfer.items ?? [];

    return (
        <>
            <Head title={`Transferencia ${transfer.transfer_number}`} />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Transferencia{' '}
                            <span className="font-mono text-base">
                                {transfer.transfer_number}
                            </span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Registrada por {transfer.user.name} ·{' '}
                            {transfer.created_at
                                ? new Date(transfer.created_at).toLocaleString(
                                      'es-AR',
                                      {
                                          dateStyle: 'medium',
                                          timeStyle: 'short',
                                      },
                                  )
                                : '—'}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={transfersIndex.url()}>
                            <ArrowLeftIcon
                                className="size-4"
                                aria-hidden="true"
                            />
                            Volver al listado
                        </Link>
                    </Button>
                </div>

                {(flash as { success?: string }).success && (
                    <div className="rounded-md border border-border bg-muted/40 px-4 py-3 text-sm text-foreground">
                        {(flash as { success?: string }).success}
                    </div>
                )}

                <div className="saporo-card grid gap-4 rounded-lg border border-border bg-card p-5 sm:grid-cols-3">
                    <div>
                        <p className="text-xs font-medium text-muted-foreground">
                            Sucursal origen
                        </p>
                        <p className="mt-1 text-base font-medium">
                            {transfer.from_branch.name}
                        </p>
                    </div>
                    <div className="flex items-center sm:justify-center">
                        <ArrowRightIcon
                            className="size-5 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </div>
                    <div>
                        <p className="text-xs font-medium text-muted-foreground">
                            Sucursal destino
                        </p>
                        <p className="mt-1 text-base font-medium">
                            {transfer.to_branch.name}
                        </p>
                    </div>
                    {transfer.notes && (
                        <div className="border-t border-border pt-3 sm:col-span-3">
                            <p className="text-xs font-medium text-muted-foreground">
                                Observaciones
                            </p>
                            <p className="mt-1 text-sm">{transfer.notes}</p>
                        </div>
                    )}
                </div>

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Productos transferidos"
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
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Cantidad transferida
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {items.map((item) => (
                                <tr key={item.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                        {item.product.sku}
                                    </td>
                                    <td className="px-4 py-3 font-medium">
                                        <Link
                                            href={ProductController.show.url(
                                                item.product.id,
                                            )}
                                            className="hover:underline"
                                        >
                                            {item.product.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium tabular-nums">
                                        {item.quantity}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

StockTransferShow.layout = {
    breadcrumbs: [
        { title: 'Transferencias', href: transfersIndex.url() },
        { title: 'Detalle', href: '#' },
    ],
};

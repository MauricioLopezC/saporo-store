import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeftIcon,
    PencilIcon,
    PrinterIcon,
    ReceiptTextIcon,
    TrashIcon,
} from 'lucide-react';
import { useState } from 'react';
import SaleController, {
    index as salesIndex,
} from '@/actions/App/Http/Controllers/Sales/SaleController';
import ConfirmDialog from '@/components/confirm-dialog';
import SaleReceiptPrint from '@/components/sale-receipt-print';
import type { ReceiptPrintFormat } from '@/components/sale-receipt-print';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

const statusVariant: Record<string, 'default' | 'secondary' | 'destructive'> = {
    COMPLETED: 'default',
    PENDING: 'secondary',
    CANCELLED: 'destructive',
};

const statusLabel: Record<string, string> = {
    COMPLETED: 'Completada',
    PENDING: 'Pendiente',
    CANCELLED: 'Cancelada',
};

export default function SalesShow({
    sale,
    branch,
}: {
    sale: App.Data.Sales.SaleData;
    branch: App.Data.Branches.BranchData | null;
}) {
    const { auth } = usePage().props;
    const canEditSale =
        sale.status === 'PENDING' ||
        Boolean(auth.can?.cancelOrDeleteCompletedSales);
    const canDeleteSale = sale.status === 'PENDING';
    const [printFormat, setPrintFormat] =
        useState<ReceiptPrintFormat>('thermal');
    const [deleteOpen, setDeleteOpen] = useState(false);
    const items = sale.items ?? [];
    const payments = sale.payments ?? [];

    function handlePrint(format: ReceiptPrintFormat) {
        setPrintFormat(format);
        requestAnimationFrame(() => {
            setTimeout(() => {
                window.print();
            }, 50);
        });
    }

    function confirmDelete() {
        router.delete(SaleController.destroy.url(sale), {
            onFinish: () => setDeleteOpen(false),
        });
    }

    return (
        <>
            <Head title={sale.sale_number} />

            <SaleReceiptPrint
                sale={sale}
                branch={branch}
                format={printFormat}
            />

            <div className="mx-auto w-full max-w-5xl space-y-6 p-6 print:hidden">
                <div className="flex items-start justify-between">
                    <div className="flex items-center gap-3">
                        <Button variant="ghost" size="icon" asChild>
                            <Link href={salesIndex.url()}>
                                <ArrowLeftIcon />
                                <span className="sr-only">Volver</span>
                            </Link>
                        </Button>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="font-mono text-xl font-semibold tracking-tight">
                                    {sale.sale_number}
                                </h1>
                                <Badge
                                    variant={
                                        statusVariant[sale.status] ??
                                        'secondary'
                                    }
                                >
                                    {statusLabel[sale.status] ?? sale.status}
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {sale.created_at
                                    ? new Date(
                                          sale.created_at,
                                      ).toLocaleDateString('es', {
                                          day: 'numeric',
                                          month: 'long',
                                          year: 'numeric',
                                      })
                                    : '—'}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            onClick={() => handlePrint('thermal')}
                        >
                            <ReceiptTextIcon />
                            Ticket 80mm
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => handlePrint('a4')}
                        >
                            <PrinterIcon />
                            Imprimir A4
                        </Button>
                        {canEditSale && (
                            <Button variant="outline" asChild>
                                <Link href={SaleController.edit.url(sale)}>
                                    <PencilIcon />
                                    Editar
                                </Link>
                            </Button>
                        )}
                        {canDeleteSale && (
                            <Button
                                type="button"
                                variant="destructive"
                                onClick={() => setDeleteOpen(true)}
                            >
                                <TrashIcon
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Eliminar
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="divide-y rounded-md border">
                        <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Información
                        </div>
                        <Row
                            label="Sucursal"
                            value={sale.branch?.name ?? '—'}
                        />
                        <Row
                            label="Cliente"
                            value={sale.customer?.name ?? 'Consumidor final'}
                        />
                        <Row label="Vendedor" value={sale.user?.name ?? '—'} />
                        {sale.notes && <Row label="Notas" value={sale.notes} />}
                    </div>

                    <div className="divide-y rounded-md border">
                        <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Totales
                        </div>
                        <Row
                            label="Subtotal"
                            value={`$${Number(sale.subtotal).toFixed(2)}`}
                        />
                        <Row
                            label="Descuento"
                            value={`-$${Number(sale.discount).toFixed(2)}`}
                        />
                        <Row
                            label="Impuesto"
                            value={`$${Number(sale.tax).toFixed(2)}`}
                        />
                        <div className="flex items-baseline gap-4 px-4 py-3">
                            <span className="w-36 shrink-0 text-sm font-medium text-muted-foreground">
                                Total
                            </span>
                            <span className="text-base font-semibold">
                                ${Number(sale.total).toFixed(2)}
                            </span>
                        </div>
                    </div>
                </div>

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Ítems de la venta"
                    className="saporo-table-scroll rounded-md border"
                >
                    <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        Ítems ({items.length})
                    </div>
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b">
                                <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                    SKU
                                </th>
                                <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                    Producto
                                </th>
                                <th className="px-4 py-2 text-right font-medium text-muted-foreground">
                                    Cantidad
                                </th>
                                <th className="px-4 py-2 text-right font-medium text-muted-foreground">
                                    Precio unit.
                                </th>
                                <th className="px-4 py-2 text-right font-medium text-muted-foreground">
                                    Descuento
                                </th>
                                <th className="px-4 py-2 text-right font-medium text-muted-foreground">
                                    Subtotal
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {items.map((item) => (
                                <tr key={item.id}>
                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                        {item.product.sku}
                                    </td>
                                    <td className="px-4 py-3">
                                        {item.product.name}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        {Number(item.quantity).toLocaleString(
                                            'es',
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        ${Number(item.unit_price).toFixed(2)}
                                    </td>
                                    <td className="px-4 py-3 text-right text-muted-foreground tabular-nums">
                                        {Number(item.discount) > 0
                                            ? `-$${Number(item.discount).toFixed(2)}`
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium tabular-nums">
                                        ${Number(item.subtotal).toFixed(2)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {payments.length > 0 && (
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Medios de pago"
                        className="saporo-table-scroll rounded-md border"
                    >
                        <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Medios de pago ({payments.length})
                        </div>
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                        Medio
                                    </th>
                                    <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                        Referencia / Detalle
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium text-muted-foreground">
                                        Importe
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {payments.map((payment) => (
                                    <tr key={payment.id}>
                                        <td className="px-4 py-3">
                                            <Badge variant="outline">
                                                {payment.payment_method_label}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {payment.payment_method ===
                                                'CASH' &&
                                            payment.amount_tendered !== null ? (
                                                <span className="tabular-nums">
                                                    Recibido: $
                                                    {Number(
                                                        payment.amount_tendered,
                                                    ).toFixed(2)}
                                                    {payment.change_amount !==
                                                        null &&
                                                        ` · Vuelto: $${Number(payment.change_amount).toFixed(2)}`}
                                                </span>
                                            ) : (
                                                (payment.reference ?? '—')
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">
                                            ${Number(payment.amount).toFixed(2)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            <ConfirmDialog
                open={deleteOpen}
                onOpenChange={setDeleteOpen}
                title="Eliminar venta"
                description={`¿Eliminar la venta "${sale.sale_number}"? Esta acción no se puede deshacer.`}
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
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

SalesShow.layout = {
    breadcrumbs: [
        { title: 'Ventas', href: salesIndex.url() },
        { title: 'Detalle', href: '#' },
    ],
};

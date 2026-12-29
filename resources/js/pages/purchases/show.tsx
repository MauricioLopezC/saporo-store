import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    CheckCircle2Icon,
    PackageCheckIcon,
    PencilIcon,
    SendIcon,
    TrashIcon,
} from 'lucide-react';
import { useState } from 'react';
import PurchaseController, {
    index as purchasesIndex,
} from '@/actions/App/Http/Controllers/Purchases/PurchaseController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const statusVariant: Record<
    string,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    DRAFT: 'secondary',
    ORDERED: 'outline',
    RECEIVED: 'default',
    CANCELLED: 'destructive',
};

export default function PurchasesShow({
    purchase,
}: {
    purchase: App.Data.Purchases.PurchaseData;
}) {
    const { flash } = usePage().props;

    const canOrder = purchase.status === 'DRAFT';
    const canEdit =
        purchase.status === 'DRAFT' || purchase.status === 'ORDERED';
    const canReceive =
        purchase.status === 'DRAFT' || purchase.status === 'ORDERED';
    const canDelete =
        purchase.status === 'DRAFT' || purchase.status === 'CANCELLED';

    const [receiveDialogOpen, setReceiveDialogOpen] = useState(false);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
    const [ordering, setOrdering] = useState(false);

    function handleMarkAsOrdered() {
        setOrdering(true);
        router.post(
            PurchaseController.order.url(purchase),
            {},
            {
                preserveScroll: true,
                onFinish: () => setOrdering(false),
            },
        );
    }

    const receiveForm = useForm({
        invoice_number: purchase.invoice_number ?? '',
        notes: purchase.notes ?? '',
        update_product_cost: true,
    });

    function handleReceiveSubmit(e: React.FormEvent) {
        e.preventDefault();
        setReceiveDialogOpen(true);
    }

    function confirmReceive() {
        receiveForm.post(PurchaseController.receive.url(purchase), {
            onFinish: () => setReceiveDialogOpen(false),
        });
    }

    function confirmDelete() {
        router.delete(PurchaseController.destroy.url(purchase), {
            onFinish: () => setDeleteDialogOpen(false),
        });
    }

    return (
        <>
            <Head title={`Compra ${purchase.purchase_number}`} />

            <div className="mx-auto max-w-5xl space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex items-center gap-3">
                            <h1 className="font-mono text-xl font-semibold tracking-tight">
                                {purchase.purchase_number}
                            </h1>
                            <Badge
                                variant={
                                    statusVariant[purchase.status] ??
                                    'secondary'
                                }
                            >
                                {purchase.status_label}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Registrada el{' '}
                            {purchase.created_at
                                ? new Date(purchase.created_at).toLocaleString(
                                      'es',
                                  )
                                : '—'}{' '}
                            por {purchase.user?.name ?? '—'}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href={purchasesIndex.url()}>Volver</Link>
                        </Button>
                        {canOrder && (
                            <Button
                                variant="secondary"
                                onClick={handleMarkAsOrdered}
                                disabled={ordering}
                            >
                                <SendIcon />
                                {ordering
                                    ? 'Marcando...'
                                    : 'Marcar como ordenada'}
                            </Button>
                        )}
                        {canEdit && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={PurchaseController.edit.url(purchase)}
                                >
                                    <PencilIcon />
                                    Editar
                                </Link>
                            </Button>
                        )}
                        {canDelete && (
                            <Button
                                variant="destructive"
                                onClick={() => setDeleteDialogOpen(true)}
                            >
                                <TrashIcon />
                                Eliminar
                            </Button>
                        )}
                    </div>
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

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs font-medium text-muted-foreground">
                                Proveedor
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-sm font-semibold">
                            {purchase.supplier?.name ?? '—'}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs font-medium text-muted-foreground">
                                Sucursal destino
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-sm font-semibold">
                            {purchase.branch?.name ?? '—'}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs font-medium text-muted-foreground">
                                Comprobante / Factura
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="font-mono text-sm">
                            {purchase.invoice_number ?? 'Sin cargar'}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs font-medium text-muted-foreground">
                                Total
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-lg font-bold tabular-nums">
                            ${Number(purchase.total).toFixed(2)}
                        </CardContent>
                    </Card>
                </div>

                {purchase.status === 'RECEIVED' && purchase.received_at && (
                    <div className="flex items-center gap-2 rounded-md border border-emerald-200 bg-emerald-50/70 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-800/40 dark:bg-emerald-950/20 dark:text-emerald-300">
                        <CheckCircle2Icon className="size-4 shrink-0" />
                        Mercadería recibida el{' '}
                        {new Date(purchase.received_at).toLocaleString('es')}.
                        El stock y los movimientos de entrada ya fueron
                        registrados.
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
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Cantidad
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Costo unit.
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Subtotal
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {(purchase.items ?? []).map((item) => (
                                <tr key={item.id}>
                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                        {item.product.sku}
                                    </td>
                                    <td className="px-4 py-3 font-medium">
                                        {item.product.name}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        {Number(item.quantity)}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        ${Number(item.unit_cost).toFixed(2)}
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium tabular-nums">
                                        ${Number(item.subtotal).toFixed(2)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t bg-muted/30">
                                <td
                                    colSpan={4}
                                    className="px-4 py-3 text-right font-semibold"
                                >
                                    Total
                                </td>
                                <td className="px-4 py-3 text-right text-base font-bold tabular-nums">
                                    ${Number(purchase.total).toFixed(2)}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                {purchase.notes && (
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">
                                Notas
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-sm whitespace-pre-wrap text-muted-foreground">
                            {purchase.notes}
                        </CardContent>
                    </Card>
                )}

                {canReceive && (
                    <Card className="border-emerald-200 dark:border-emerald-900/50">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <PackageCheckIcon className="size-5 text-emerald-600 dark:text-emerald-400" />
                                Recibir mercadería
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleReceiveSubmit}
                                className="space-y-4"
                            >
                                <p className="text-sm text-muted-foreground">
                                    Al confirmar la recepción, se generarán
                                    movimientos de entrada (
                                    <span className="font-mono">IN</span>) en{' '}
                                    <strong>{purchase.branch?.name}</strong> y
                                    se incrementará el stock de cada producto.
                                </p>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="receive_invoice_number">
                                            N° Factura / Remito recibido
                                        </Label>
                                        <Input
                                            id="receive_invoice_number"
                                            value={
                                                receiveForm.data.invoice_number
                                            }
                                            onChange={(e) =>
                                                receiveForm.setData(
                                                    'invoice_number',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Ej. FC-A-0001-00012345"
                                        />
                                        <InputError
                                            message={
                                                receiveForm.errors
                                                    .invoice_number
                                            }
                                        />
                                    </div>
                                    <div className="flex items-end pb-2">
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    receiveForm.data
                                                        .update_product_cost
                                                }
                                                onChange={(e) =>
                                                    receiveForm.setData(
                                                        'update_product_cost',
                                                        e.target.checked,
                                                    )
                                                }
                                                className="rounded border-input"
                                            />
                                            Actualizar el costo unitario de los
                                            productos en el catálogo
                                        </label>
                                    </div>
                                </div>

                                <InputError
                                    message={
                                        (
                                            receiveForm.errors as Record<
                                                string,
                                                string
                                            >
                                        ).status
                                    }
                                />

                                <div className="flex justify-end">
                                    <Button
                                        type="submit"
                                        disabled={receiveForm.processing}
                                    >
                                        <PackageCheckIcon />
                                        Confirmar recepción de mercadería
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>

            <Dialog
                open={receiveDialogOpen}
                onOpenChange={setReceiveDialogOpen}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Confirmar recepción de mercadería
                        </DialogTitle>
                        <DialogDescription>
                            Vas a marcar la compra{' '}
                            <span className="font-mono font-medium text-foreground">
                                {purchase.purchase_number}
                            </span>{' '}
                            como recibida. Esta acción sumará el stock en{' '}
                            <span className="font-medium text-foreground">
                                {purchase.branch?.name ?? 'la sucursal'}
                            </span>{' '}
                            y registrará los movimientos de entrada
                            correspondientes.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-2 rounded-md border bg-muted/40 p-3 text-sm">
                        <div className="flex items-center justify-between">
                            <span className="text-muted-foreground">
                                Ítems a ingresar
                            </span>
                            <span className="font-medium tabular-nums">
                                {(purchase.items ?? []).length}
                            </span>
                        </div>
                        <div className="flex items-center justify-between">
                            <span className="text-muted-foreground">Total</span>
                            <span className="font-semibold tabular-nums">
                                ${Number(purchase.total).toFixed(2)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between">
                            <span className="text-muted-foreground">
                                Comprobante
                            </span>
                            <span className="font-mono text-xs">
                                {receiveForm.data.invoice_number.trim() ||
                                    'Sin cargar'}
                            </span>
                        </div>
                        <div className="flex items-center justify-between">
                            <span className="text-muted-foreground">
                                Actualizar costos en catálogo
                            </span>
                            <span className="font-medium">
                                {receiveForm.data.update_product_cost
                                    ? 'Sí'
                                    : 'No'}
                            </span>
                        </div>
                    </div>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={receiveForm.processing}
                            >
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            onClick={confirmReceive}
                            disabled={receiveForm.processing}
                        >
                            <PackageCheckIcon />
                            {receiveForm.processing
                                ? 'Recibiendo...'
                                : 'Sí, confirmar recepción'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={deleteDialogOpen} onOpenChange={setDeleteDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Eliminar compra</DialogTitle>
                        <DialogDescription>
                            ¿Seguro que querés eliminar la compra{' '}
                            <span className="font-mono font-medium text-foreground">
                                {purchase.purchase_number}
                            </span>
                            ? Esta acción no se puede deshacer desde la
                            interfaz.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={confirmDelete}
                        >
                            <TrashIcon />
                            Eliminar compra
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

PurchasesShow.layout = {
    breadcrumbs: [
        { title: 'Compras', href: purchasesIndex.url() },
        { title: 'Detalle', href: '#' },
    ],
};

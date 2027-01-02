import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangleIcon, InfoIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { index as cashRegistersIndex } from '@/actions/App/Http/Controllers/CashRegister/CashRegisterController';
import SaleController, {
    index as salesIndex,
} from '@/actions/App/Http/Controllers/Sales/SaleController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import SalePaymentsSection, {
    createEmptyPayment,
} from '@/components/sale-payments-section';
import type { SalePaymentForm } from '@/components/sale-payments-section';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export default function SalesEdit({
    sale,
    statuses,
    paymentMethods,
    hasOpenCashRegister,
}: {
    sale: App.Data.Sales.SaleData;
    statuses: App.Data.Shared.EnumOptionData[];
    paymentMethods: App.Data.Shared.EnumOptionData[];
    hasOpenCashRegister: boolean;
}) {
    const initialPayments: SalePaymentForm[] =
        sale.payments && sale.payments.length > 0
            ? sale.payments.map((p) => ({
                  payment_method: p.payment_method,
                  amount: parseFloat(p.amount),
                  amount_tendered: p.amount_tendered ?? '',
                  reference: p.reference ?? '',
              }))
            : [createEmptyPayment(parseFloat(sale.total))];

    const [isSinglePaymentAuto, setIsSinglePaymentAuto] = useState(
        !sale.payments || sale.payments.length === 0,
    );

    const { data, setData, put, processing, errors, transform } = useForm({
        status: sale.status,
        discount: parseFloat(sale.discount),
        tax: parseFloat(sale.tax),
        notes: sale.notes ?? '',
        payments: initialPayments,
    });

    const isPending = sale.status === 'PENDING';
    const isCompleted = sale.status === 'COMPLETED';
    const isCancelled = sale.status === 'CANCELLED';
    const hasPayments = (sale.payments?.length ?? 0) > 0;
    const total = isPending
        ? parseFloat(sale.subtotal) - data.discount + data.tax
        : parseFloat(sale.total);
    const roundedTotal = Number(Math.max(0, total).toFixed(2));
    const isCompletingPending = isPending && data.status === 'COMPLETED';
    const isCancellingCompleted = isCompleted && data.status === 'CANCELLED';

    const availableStatuses = statuses.filter((s) => {
        if (sale.status === 'CANCELLED') {
            return s.value === 'CANCELLED';
        }

        if (sale.status === 'COMPLETED') {
            return s.value !== 'PENDING';
        }

        return true;
    });

    useEffect(() => {
        if (
            !isCompletingPending ||
            !isSinglePaymentAuto ||
            data.payments.length !== 1
        ) {
            return;
        }

        if (data.payments[0].amount !== roundedTotal) {
            setData('payments', [
                { ...data.payments[0], amount: roundedTotal },
            ]);
        }
    }, [
        isCompletingPending,
        isSinglePaymentAuto,
        roundedTotal,
        data.payments,
        setData,
    ]);

    function submit(e: React.FormEvent) {
        e.preventDefault();
        transform((formData) => ({
            status: formData.status,
            notes: formData.notes,
            ...(isPending
                ? {
                      discount: formData.discount,
                      tax: formData.tax,
                  }
                : {}),
            ...(isCompletingPending
                ? {
                      payments: formData.payments.map((payment) => ({
                          payment_method: payment.payment_method,
                          amount: payment.amount,
                          amount_tendered:
                              payment.payment_method === 'CASH' &&
                              payment.amount_tendered !== ''
                                  ? parseFloat(payment.amount_tendered)
                                  : null,
                          reference:
                              payment.reference.trim() !== ''
                                  ? payment.reference.trim()
                                  : null,
                      })),
                  }
                : {}),
        }));
        put(SaleController.update.url(sale));
    }

    return (
        <>
            <Head title={`Editar — ${sale.sale_number}`} />

            <div className="mx-auto w-full max-w-5xl space-y-6 p-6">
                <Heading
                    title="Editar venta"
                    description={`Modificando ${sale.sale_number}`}
                />

                <form onSubmit={submit} className="space-y-6">
                    <div className="saporo-card grid gap-5 p-5 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="status">Estado</Label>
                            <Select
                                value={data.status}
                                onValueChange={(v) =>
                                    setData('status', v as App.Enums.SaleStatus)
                                }
                                disabled={sale.status === 'CANCELLED'}
                            >
                                <SelectTrigger id="status" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {availableStatuses.map((s) => (
                                        <SelectItem
                                            key={s.value}
                                            value={s.value}
                                        >
                                            {s.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.status} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="notes">Notas</Label>
                            <Input
                                id="notes"
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                                placeholder="Opcional"
                            />
                            <InputError message={errors.notes} />
                        </div>
                    </div>

                    {isCompleted && (
                        <div className="flex items-start gap-2.5 rounded-md border border-border bg-muted/50 px-4 py-3 text-sm text-muted-foreground">
                            <InfoIcon
                                className="mt-0.5 size-4 shrink-0 text-foreground"
                                aria-hidden="true"
                            />
                            <span>
                                Esta venta está completada. Solo podés editar
                                las observaciones o anular la venta; el
                                descuento, los impuestos y los medios de pago no
                                se pueden modificar.
                            </span>
                        </div>
                    )}

                    {isCancelled && (
                        <div className="flex items-start gap-2.5 rounded-md border border-border bg-muted/50 px-4 py-3 text-sm text-muted-foreground">
                            <InfoIcon
                                className="mt-0.5 size-4 shrink-0 text-foreground"
                                aria-hidden="true"
                            />
                            <span>
                                Esta venta está anulada. Solo podés editar las
                                observaciones.
                            </span>
                        </div>
                    )}

                    {isCancellingCompleted && (
                        <div className="flex items-start gap-2.5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800/40 dark:bg-amber-900/20 dark:text-amber-300">
                            <AlertTriangleIcon
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                Al anular esta venta completada se revertirá
                                automáticamente el stock descontado y se
                                registrará la devolución en la caja abierta de
                                la sucursal.
                            </span>
                        </div>
                    )}

                    {isCancellingCompleted &&
                        hasPayments &&
                        !hasOpenCashRegister && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                                <div className="flex items-start gap-2.5">
                                    <AlertTriangleIcon
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        No hay una caja abierta para esta
                                        sucursal. Abrí una caja para registrar
                                        la devolución de la venta.
                                    </span>
                                </div>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={cashRegistersIndex.url()}>
                                        Ir a Caja diaria
                                    </Link>
                                </Button>
                            </div>
                        )}

                    {/* Ítems (solo lectura) */}
                    <div className="space-y-2">
                        <Label>Ítems</Label>
                        <div className="rounded-md border">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/50">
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
                                            Subtotal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {(sale.items ?? []).map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-4 py-2 font-mono text-xs text-muted-foreground">
                                                {item.product.sku}
                                            </td>
                                            <td className="px-4 py-2">
                                                {item.product.name}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                {Number(
                                                    item.quantity,
                                                ).toLocaleString('es')}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                $
                                                {Number(
                                                    item.unit_price,
                                                ).toFixed(2)}
                                            </td>
                                            <td className="px-4 py-2 text-right font-medium tabular-nums">
                                                $
                                                {Number(item.subtotal).toFixed(
                                                    2,
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {/* Totales */}
                    <div className="ml-auto max-w-xs space-y-2 rounded-md border p-4">
                        <div className="flex justify-between text-sm">
                            <span className="text-muted-foreground">
                                Subtotal
                            </span>
                            <span className="tabular-nums">
                                ${Number(sale.subtotal).toFixed(2)}
                            </span>
                        </div>
                        {isPending ? (
                            <>
                                <div className="flex items-center gap-3">
                                    <span className="w-24 shrink-0 text-sm text-muted-foreground">
                                        Descuento
                                    </span>
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={data.discount}
                                        onChange={(e) =>
                                            setData(
                                                'discount',
                                                parseFloat(e.target.value) || 0,
                                            )
                                        }
                                        className="min-h-7 py-1 text-right text-sm tabular-nums"
                                    />
                                </div>
                                <InputError message={errors.discount} />
                                <div className="flex items-center gap-3">
                                    <span className="w-24 shrink-0 text-sm text-muted-foreground">
                                        Impuesto
                                    </span>
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={data.tax}
                                        onChange={(e) =>
                                            setData(
                                                'tax',
                                                parseFloat(e.target.value) || 0,
                                            )
                                        }
                                        className="min-h-7 py-1 text-right text-sm tabular-nums"
                                    />
                                </div>
                                <InputError message={errors.tax} />
                            </>
                        ) : (
                            <>
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">
                                        Descuento
                                    </span>
                                    <span className="tabular-nums">
                                        -${Number(sale.discount).toFixed(2)}
                                    </span>
                                </div>
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">
                                        Impuesto
                                    </span>
                                    <span className="tabular-nums">
                                        ${Number(sale.tax).toFixed(2)}
                                    </span>
                                </div>
                            </>
                        )}
                        <div className="flex justify-between border-t pt-2 text-sm font-semibold">
                            <span>Total</span>
                            <span className="tabular-nums">
                                ${total.toFixed(2)}
                            </span>
                        </div>
                    </div>

                    {isCompletingPending && !hasOpenCashRegister && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800/40 dark:bg-amber-900/20 dark:text-amber-300">
                            <span>
                                Esta sucursal no tiene una caja abierta. Abre la
                                caja antes de completar la venta.
                            </span>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={cashRegistersIndex.url()}>
                                    Ir a Caja diaria
                                </Link>
                            </Button>
                        </div>
                    )}

                    {isCompletingPending && (
                        <SalePaymentsSection
                            payments={data.payments}
                            paymentMethods={paymentMethods}
                            total={total}
                            onChange={(payments, manualAmountEdit) => {
                                if (manualAmountEdit || payments.length > 1) {
                                    setIsSinglePaymentAuto(false);
                                }

                                setData('payments', payments);
                            }}
                            errors={
                                errors as Record<string, string | undefined>
                            }
                        />
                    )}

                    <div className="flex gap-3">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Guardando...' : 'Guardar cambios'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={salesIndex.url()}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

SalesEdit.layout = {
    breadcrumbs: [
        { title: 'Ventas', href: salesIndex.url() },
        { title: 'Editar venta', href: '#' },
    ],
};

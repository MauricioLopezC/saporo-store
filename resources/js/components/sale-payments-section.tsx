import { PlusIcon, TrashIcon } from 'lucide-react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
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

export interface SalePaymentForm {
    payment_method: App.Enums.PaymentMethod;
    amount: number;
    amount_tendered: string;
    reference: string;
}

export const createEmptyPayment = (
    amount = 0,
    method: App.Enums.PaymentMethod = 'CASH',
): SalePaymentForm => ({
    payment_method: method,
    amount: Number(Math.max(0, amount).toFixed(2)),
    amount_tendered: '',
    reference: '',
});

interface SalePaymentsSectionProps {
    payments: SalePaymentForm[];
    paymentMethods: App.Data.Shared.EnumOptionData[];
    total: number;
    onChange: (payments: SalePaymentForm[], manualAmountEdit?: boolean) => void;
    errors: Record<string, string | undefined>;
}

export default function SalePaymentsSection({
    payments,
    paymentMethods,
    total,
    onChange,
    errors,
}: SalePaymentsSectionProps) {
    const roundedTotal = Number(Math.max(0, total).toFixed(2));
    const paymentsSum = Number(
        payments
            .reduce((sum, p) => sum + (Number(p.amount) || 0), 0)
            .toFixed(2),
    );
    const remaining = Number((roundedTotal - paymentsSum).toFixed(2));

    function addPayment() {
        const defaultMethod: App.Enums.PaymentMethod =
            payments[0]?.payment_method === 'CASH' ? 'DEBIT_CARD' : 'CASH';
        onChange(
            [
                ...payments,
                createEmptyPayment(Math.max(0, remaining), defaultMethod),
            ],
            true,
        );
    }

    function removePayment(index: number) {
        onChange(
            payments.filter((_, i) => i !== index),
            true,
        );
    }

    function updatePayment(
        index: number,
        field: keyof SalePaymentForm,
        value: string | number,
    ) {
        const updated = payments.map((payment, i) => {
            if (i !== index) {
                return payment;
            }

            if (field === 'payment_method') {
                return {
                    ...payment,
                    payment_method: value as App.Enums.PaymentMethod,
                    amount_tendered:
                        value === 'CASH' ? payment.amount_tendered : '',
                    reference: value === 'CASH' ? '' : payment.reference,
                };
            }

            return { ...payment, [field]: value };
        });

        onChange(updated, field === 'amount');
    }

    return (
        <div className="space-y-3 rounded-md border p-4">
            <div className="flex items-center justify-between">
                <div>
                    <Label>Medios de pago *</Label>
                    <p className="text-xs text-muted-foreground">
                        Puedes registrar uno o varios medios combinados
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={addPayment}
                >
                    <PlusIcon />
                    Agregar medio
                </Button>
            </div>

            <InputError message={errors.payments} />

            <div className="space-y-3">
                {payments.map((payment, index) => {
                    const isCash = payment.payment_method === 'CASH';
                    const tendered =
                        payment.amount_tendered !== ''
                            ? parseFloat(payment.amount_tendered)
                            : null;
                    const change =
                        isCash && tendered !== null && !Number.isNaN(tendered)
                            ? Number((tendered - payment.amount).toFixed(2))
                            : null;

                    return (
                        <div
                            key={index}
                            className="grid gap-3 rounded-md border bg-muted/20 p-3 sm:grid-cols-12 sm:items-start"
                        >
                            <div className="grid gap-1 sm:col-span-4">
                                <Label
                                    htmlFor={`payment_method_${index}`}
                                    className="text-xs text-muted-foreground"
                                >
                                    Medio de pago
                                </Label>
                                <Select
                                    value={payment.payment_method}
                                    onValueChange={(value) =>
                                        updatePayment(
                                            index,
                                            'payment_method',
                                            value,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        id={`payment_method_${index}`}
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {paymentMethods.map((method) => (
                                            <SelectItem
                                                key={method.value}
                                                value={method.value}
                                            >
                                                {method.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={
                                        errors[
                                            `payments.${index}.payment_method`
                                        ]
                                    }
                                />
                            </div>

                            <div className="grid gap-1 sm:col-span-3">
                                <Label
                                    htmlFor={`payment_amount_${index}`}
                                    className="text-xs text-muted-foreground"
                                >
                                    Importe
                                </Label>
                                <Input
                                    id={`payment_amount_${index}`}
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    value={payment.amount}
                                    onChange={(e) =>
                                        updatePayment(
                                            index,
                                            'amount',
                                            parseFloat(e.target.value) || 0,
                                        )
                                    }
                                    required
                                    className="text-right tabular-nums"
                                />
                                <InputError
                                    message={errors[`payments.${index}.amount`]}
                                />
                            </div>

                            {isCash ? (
                                <div className="grid gap-1 sm:col-span-4">
                                    <Label
                                        htmlFor={`payment_tendered_${index}`}
                                        className="text-xs text-muted-foreground"
                                    >
                                        Recibido (opcional)
                                    </Label>
                                    <Input
                                        id={`payment_tendered_${index}`}
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        placeholder="Con cuánto paga"
                                        value={payment.amount_tendered}
                                        onChange={(e) =>
                                            updatePayment(
                                                index,
                                                'amount_tendered',
                                                e.target.value,
                                            )
                                        }
                                        className="text-right tabular-nums"
                                    />
                                    {change !== null && (
                                        <p
                                            className={`text-xs font-medium tabular-nums ${
                                                change >= 0
                                                    ? 'text-green-700 dark:text-green-400'
                                                    : 'text-destructive'
                                            }`}
                                        >
                                            {change >= 0
                                                ? `Vuelto: $${change.toFixed(2)}`
                                                : `Faltan: $${Math.abs(change).toFixed(2)}`}
                                        </p>
                                    )}
                                    <InputError
                                        message={
                                            errors[
                                                `payments.${index}.amount_tendered`
                                            ]
                                        }
                                    />
                                </div>
                            ) : (
                                <div className="grid gap-1 sm:col-span-4">
                                    <Label
                                        htmlFor={`payment_reference_${index}`}
                                        className="text-xs text-muted-foreground"
                                    >
                                        Referencia (opcional)
                                    </Label>
                                    <Input
                                        id={`payment_reference_${index}`}
                                        value={payment.reference}
                                        onChange={(e) =>
                                            updatePayment(
                                                index,
                                                'reference',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="N° cupón o comprobante"
                                    />
                                    <InputError
                                        message={
                                            errors[
                                                `payments.${index}.reference`
                                            ]
                                        }
                                    />
                                </div>
                            )}

                            <div className="flex items-end justify-end sm:col-span-1 sm:pt-5">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="text-destructive hover:text-destructive"
                                    onClick={() => removePayment(index)}
                                    disabled={payments.length === 1}
                                >
                                    <TrashIcon className="h-4 w-4" />
                                    <span className="sr-only">
                                        Quitar medio de pago
                                    </span>
                                </Button>
                            </div>
                        </div>
                    );
                })}
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3 text-sm">
                <span className="text-muted-foreground tabular-nums">
                    Cubierto:{' '}
                    <strong className="text-foreground">
                        ${paymentsSum.toFixed(2)}
                    </strong>{' '}
                    / Total:{' '}
                    <strong className="text-foreground">
                        ${roundedTotal.toFixed(2)}
                    </strong>
                </span>
                {Math.abs(remaining) <= 0.009 ? (
                    <Badge variant="default">Pago completo</Badge>
                ) : remaining > 0 ? (
                    <Badge variant="secondary" className="tabular-nums">
                        Resta cubrir: ${remaining.toFixed(2)}
                    </Badge>
                ) : (
                    <Badge variant="destructive" className="tabular-nums">
                        Excede por: ${Math.abs(remaining).toFixed(2)}
                    </Badge>
                )}
            </div>
        </div>
    );
}

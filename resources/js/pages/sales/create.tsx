import { Head, Link, useForm } from '@inertiajs/react';
import { PlusIcon, TrashIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { index as cashRegistersIndex } from '@/actions/App/Http/Controllers/CashRegister/CashRegisterController';
import SaleController, {
    index as salesIndex,
} from '@/actions/App/Http/Controllers/Sales/SaleController';
import CustomerSearchSelect from '@/components/customer-search-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ProductSearchSelect from '@/components/product-search-select';
import SalePaymentsSection, {
    createEmptyPayment,
} from '@/components/sale-payments-section';
import type { SalePaymentForm } from '@/components/sale-payments-section';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface SaleItemForm {
    product_id: number | '';
    quantity: number;
    unit_price: number;
    discount: number;
}

const emptyItem = (): SaleItemForm => ({
    product_id: '',
    quantity: 1,
    unit_price: 0,
    discount: 0,
});

export default function SalesCreate({
    branches,
    paymentMethods,
    openCashRegisterBranchIds,
}: {
    branches: App.Data.Shared.OptionData[];
    paymentMethods: App.Data.Shared.EnumOptionData[];
    openCashRegisterBranchIds: number[];
}) {
    const [selectedCustomer, setSelectedCustomer] =
        useState<App.Data.Shared.OptionData | null>(null);
    const [selectedProducts, setSelectedProducts] = useState<
        Record<number, App.Data.Sales.SaleProductOptionData>
    >({});
    const [isSinglePaymentAuto, setIsSinglePaymentAuto] = useState(true);

    const { data, setData, post, processing, errors, transform } = useForm<{
        branch_id: number | '';
        customer_id: number | '';
        status: string;
        discount: number;
        tax: number;
        notes: string;
        items: SaleItemForm[];
        payments: SalePaymentForm[];
    }>({
        branch_id: '',
        customer_id: '',
        status: 'COMPLETED',
        discount: 0,
        tax: 0,
        notes: '',
        items: [emptyItem()],
        payments: [createEmptyPayment(0)],
    });

    const integerUnits = ['unidad', 'caja', 'docena', 'par'];

    function addItem() {
        setData('items', [...data.items, emptyItem()]);
    }

    function removeItem(index: number) {
        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );
    }

    function selectProduct(
        index: number,
        product: App.Data.Sales.SaleProductOptionData,
    ) {
        setSelectedProducts((prev) => ({ ...prev, [product.id]: product }));

        const updated = data.items.map((item, i) => {
            if (i !== index) {
                return item;
            }

            return {
                ...item,
                product_id: product.id,
                unit_price: parseFloat(product.price ?? '0'),
            };
        });

        setData('items', updated);
    }

    function updateItem(
        index: number,
        field: keyof SaleItemForm,
        value: number | string,
    ) {
        const updated = data.items.map((item, i) => {
            if (i !== index) {
                return item;
            }

            return { ...item, [field]: value };
        });

        setData('items', updated);
    }

    function itemSubtotal(item: SaleItemForm): number {
        return Math.max(0, (item.unit_price - item.discount) * item.quantity);
    }

    const itemsSubtotal = data.items.reduce(
        (sum, item) => sum + itemSubtotal(item),
        0,
    );
    const total = itemsSubtotal - data.discount + data.tax;
    const roundedTotal = Number(Math.max(0, total).toFixed(2));
    const missingOpenCashRegister =
        data.status === 'COMPLETED' &&
        data.branch_id !== '' &&
        !openCashRegisterBranchIds.includes(Number(data.branch_id));

    useEffect(() => {
        if (!isSinglePaymentAuto || data.payments.length !== 1) {
            return;
        }

        if (data.payments[0].amount !== roundedTotal) {
            setData('payments', [
                { ...data.payments[0], amount: roundedTotal },
            ]);
        }
    }, [roundedTotal, isSinglePaymentAuto, data.payments, setData]);

    function submit(e: React.FormEvent) {
        e.preventDefault();
        transform((formData) => ({
            ...formData,
            payments:
                formData.status === 'COMPLETED'
                    ? formData.payments.map((payment) => ({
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
                      }))
                    : [],
        }));
        post(SaleController.store.url());
    }

    const selectClass =
        'rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 w-full';

    return (
        <>
            <Head title="Nueva venta" />

            <div className="space-y-6 p-6">
                <Heading
                    title="Nueva venta"
                    description="Registra una venta con sus ítems"
                />

                <form onSubmit={submit} className="max-w-3xl space-y-6">
                    {/* Cabecera */}
                    <div className="grid gap-5 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="branch_id">Sucursal *</Label>
                            <select
                                id="branch_id"
                                value={data.branch_id}
                                onChange={(e) =>
                                    setData('branch_id', Number(e.target.value))
                                }
                                required
                                className={selectClass}
                            >
                                <option value="">
                                    Selecciona una sucursal
                                </option>
                                {branches.map((b) => (
                                    <option key={b.id} value={b.id}>
                                        {b.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.branch_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="customer_id">Cliente</Label>
                            <CustomerSearchSelect
                                selectedCustomer={selectedCustomer}
                                onSelect={(customer) => {
                                    setSelectedCustomer(customer);
                                    setData(
                                        'customer_id',
                                        customer ? customer.id : '',
                                    );
                                }}
                            />
                            <InputError message={errors.customer_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="status">Estado</Label>
                            <select
                                id="status"
                                value={data.status}
                                onChange={(e) =>
                                    setData('status', e.target.value)
                                }
                                className={selectClass}
                            >
                                <option value="PENDING">Pendiente</option>
                                <option value="COMPLETED">Completada</option>
                            </select>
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

                    {/* Ítems */}
                    <div className="space-y-3">
                        <div className="flex items-center justify-between">
                            <Label>Ítems *</Label>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addItem}
                            >
                                <PlusIcon />
                                Agregar ítem
                            </Button>
                        </div>

                        {(errors as any).items && (
                            <p className="text-sm text-destructive">
                                {(errors as any).items}
                            </p>
                        )}

                        <div className="rounded-md border">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/50">
                                        <th className="px-3 py-2 text-left font-medium text-muted-foreground">
                                            Producto
                                        </th>
                                        <th className="w-24 px-3 py-2 text-right font-medium text-muted-foreground">
                                            Cantidad
                                        </th>
                                        <th className="w-28 px-3 py-2 text-right font-medium text-muted-foreground">
                                            Precio unit.
                                        </th>
                                        <th className="w-24 px-3 py-2 text-right font-medium text-muted-foreground">
                                            Desc. unit.
                                        </th>
                                        <th className="w-24 px-3 py-2 text-right font-medium text-muted-foreground">
                                            Subtotal
                                        </th>
                                        <th className="w-10 px-3 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {data.items.map((item, index) => (
                                        <tr key={index}>
                                            <td className="px-3 py-2">
                                                <ProductSearchSelect
                                                    selectedProduct={
                                                        item.product_id !== ''
                                                            ? (selectedProducts[
                                                                  item
                                                                      .product_id
                                                              ] ?? null)
                                                            : null
                                                    }
                                                    onSelect={(product) =>
                                                        selectProduct(
                                                            index,
                                                            product,
                                                        )
                                                    }
                                                    required
                                                />
                                                <InputError
                                                    message={
                                                        (errors as any)[
                                                            `items.${index}.product_id`
                                                        ]
                                                    }
                                                />
                                            </td>
                                            <td className="px-3 py-2">
                                                <Input
                                                    type="number"
                                                    min={
                                                        integerUnits.includes(
                                                            selectedProducts[
                                                                item.product_id as number
                                                            ]?.unit ?? '',
                                                        )
                                                            ? '1'
                                                            : '0.001'
                                                    }
                                                    step={
                                                        integerUnits.includes(
                                                            selectedProducts[
                                                                item.product_id as number
                                                            ]?.unit ?? '',
                                                        )
                                                            ? '1'
                                                            : '0.001'
                                                    }
                                                    value={item.quantity}
                                                    onChange={(e) =>
                                                        updateItem(
                                                            index,
                                                            'quantity',
                                                            parseFloat(
                                                                e.target.value,
                                                            ) || 0,
                                                        )
                                                    }
                                                    required
                                                    className="text-right"
                                                />
                                                <InputError
                                                    message={
                                                        (errors as any)[
                                                            `items.${index}.quantity`
                                                        ]
                                                    }
                                                />
                                            </td>
                                            <td className="px-3 py-2">
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    value={item.unit_price}
                                                    onChange={(e) =>
                                                        updateItem(
                                                            index,
                                                            'unit_price',
                                                            parseFloat(
                                                                e.target.value,
                                                            ) || 0,
                                                        )
                                                    }
                                                    required
                                                    className="text-right"
                                                />
                                                <InputError
                                                    message={
                                                        (errors as any)[
                                                            `items.${index}.unit_price`
                                                        ]
                                                    }
                                                />
                                            </td>
                                            <td className="px-3 py-2">
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    value={item.discount}
                                                    onChange={(e) =>
                                                        updateItem(
                                                            index,
                                                            'discount',
                                                            parseFloat(
                                                                e.target.value,
                                                            ) || 0,
                                                        )
                                                    }
                                                    className="text-right"
                                                />
                                            </td>
                                            <td className="px-3 py-2 text-right font-medium tabular-nums">
                                                ${itemSubtotal(item).toFixed(2)}
                                            </td>
                                            <td className="px-3 py-2">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="text-destructive hover:text-destructive"
                                                    onClick={() =>
                                                        removeItem(index)
                                                    }
                                                    disabled={
                                                        data.items.length === 1
                                                    }
                                                >
                                                    <TrashIcon className="h-4 w-4" />
                                                </Button>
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
                                ${itemsSubtotal.toFixed(2)}
                            </span>
                        </div>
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
                                className="h-7 text-right text-sm"
                            />
                        </div>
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
                                className="h-7 text-right text-sm"
                            />
                        </div>
                        <div className="flex justify-between border-t pt-2 text-sm font-semibold">
                            <span>Total</span>
                            <span className="tabular-nums">
                                ${total.toFixed(2)}
                            </span>
                        </div>
                    </div>

                    {/* Medios de pago */}
                    {missingOpenCashRegister && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800/40 dark:bg-amber-900/20 dark:text-amber-300">
                            <span>
                                Esta sucursal no tiene una caja abierta. Abre la
                                caja antes de registrar una venta completada.
                            </span>
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={cashRegistersIndex.url({
                                        query: { branch_id: data.branch_id },
                                    })}
                                >
                                    Ir a Caja diaria
                                </Link>
                            </Button>
                        </div>
                    )}

                    {data.status === 'COMPLETED' ? (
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
                    ) : (
                        <p className="rounded-md border border-dashed px-4 py-3 text-sm text-muted-foreground">
                            Los medios de pago se registrarán cuando la venta
                            pase a estado <strong>Completada</strong>.
                        </p>
                    )}

                    <div className="flex gap-3">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Guardando...' : 'Registrar venta'}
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

SalesCreate.layout = {
    breadcrumbs: [
        { title: 'Ventas', href: salesIndex.url() },
        { title: 'Nueva venta', href: SaleController.create.url() },
    ],
};

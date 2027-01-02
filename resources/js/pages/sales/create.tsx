import { Head, Link, useForm, useHttp } from '@inertiajs/react';
import { AlertTriangleIcon, MapPinIcon, TrashIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { index as cashRegistersIndex } from '@/actions/App/Http/Controllers/CashRegister/CashRegisterController';
import { search as searchProducts } from '@/actions/App/Http/Controllers/Catalog/ProductController';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

interface SaleItemForm {
    product_id: number;
    quantity: number;
    unit_price: number;
    discount: number;
}

export default function SalesCreate({
    branches,
    defaultBranchId,
    paymentMethods,
    openCashRegisterBranchIds,
}: {
    branches: App.Data.Shared.OptionData[];
    defaultBranchId: number | null;
    paymentMethods: App.Data.Shared.EnumOptionData[];
    openCashRegisterBranchIds: number[];
}) {
    const [selectedCustomer, setSelectedCustomer] =
        useState<App.Data.Shared.OptionData | null>(null);
    const [selectedProducts, setSelectedProducts] = useState<
        Record<number, App.Data.Sales.SaleProductOptionData>
    >({});
    const [isSinglePaymentAuto, setIsSinglePaymentAuto] = useState(true);
    const [scanFeedback, setScanFeedback] = useState<{
        type: 'success' | 'error';
        message: string;
    } | null>(null);

    const refreshStockHttp = useHttp<
        Record<string, never>,
        App.Data.Sales.SaleProductOptionData[]
    >({});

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
        branch_id: defaultBranchId ?? '',
        customer_id: '',
        status: 'COMPLETED',
        discount: 0,
        tax: 0,
        notes: '',
        items: [],
        payments: [createEmptyPayment(0)],
    });

    const integerUnits = ['unidad', 'caja', 'docena', 'par'];

    function handleBranchChange(nextValue: string) {
        const nextBranchId: number | '' =
            nextValue === '' ? '' : Number(nextValue);
        setData('branch_id', nextBranchId);

        const productIds = Object.keys(selectedProducts);

        if (nextBranchId === '' || productIds.length === 0) {
            return;
        }

        refreshStockHttp.cancel();
        void refreshStockHttp
            .get(
                searchProducts.url({
                    query: {
                        branch_id: nextBranchId,
                        ids: productIds.join(','),
                    },
                }),
            )
            .then((refreshed) => {
                if (!refreshed) {
                    return;
                }

                setSelectedProducts((prev) => {
                    const next = { ...prev };

                    for (const product of refreshed) {
                        next[product.id] = product;
                    }

                    return next;
                });
            })
            .catch(() => {});
    }

    function addOrIncrementProduct(
        product: App.Data.Sales.SaleProductOptionData,
    ) {
        setSelectedProducts((prev) => ({ ...prev, [product.id]: product }));

        const existingIndex = data.items.findIndex(
            (item) => item.product_id === product.id,
        );

        if (existingIndex !== -1) {
            const nextQty = Number(
                (data.items[existingIndex].quantity + 1).toFixed(3),
            );
            const updated = data.items.map((item, i) =>
                i === existingIndex ? { ...item, quantity: nextQty } : item,
            );
            setData('items', updated);
            setScanFeedback({
                type: 'success',
                message: `+1 [${product.sku}] ${product.name} (cantidad: ${nextQty})`,
            });

            return;
        }

        setData('items', [
            ...data.items,
            {
                product_id: product.id,
                quantity: 1,
                unit_price: parseFloat(product.price ?? '0'),
                discount: 0,
            },
        ]);
        setScanFeedback({
            type: 'success',
            message: `Agregado: [${product.sku}] ${product.name}`,
        });
    }

    function removeItem(index: number) {
        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );
    }

    function updateItem(
        index: number,
        field: keyof SaleItemForm,
        value: number,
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

    const quantityByProduct = data.items.reduce<Record<number, number>>(
        (acc, item) => {
            acc[item.product_id] =
                (acc[item.product_id] ?? 0) + (item.quantity || 0);

            return acc;
        },
        {},
    );

    const insufficientStockProducts =
        data.status === 'COMPLETED' && data.branch_id !== ''
            ? Object.entries(quantityByProduct)
                  .map(([productIdStr, requestedQty]) => {
                      const product = selectedProducts[Number(productIdStr)];

                      if (!product || product.available_stock === null) {
                          return null;
                      }

                      if (requestedQty > product.available_stock) {
                          return {
                              product,
                              requestedQty,
                              availableStock: product.available_stock,
                          };
                      }

                      return null;
                  })
                  .filter(
                      (
                          entry,
                      ): entry is {
                          product: App.Data.Sales.SaleProductOptionData;
                          requestedQty: number;
                          availableStock: number;
                      } => entry !== null,
                  )
            : [];

    const hasInsufficientStock = insufficientStockProducts.length > 0;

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

    return (
        <>
            <Head title="Nueva venta" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-6">
                <Heading
                    title="Nueva venta"
                    description="Registra una venta con sus ítems"
                />

                <form onSubmit={submit} className="space-y-6">
                    {/* Cabecera */}
                    <div className="saporo-card grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="grid gap-2">
                            <Label htmlFor="branch_id">Sucursal *</Label>
                            <Select
                                value={
                                    data.branch_id !== ''
                                        ? String(data.branch_id)
                                        : ''
                                }
                                onValueChange={handleBranchChange}
                            >
                                <SelectTrigger
                                    id="branch_id"
                                    className="w-full"
                                    aria-invalid={Boolean(errors.branch_id)}
                                >
                                    <SelectValue placeholder="Seleccioná una sucursal" />
                                </SelectTrigger>
                                <SelectContent>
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
                            <Select
                                value={data.status}
                                onValueChange={(v) => setData('status', v)}
                            >
                                <SelectTrigger id="status" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="PENDING">
                                        Pendiente
                                    </SelectItem>
                                    <SelectItem value="COMPLETED">
                                        Completada
                                    </SelectItem>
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

                    {/* Buscador / escáner unificado */}
                    <div className="space-y-3">
                        <div className="space-y-2">
                            <Label htmlFor="product_pos_search">
                                Agregar productos *
                            </Label>
                            <ProductSearchSelect
                                branchId={data.branch_id}
                                onSelect={addOrIncrementProduct}
                                onNotFound={(term) =>
                                    setScanFeedback({
                                        type: 'error',
                                        message: `No se encontró ningún producto para "${term}".`,
                                    })
                                }
                            />
                            {scanFeedback ? (
                                <p
                                    className={
                                        scanFeedback.type === 'success'
                                            ? 'text-xs text-emerald-700 dark:text-emerald-400'
                                            : 'text-xs text-destructive'
                                    }
                                >
                                    {scanFeedback.message}
                                </p>
                            ) : (
                                <p className="text-xs text-muted-foreground">
                                    Escanea con lector de código de barras
                                    (Enter suma +1 automáticamente) o busca por
                                    nombre / SKU.
                                </p>
                            )}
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
                                    {data.items.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-4 py-8 text-center text-muted-foreground"
                                            >
                                                Todavía no hay productos en esta
                                                venta. Escanea un código o busca
                                                un producto arriba.
                                            </td>
                                        </tr>
                                    )}
                                    {data.items.map((item, index) => {
                                        const selectedProduct =
                                            selectedProducts[item.product_id] ??
                                            null;
                                        const totalRequested =
                                            quantityByProduct[
                                                item.product_id
                                            ] ?? 0;
                                        const exceedsStock =
                                            data.status === 'COMPLETED' &&
                                            data.branch_id !== '' &&
                                            selectedProduct !== null &&
                                            selectedProduct.available_stock !==
                                                null &&
                                            totalRequested >
                                                selectedProduct.available_stock;

                                        return (
                                            <tr
                                                key={item.product_id}
                                                className={
                                                    exceedsStock
                                                        ? 'bg-destructive/5'
                                                        : undefined
                                                }
                                            >
                                                <td className="px-3 py-2.5 align-top">
                                                    <div className="flex items-baseline gap-2">
                                                        {selectedProduct && (
                                                            <span className="font-mono text-xs text-muted-foreground">
                                                                {
                                                                    selectedProduct.sku
                                                                }
                                                            </span>
                                                        )}
                                                        <span className="font-medium">
                                                            {selectedProduct?.name ??
                                                                `Producto #${item.product_id}`}
                                                        </span>
                                                    </div>
                                                    {selectedProduct &&
                                                        data.branch_id !== '' &&
                                                        selectedProduct.available_stock !==
                                                            null && (
                                                            <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs">
                                                                <span
                                                                    className={
                                                                        exceedsStock
                                                                            ? 'font-medium text-destructive'
                                                                            : 'text-muted-foreground'
                                                                    }
                                                                >
                                                                    {exceedsStock
                                                                        ? `Stock insuficiente (disp: ${Number(selectedProduct.available_stock).toLocaleString('es')})`
                                                                        : `Stock disponible: ${Number(selectedProduct.available_stock).toLocaleString('es')}`}
                                                                </span>
                                                                {selectedProduct.location && (
                                                                    <span className="inline-flex items-center gap-1 text-muted-foreground">
                                                                        <MapPinIcon className="size-3" />
                                                                        {
                                                                            selectedProduct.location
                                                                        }
                                                                    </span>
                                                                )}
                                                            </div>
                                                        )}
                                                    <InputError
                                                        message={
                                                            (errors as any)[
                                                                `items.${index}.product_id`
                                                            ]
                                                        }
                                                    />
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <Input
                                                        type="number"
                                                        min={
                                                            integerUnits.includes(
                                                                selectedProduct?.unit ??
                                                                    '',
                                                            )
                                                                ? '1'
                                                                : '0.001'
                                                        }
                                                        step={
                                                            integerUnits.includes(
                                                                selectedProduct?.unit ??
                                                                    '',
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
                                                                    e.target
                                                                        .value,
                                                                ) || 0,
                                                            )
                                                        }
                                                        required
                                                        className={`text-right ${exceedsStock ? 'border-destructive focus-visible:ring-destructive' : ''}`}
                                                    />
                                                    <InputError
                                                        message={
                                                            (errors as any)[
                                                                `items.${index}.quantity`
                                                            ]
                                                        }
                                                    />
                                                </td>
                                                <td className="px-3 py-2 align-top">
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
                                                                    e.target
                                                                        .value,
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
                                                <td className="px-3 py-2 align-top">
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
                                                                    e.target
                                                                        .value,
                                                                ) || 0,
                                                            )
                                                        }
                                                        className="text-right"
                                                    />
                                                </td>
                                                <td className="px-3 py-2.5 text-right align-top font-medium tabular-nums">
                                                    $
                                                    {itemSubtotal(item).toFixed(
                                                        2,
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="text-destructive hover:text-destructive"
                                                        onClick={() =>
                                                            removeItem(index)
                                                        }
                                                    >
                                                        <TrashIcon className="h-4 w-4" />
                                                    </Button>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {hasInsufficientStock && (
                        <div className="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                            <AlertTriangleIcon className="mt-0.5 size-4 shrink-0" />
                            <div>
                                <p className="font-medium">
                                    Stock insuficiente en la sucursal
                                    seleccionada
                                </p>
                                <p className="text-xs">
                                    Ajusta las cantidades o guarda la venta como{' '}
                                    <strong>Pendiente</strong> para continuar.
                                </p>
                            </div>
                        </div>
                    )}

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
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                hasInsufficientStock ||
                                data.items.length === 0
                            }
                        >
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

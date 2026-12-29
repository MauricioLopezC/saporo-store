import { Head, Link, useForm, useHttp } from '@inertiajs/react';
import {
    AlertTriangleIcon,
    MapPinIcon,
    PlusIcon,
    ScanBarcodeIcon,
    TrashIcon,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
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
    const [scanCode, setScanCode] = useState('');
    const [scanFeedback, setScanFeedback] = useState<{
        type: 'success' | 'error';
        message: string;
    } | null>(null);

    const scannerInputRef = useRef<HTMLInputElement>(null);

    const scanHttp = useHttp<
        Record<string, never>,
        App.Data.Sales.SaleProductOptionData[]
    >({});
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
        items: [emptyItem()],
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

    async function handleBarcodeScan() {
        const trimmed = scanCode.trim();

        if (trimmed === '') {
            return;
        }

        setScanFeedback(null);
        const queryParams: Record<string, string | number> = { q: trimmed };

        if (data.branch_id !== '') {
            queryParams.branch_id = Number(data.branch_id);
        }

        scanHttp.cancel();

        try {
            const results =
                (await scanHttp.get(
                    searchProducts.url({ query: queryParams }),
                )) ?? [];
            const lower = trimmed.toLowerCase();

            const matched =
                results.find(
                    (p) =>
                        p.barcode !== null && p.barcode.toLowerCase() === lower,
                ) ??
                results.find((p) => p.sku.toLowerCase() === lower) ??
                null;

            if (!matched) {
                setScanFeedback({
                    type: 'error',
                    message: `No se encontró ningún producto con código o SKU "${trimmed}".`,
                });
                scannerInputRef.current?.select();

                return;
            }

            setSelectedProducts((prev) => ({ ...prev, [matched.id]: matched }));

            const existingIndex = data.items.findIndex(
                (item) => item.product_id === matched.id,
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
                    message: `+1 [${matched.sku}] ${matched.name} (cantidad: ${nextQty})`,
                });
            } else if (
                data.items.length === 1 &&
                data.items[0].product_id === ''
            ) {
                setData('items', [
                    {
                        product_id: matched.id,
                        quantity: 1,
                        unit_price: parseFloat(matched.price ?? '0'),
                        discount: 0,
                    },
                ]);
                setScanFeedback({
                    type: 'success',
                    message: `Agregado: [${matched.sku}] ${matched.name}`,
                });
            } else {
                setData('items', [
                    ...data.items,
                    {
                        product_id: matched.id,
                        quantity: 1,
                        unit_price: parseFloat(matched.price ?? '0'),
                        discount: 0,
                    },
                ]);
                setScanFeedback({
                    type: 'success',
                    message: `Agregado: [${matched.sku}] ${matched.name}`,
                });
            }

            setScanCode('');
            scannerInputRef.current?.focus();
        } catch {
            setScanFeedback({
                type: 'error',
                message: 'No se pudo buscar el código escaneado.',
            });
        }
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

    const quantityByProduct = data.items.reduce<Record<number, number>>(
        (acc, item) => {
            if (item.product_id !== '') {
                acc[item.product_id] =
                    (acc[item.product_id] ?? 0) + (item.quantity || 0);
            }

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

                <form onSubmit={submit} className="max-w-4xl space-y-6">
                    {/* Cabecera */}
                    <div className="grid gap-5 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="branch_id">Sucursal *</Label>
                            <select
                                id="branch_id"
                                value={data.branch_id}
                                onChange={(e) =>
                                    handleBranchChange(e.target.value)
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

                    {/* Escaneo rápido */}
                    <div className="space-y-2 rounded-md border bg-muted/30 p-3">
                        <Label
                            htmlFor="barcode_scanner"
                            className="flex items-center gap-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <ScanBarcodeIcon className="size-4" />
                            Escaneo rápido (código de barras o SKU)
                        </Label>
                        <div className="flex gap-2">
                            <Input
                                ref={scannerInputRef}
                                id="barcode_scanner"
                                value={scanCode}
                                onChange={(e) => setScanCode(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        void handleBarcodeScan();
                                    }
                                }}
                                placeholder="Escanea un código de barras o escribe un SKU y presiona Enter..."
                                autoComplete="off"
                            />
                            <Button
                                type="button"
                                variant="secondary"
                                disabled={
                                    scanHttp.processing ||
                                    scanCode.trim() === ''
                                }
                                onClick={() => void handleBarcodeScan()}
                            >
                                {scanHttp.processing
                                    ? 'Buscando...'
                                    : 'Agregar'}
                            </Button>
                        </div>
                        {scanFeedback && (
                            <p
                                className={
                                    scanFeedback.type === 'success'
                                        ? 'text-xs text-emerald-700 dark:text-emerald-400'
                                        : 'text-xs text-destructive'
                                }
                            >
                                {scanFeedback.message}
                            </p>
                        )}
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
                                    {data.items.map((item, index) => {
                                        const selectedProduct =
                                            item.product_id !== ''
                                                ? (selectedProducts[
                                                      item.product_id
                                                  ] ?? null)
                                                : null;
                                        const totalRequested =
                                            item.product_id !== ''
                                                ? (quantityByProduct[
                                                      item.product_id
                                                  ] ?? 0)
                                                : 0;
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
                                                key={index}
                                                className={
                                                    exceedsStock
                                                        ? 'bg-destructive/5'
                                                        : undefined
                                                }
                                            >
                                                <td className="px-3 py-2 align-top">
                                                    <ProductSearchSelect
                                                        selectedProduct={
                                                            selectedProduct
                                                        }
                                                        branchId={
                                                            data.branch_id
                                                        }
                                                        onSelect={(product) =>
                                                            selectProduct(
                                                                index,
                                                                product,
                                                            )
                                                        }
                                                        required
                                                    />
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
                                                <td className="px-3 py-2 text-right align-top font-medium tabular-nums">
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
                                                        disabled={
                                                            data.items
                                                                .length === 1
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
                            disabled={processing || hasInsufficientStock}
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

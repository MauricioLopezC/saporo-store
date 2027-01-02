import { Head, Link, useForm } from '@inertiajs/react';
import { TrashIcon } from 'lucide-react';
import { useState } from 'react';
import PurchaseController, {
    index as purchasesIndex,
} from '@/actions/App/Http/Controllers/Purchases/PurchaseController';
import InputError from '@/components/input-error';
import ProductSearchSelect from '@/components/product-search-select';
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

interface EditItemRow {
    product_id: number;
    sku: string;
    name: string;
    quantity: string;
    unit_cost: string;
}

export default function PurchasesEdit({
    purchase,
    branches,
    suppliers,
    statuses,
}: {
    purchase: App.Data.Purchases.PurchaseData;
    branches: App.Data.Shared.OptionData[];
    suppliers: App.Data.Shared.OptionData[];
    statuses: App.Data.Shared.EnumOptionData[];
}) {
    const [onlySupplierProducts, setOnlySupplierProducts] = useState(true);
    const [searchFeedback, setSearchFeedback] = useState<string | null>(null);

    const { data, setData, put, processing, errors } = useForm<{
        branch_id: number | '';
        supplier_id: number | '';
        status: string;
        invoice_number: string;
        notes: string;
        items: EditItemRow[];
    }>({
        branch_id: purchase.branch?.id ?? '',
        supplier_id: purchase.supplier?.id ?? '',
        status: purchase.status,
        invoice_number: purchase.invoice_number ?? '',
        notes: purchase.notes ?? '',
        items: (purchase.items ?? []).map((item) => ({
            product_id: item.product_id,
            sku: item.product.sku,
            name: item.product.name,
            quantity: String(Number(item.quantity)),
            unit_cost: String(item.unit_cost),
        })),
    });

    function addOrIncrementProduct(
        product: App.Data.Sales.SaleProductOptionData,
    ) {
        setSearchFeedback(null);
        const existingIndex = data.items.findIndex(
            (item) => item.product_id === product.id,
        );

        if (existingIndex >= 0) {
            const updated = [...data.items];
            const currentQty = parseFloat(updated[existingIndex].quantity) || 0;
            updated[existingIndex] = {
                ...updated[existingIndex],
                quantity: String(currentQty + 1),
            };
            setData('items', updated);

            return;
        }

        setData('items', [
            ...data.items,
            {
                product_id: product.id,
                sku: product.sku,
                name: product.name,
                quantity: '1',
                unit_cost: product.cost ?? '0.00',
            },
        ]);
    }

    function updateItem(
        index: number,
        field: 'quantity' | 'unit_cost',
        value: string,
    ) {
        const updated = [...data.items];
        updated[index] = { ...updated[index], [field]: value };
        setData('items', updated);
    }

    function removeItem(index: number) {
        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );
    }

    const total = data.items.reduce((sum, item) => {
        const qty = parseFloat(item.quantity) || 0;
        const cost = parseFloat(item.unit_cost) || 0;

        return sum + qty * cost;
    }, 0);

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        put(PurchaseController.update.url(purchase));
    }

    return (
        <>
            <Head title={`Editar ${purchase.purchase_number}`} />

            <div className="mx-auto max-w-5xl space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Editar compra {purchase.purchase_number}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Modificá los ítems, cantidades o costos antes de
                            recibir la mercadería.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={PurchaseController.show.url(purchase)}>
                            Volver al detalle
                        </Link>
                    </Button>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    <div className="grid gap-4 rounded-md border p-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-2">
                            <Label htmlFor="branch_id">Sucursal *</Label>
                            <Select
                                value={
                                    data.branch_id !== ''
                                        ? String(data.branch_id)
                                        : ''
                                }
                                onValueChange={(value) =>
                                    setData(
                                        'branch_id',
                                        value ? Number(value) : '',
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="branch_id"
                                    className="w-full"
                                    aria-invalid={Boolean(errors.branch_id)}
                                >
                                    <SelectValue placeholder="Seleccionar sucursal..." />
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

                        <div className="space-y-2">
                            <Label htmlFor="supplier_id">Proveedor *</Label>
                            <Select
                                value={
                                    data.supplier_id !== ''
                                        ? String(data.supplier_id)
                                        : ''
                                }
                                onValueChange={(value) =>
                                    setData(
                                        'supplier_id',
                                        value ? Number(value) : '',
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="supplier_id"
                                    className="w-full"
                                    aria-invalid={Boolean(errors.supplier_id)}
                                >
                                    <SelectValue placeholder="Seleccionar proveedor..." />
                                </SelectTrigger>
                                <SelectContent>
                                    {suppliers.map((s) => (
                                        <SelectItem
                                            key={s.id}
                                            value={String(s.id)}
                                        >
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.supplier_id} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="status">Estado *</Label>
                            <Select
                                value={data.status}
                                onValueChange={(value) =>
                                    setData('status', value)
                                }
                            >
                                <SelectTrigger id="status" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {statuses.map((s) => (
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

                        <div className="space-y-2">
                            <Label htmlFor="invoice_number">
                                N° Factura / Remito
                            </Label>
                            <Input
                                id="invoice_number"
                                value={data.invoice_number}
                                onChange={(e) =>
                                    setData('invoice_number', e.target.value)
                                }
                                placeholder="Ej. FC-A-0001-00012345"
                            />
                            <InputError message={errors.invoice_number} />
                        </div>
                    </div>

                    <div className="space-y-4 rounded-md border p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-semibold">
                                Productos de la compra
                            </h2>
                            {data.supplier_id !== '' && (
                                <label className="flex items-center gap-2 text-xs text-muted-foreground">
                                    <input
                                        type="checkbox"
                                        checked={onlySupplierProducts}
                                        onChange={(e) =>
                                            setOnlySupplierProducts(
                                                e.target.checked,
                                            )
                                        }
                                        className="rounded border-input"
                                    />
                                    Solo productos de este proveedor
                                </label>
                            )}
                        </div>

                        <ProductSearchSelect
                            branchId={data.branch_id}
                            supplierId={
                                onlySupplierProducts ? data.supplier_id : ''
                            }
                            priceDisplay="cost"
                            onSelect={addOrIncrementProduct}
                            onNotFound={(term) =>
                                setSearchFeedback(
                                    `No se encontró ningún producto para "${term}".`,
                                )
                            }
                        />

                        {searchFeedback && (
                            <p className="text-xs text-destructive">
                                {searchFeedback}
                            </p>
                        )}

                        <InputError message={errors.items} />

                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/50">
                                        <th className="px-3 py-2 text-left font-medium text-muted-foreground">
                                            Producto
                                        </th>
                                        <th className="w-32 px-3 py-2 text-right font-medium text-muted-foreground">
                                            Cantidad
                                        </th>
                                        <th className="w-40 px-3 py-2 text-right font-medium text-muted-foreground">
                                            Costo unit.
                                        </th>
                                        <th className="w-36 px-3 py-2 text-right font-medium text-muted-foreground">
                                            Subtotal
                                        </th>
                                        <th className="w-12 px-3 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {data.items.map((item, index) => {
                                        const qty =
                                            parseFloat(item.quantity) || 0;
                                        const cost =
                                            parseFloat(item.unit_cost) || 0;
                                        const subtotal = qty * cost;

                                        return (
                                            <tr key={item.product_id}>
                                                <td className="px-3 py-2">
                                                    <div className="font-medium">
                                                        {item.name}
                                                    </div>
                                                    <div className="font-mono text-xs text-muted-foreground">
                                                        {item.sku}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Input
                                                        type="number"
                                                        step="0.001"
                                                        min="0.001"
                                                        value={item.quantity}
                                                        onChange={(e) =>
                                                            updateItem(
                                                                index,
                                                                'quantity',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="text-right tabular-nums"
                                                        required
                                                    />
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        value={item.unit_cost}
                                                        onChange={(e) =>
                                                            updateItem(
                                                                index,
                                                                'unit_cost',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="text-right tabular-nums"
                                                        required
                                                    />
                                                </td>
                                                <td className="px-3 py-2 text-right font-medium tabular-nums">
                                                    ${subtotal.toFixed(2)}
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="text-destructive hover:text-destructive"
                                                        onClick={() =>
                                                            removeItem(index)
                                                        }
                                                    >
                                                        <TrashIcon className="size-4" />
                                                        <span className="sr-only">
                                                            Quitar
                                                        </span>
                                                    </Button>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                                <tfoot>
                                    <tr className="border-t bg-muted/30">
                                        <td
                                            colSpan={3}
                                            className="px-3 py-3 text-right font-semibold"
                                        >
                                            Total estimado
                                        </td>
                                        <td className="px-3 py-3 text-right text-base font-bold tabular-nums">
                                            ${total.toFixed(2)}
                                        </td>
                                        <td />
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="notes">Notas</Label>
                        <textarea
                            id="notes"
                            rows={3}
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:outline-none"
                        />
                        <InputError message={errors.notes} />
                    </div>

                    <div className="flex items-center justify-end gap-3">
                        <Button type="button" variant="outline" asChild>
                            <Link href={PurchaseController.show.url(purchase)}>
                                Cancelar
                            </Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing || data.items.length === 0}
                        >
                            Guardar cambios
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

PurchasesEdit.layout = {
    breadcrumbs: [
        { title: 'Compras', href: purchasesIndex.url() },
        { title: 'Editar compra', href: '#' },
    ],
};

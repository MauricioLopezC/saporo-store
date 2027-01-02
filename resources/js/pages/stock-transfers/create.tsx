import { Head, Link, useForm } from '@inertiajs/react';
import { PlusIcon, Trash2Icon } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo } from 'react';
import StockTransferController, {
    index as transfersIndex,
} from '@/actions/App/Http/Controllers/Inventory/StockTransferController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import SearchableSelect from '@/components/searchable-select';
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

type TransferItemRow = {
    product_id: string;
    quantity: string;
};

export default function StockTransferCreate({
    branches,
    defaultFromBranchId,
    products,
}: {
    branches: App.Data.Shared.OptionData[];
    defaultFromBranchId: number | null;
    products: App.Data.Shared.ProductOptionData[];
}) {
    const { data, setData, post, processing, errors } = useForm<{
        from_branch_id: string;
        to_branch_id: string;
        notes: string;
        items: TransferItemRow[];
    }>({
        from_branch_id:
            defaultFromBranchId !== null ? String(defaultFromBranchId) : '',
        to_branch_id: '',
        notes: '',
        items: [{ product_id: '', quantity: '1' }],
    });

    const productOptions = useMemo(
        () =>
            products.map((p) => ({
                value: String(p.id),
                label: p.name,
                sublabel: p.sku,
            })),
        [products],
    );

    function addItem() {
        setData('items', [...data.items, { product_id: '', quantity: '1' }]);
    }

    function removeItem(index: number) {
        if (data.items.length <= 1) {
            return;
        }

        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );
    }

    function updateItem(
        index: number,
        field: keyof TransferItemRow,
        value: string,
    ) {
        const next = data.items.map((item, i) =>
            i === index ? { ...item, [field]: value } : item,
        );
        setData('items', next);
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        post(StockTransferController.store.url());
    }

    const errorMap = errors as Record<string, string | undefined>;

    return (
        <>
            <Head title="Nueva transferencia de stock" />

            <div className="mx-auto w-full max-w-4xl space-y-6 p-6">
                <Heading
                    title="Nueva transferencia entre sucursales"
                    description="Descuenta stock en la sucursal de origen y lo acredita atómicamente en la sucursal de destino"
                />

                <form
                    onSubmit={handleSubmit}
                    className="saporo-card space-y-6 p-6"
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="from_branch_id">
                                Sucursal origen
                            </Label>
                            <Select
                                value={data.from_branch_id}
                                onValueChange={(v) =>
                                    setData('from_branch_id', v)
                                }
                            >
                                <SelectTrigger
                                    id="from_branch_id"
                                    className="w-full"
                                    aria-invalid={Boolean(
                                        errors.from_branch_id,
                                    )}
                                >
                                    <SelectValue placeholder="Seleccioná sucursal origen" />
                                </SelectTrigger>
                                <SelectContent>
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
                            <InputError message={errors.from_branch_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="to_branch_id">
                                Sucursal destino
                            </Label>
                            <Select
                                value={data.to_branch_id}
                                onValueChange={(v) =>
                                    setData('to_branch_id', v)
                                }
                            >
                                <SelectTrigger
                                    id="to_branch_id"
                                    className="w-full"
                                    aria-invalid={Boolean(errors.to_branch_id)}
                                >
                                    <SelectValue placeholder="Seleccioná sucursal destino" />
                                </SelectTrigger>
                                <SelectContent>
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
                            <InputError message={errors.to_branch_id} />
                        </div>
                    </div>

                    <div className="space-y-3">
                        <div className="flex items-center justify-between">
                            <Label>Productos a transferir</Label>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addItem}
                            >
                                <PlusIcon
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Agregar producto
                            </Button>
                        </div>

                        <InputError message={errors.items} />

                        <div className="space-y-3">
                            {data.items.map((item, index) => (
                                <div
                                    key={index}
                                    className="grid items-start gap-3 rounded-lg border border-border p-3 sm:grid-cols-[1fr_140px_auto]"
                                >
                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor={`item-product-${index}`}
                                        >
                                            Producto
                                        </Label>
                                        <SearchableSelect
                                            id={`item-product-${index}`}
                                            options={productOptions}
                                            value={item.product_id}
                                            onValueChange={(v) =>
                                                updateItem(
                                                    index,
                                                    'product_id',
                                                    v,
                                                )
                                            }
                                            placeholder="Seleccioná un producto"
                                            searchPlaceholder="Buscar por nombre o SKU..."
                                            aria-invalid={Boolean(
                                                errorMap[
                                                    `items.${index}.product_id`
                                                ],
                                            )}
                                        />
                                        <InputError
                                            message={
                                                errorMap[
                                                    `items.${index}.product_id`
                                                ]
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor={`item-qty-${index}`}>
                                            Cantidad
                                        </Label>
                                        <Input
                                            id={`item-qty-${index}`}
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
                                            required
                                            className="tabular-nums"
                                        />
                                        <InputError
                                            message={
                                                errorMap[
                                                    `items.${index}.quantity`
                                                ]
                                            }
                                        />
                                    </div>

                                    <div className="pt-6">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={data.items.length <= 1}
                                            onClick={() => removeItem(index)}
                                        >
                                            <Trash2Icon
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            <span className="sr-only">
                                                Quitar producto
                                            </span>
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="notes">Observaciones (opcional)</Label>
                        <Input
                            id="notes"
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                            maxLength={1000}
                            placeholder="Ej: Reposición semanal de sucursal centro"
                        />
                        <InputError message={errors.notes} />
                    </div>

                    <div className="flex gap-3 pt-2">
                        <Button type="submit" disabled={processing}>
                            {processing
                                ? 'Transfiriendo...'
                                : 'Confirmar transferencia'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={transfersIndex.url()}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

StockTransferCreate.layout = {
    breadcrumbs: [
        { title: 'Transferencias', href: transfersIndex.url() },
        {
            title: 'Nueva transferencia',
            href: StockTransferController.create.url(),
        },
    ],
};

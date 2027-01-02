import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import StockMovementController, {
    index as movementsIndex,
} from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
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

export default function StockMovementCreate({
    products,
    branches,
    defaultBranchId,
    defaultProductId,
    types,
    reasonsByType,
}: {
    products: App.Data.Shared.ProductOptionData[];
    branches: App.Data.Shared.OptionData[];
    defaultBranchId: number | null;
    defaultProductId: number | null;
    types: App.Data.Shared.EnumOptionData[];
    reasonsByType: Record<string, App.Data.Shared.EnumOptionData[]>;
}) {
    const initialType = types[0]?.value ?? '';
    const initialReason = (reasonsByType[initialType] ?? [])[0]?.value ?? '';

    const { data, setData, post, processing, errors } = useForm({
        type: initialType,
        reason_code: initialReason,
        product_id: defaultProductId !== null ? String(defaultProductId) : '',
        branch_id: defaultBranchId !== null ? String(defaultBranchId) : '',
        quantity: '',
        reason: '',
    });

    const availableReasons = reasonsByType[data.type] ?? [];
    const isAdjustment = data.type === 'ADJUSTMENT';
    const isOtherReason = data.reason_code === 'OTHER';

    const productOptions = useMemo(
        () =>
            products.map((p) => ({
                value: String(p.id),
                label: p.name,
                sublabel: p.sku,
            })),
        [products],
    );

    function handleTypeChange(nextType: string) {
        const nextReasons = reasonsByType[nextType] ?? [];
        setData({
            ...data,
            type: nextType,
            reason_code: nextReasons[0]?.value ?? '',
        });
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post(StockMovementController.store.url());
    }

    return (
        <>
            <Head title="Nuevo movimiento de stock" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-6">
                <Heading
                    title="Nuevo movimiento de stock"
                    description="Registrá una entrada, salida por merma o ajuste manual de inventario"
                />

                <form
                    onSubmit={handleSubmit}
                    className="saporo-card space-y-5 p-6"
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="type">Tipo de movimiento</Label>
                            <Select
                                value={data.type}
                                onValueChange={handleTypeChange}
                            >
                                <SelectTrigger
                                    id="type"
                                    className="w-full"
                                    aria-invalid={Boolean(errors.type)}
                                >
                                    <SelectValue placeholder="Seleccioná un tipo" />
                                </SelectTrigger>
                                <SelectContent>
                                    {types.map((t) => (
                                        <SelectItem
                                            key={t.value}
                                            value={t.value}
                                        >
                                            {t.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.type} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="reason_code">Motivo</Label>
                            <Select
                                value={data.reason_code}
                                onValueChange={(v) => setData('reason_code', v)}
                            >
                                <SelectTrigger
                                    id="reason_code"
                                    className="w-full"
                                    aria-invalid={Boolean(errors.reason_code)}
                                >
                                    <SelectValue placeholder="Seleccioná un motivo" />
                                </SelectTrigger>
                                <SelectContent>
                                    {availableReasons.map((reason) => (
                                        <SelectItem
                                            key={reason.value}
                                            value={reason.value}
                                        >
                                            {reason.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.reason_code} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="product_id">Producto</Label>
                            <SearchableSelect
                                id="product_id"
                                options={productOptions}
                                value={data.product_id}
                                onValueChange={(v) => setData('product_id', v)}
                                placeholder="Seleccioná un producto"
                                searchPlaceholder="Buscar por nombre o SKU..."
                                aria-invalid={Boolean(errors.product_id)}
                            />
                            <InputError message={errors.product_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="branch_id">Sucursal</Label>
                            <Select
                                value={data.branch_id}
                                onValueChange={(v) => setData('branch_id', v)}
                            >
                                <SelectTrigger
                                    id="branch_id"
                                    className="w-full"
                                    aria-invalid={Boolean(errors.branch_id)}
                                >
                                    <SelectValue placeholder="Seleccioná una sucursal" />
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
                            <InputError message={errors.branch_id} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-[200px_1fr]">
                        <div className="grid gap-2">
                            <Label htmlFor="quantity">
                                Cantidad
                                {isAdjustment && (
                                    <span className="ml-1 text-xs text-muted-foreground">
                                        (negativo reduce)
                                    </span>
                                )}
                            </Label>
                            <Input
                                id="quantity"
                                type="number"
                                step="0.001"
                                min={isAdjustment ? undefined : '0.001'}
                                value={data.quantity}
                                onChange={(e) =>
                                    setData('quantity', e.target.value)
                                }
                                placeholder={
                                    isAdjustment ? 'Ej: -5 o 10' : 'Ej: 10'
                                }
                                required
                                className="tabular-nums"
                            />
                            <InputError message={errors.quantity} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="reason">
                                Observaciones / Detalle
                                {!isOtherReason && (
                                    <span className="ml-1 text-xs text-muted-foreground">
                                        (opcional)
                                    </span>
                                )}
                            </Label>
                            <Input
                                id="reason"
                                type="text"
                                value={data.reason}
                                onChange={(e) =>
                                    setData('reason', e.target.value)
                                }
                                placeholder="Ej: Rotura en depósito, Remito N° 123, etc."
                                maxLength={255}
                                required={isOtherReason}
                            />
                            <InputError message={errors.reason} />
                        </div>
                    </div>

                    <div className="flex gap-3 pt-2">
                        <Button type="submit" disabled={processing}>
                            {processing
                                ? 'Guardando...'
                                : 'Registrar movimiento'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={movementsIndex.url()}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

StockMovementCreate.layout = {
    breadcrumbs: [
        { title: 'Movimientos de stock', href: movementsIndex.url() },
        {
            title: 'Nuevo movimiento',
            href: StockMovementController.create.url(),
        },
    ],
};

import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import StockMovementController, {
    index as movementsIndex,
} from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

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
    const [selectedType, setSelectedType] = useState(types[0]?.value ?? '');
    const availableReasons = reasonsByType[selectedType] ?? [];
    const [selectedReasonCode, setSelectedReasonCode] = useState(
        availableReasons[0]?.value ?? '',
    );

    const isAdjustment = selectedType === 'ADJUSTMENT';
    const isOtherReason = selectedReasonCode === 'OTHER';

    function handleTypeChange(nextType: string) {
        setSelectedType(nextType);
        const nextReasons = reasonsByType[nextType] ?? [];
        setSelectedReasonCode(nextReasons[0]?.value ?? '');
    }

    return (
        <>
            <Head title="Nuevo movimiento de stock" />

            <div className="space-y-6 p-6">
                <Heading
                    title="Nuevo movimiento de stock"
                    description="Registrá una entrada, salida por merma o ajuste manual de inventario"
                />

                <Form
                    {...StockMovementController.store.form()}
                    className="max-w-lg space-y-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="type">Tipo de movimiento</Label>
                                <select
                                    id="type"
                                    name="type"
                                    required
                                    value={selectedType}
                                    onChange={(e) =>
                                        handleTypeChange(e.target.value)
                                    }
                                    className="rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:outline-none"
                                >
                                    <option value="">Selecciona un tipo</option>
                                    {types.map((t) => (
                                        <option key={t.value} value={t.value}>
                                            {t.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.type} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="reason_code">Motivo</Label>
                                <select
                                    id="reason_code"
                                    name="reason_code"
                                    required
                                    value={selectedReasonCode}
                                    onChange={(e) =>
                                        setSelectedReasonCode(e.target.value)
                                    }
                                    className="rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:outline-none"
                                >
                                    <option value="">
                                        Selecciona un motivo
                                    </option>
                                    {availableReasons.map((reason) => (
                                        <option
                                            key={reason.value}
                                            value={reason.value}
                                        >
                                            {reason.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.reason_code} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="product_id">Producto</Label>
                                <select
                                    id="product_id"
                                    name="product_id"
                                    defaultValue={
                                        defaultProductId !== null
                                            ? String(defaultProductId)
                                            : ''
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:outline-none"
                                >
                                    <option value="">
                                        Selecciona un producto
                                    </option>
                                    {products.map((product) => (
                                        <option
                                            key={product.id}
                                            value={product.id}
                                        >
                                            [{product.sku}] {product.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.product_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="branch_id">Sucursal</Label>
                                <select
                                    id="branch_id"
                                    name="branch_id"
                                    defaultValue={
                                        defaultBranchId !== null
                                            ? String(defaultBranchId)
                                            : ''
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:outline-none"
                                >
                                    <option value="">
                                        Selecciona una sucursal
                                    </option>
                                    {branches.map((branch) => (
                                        <option
                                            key={branch.id}
                                            value={branch.id}
                                        >
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.branch_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="quantity">
                                    Cantidad
                                    {isAdjustment && (
                                        <span className="ml-1 text-xs text-muted-foreground">
                                            (negativo para reducir stock)
                                        </span>
                                    )}
                                </Label>
                                <Input
                                    id="quantity"
                                    name="quantity"
                                    type="number"
                                    step="0.001"
                                    min={isAdjustment ? undefined : '0.001'}
                                    placeholder={
                                        isAdjustment ? 'Ej: -5 o 10' : 'Ej: 10'
                                    }
                                    required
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
                                    name="reason"
                                    type="text"
                                    placeholder="Ej: Rotura en depósito, Remito N° 123, etc."
                                    maxLength={255}
                                    required={isOtherReason}
                                />
                                <InputError message={errors.reason} />
                            </div>

                            <div className="flex gap-3 pt-2">
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Guardando...'
                                        : 'Registrar movimiento'}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={movementsIndex.url()}>
                                        Cancelar
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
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

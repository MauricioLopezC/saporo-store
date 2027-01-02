import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import ProductStockController, {
    index as stockIndex,
} from '@/actions/App/Http/Controllers/Inventory/ProductStockController';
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

export default function ProductStockCreate({
    products,
    branches,
    defaultBranchId,
}: {
    products: App.Data.Shared.ProductOptionData[];
    branches: App.Data.Shared.OptionData[];
    defaultBranchId: number | null;
}) {
    const { data, setData, post, processing, errors } = useForm({
        product_id: '',
        branch_id: defaultBranchId !== null ? String(defaultBranchId) : '',
        stock: '0',
        min_stock: '0',
        location: '',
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

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post(ProductStockController.store.url());
    }

    return (
        <>
            <Head title="Nuevo stock" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-6">
                <Heading
                    title="Nuevo registro de stock"
                    description="Asigna stock inicial a un producto en una sucursal"
                />

                <form
                    onSubmit={handleSubmit}
                    className="saporo-card space-y-5 p-6"
                >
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

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="stock">Stock inicial</Label>
                            <Input
                                id="stock"
                                type="number"
                                step="0.001"
                                min="0"
                                value={data.stock}
                                onChange={(e) =>
                                    setData('stock', e.target.value)
                                }
                                required
                                className="tabular-nums"
                            />
                            <p className="text-xs text-muted-foreground">
                                Si es mayor a 0, se generará automáticamente un
                                movimiento de entrada inicial en el kárdex.
                            </p>
                            <InputError message={errors.stock} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="min_stock">Stock mínimo</Label>
                            <Input
                                id="min_stock"
                                type="number"
                                step="0.001"
                                min="0"
                                value={data.min_stock}
                                onChange={(e) =>
                                    setData('min_stock', e.target.value)
                                }
                                required
                                className="tabular-nums"
                            />
                            <InputError message={errors.min_stock} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="location">
                            Ubicación en depósito / góndola
                        </Label>
                        <Input
                            id="location"
                            type="text"
                            maxLength={100}
                            value={data.location}
                            onChange={(e) =>
                                setData('location', e.target.value)
                            }
                            placeholder="Ej: Pasillo 2 - Estante B"
                        />
                        <InputError message={errors.location} />
                    </div>

                    <div className="flex gap-3 pt-2">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Guardando...' : 'Registrar stock'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={stockIndex.url()}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

ProductStockCreate.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: stockIndex.url() },
        { title: 'Nuevo stock', href: ProductStockController.create.url() },
    ],
};

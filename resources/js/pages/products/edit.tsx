import { Head, Link, useForm } from '@inertiajs/react';
import ProductController, {
    index as productsIndex,
} from '@/actions/App/Http/Controllers/Catalog/ProductController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export default function ProductsEdit({
    product,
    categories,
    suppliers,
    units,
}: {
    product: App.Data.Catalog.ProductData;
    categories: App.Data.Shared.OptionData[];
    suppliers: App.Data.Shared.OptionData[];
    units: App.Data.Shared.EnumOptionData[];
}) {
    const { data, setData, put, processing, errors } = useForm({
        sku: product.sku,
        barcode: product.barcode ?? '',
        name: product.name,
        description: product.description ?? '',
        price: product.price,
        cost: product.cost ?? '',
        unit: product.unit,
        category_id: String(product.category_id),
        supplier_id: product.supplier_id ? String(product.supplier_id) : '',
        is_active: product.is_active,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        put(ProductController.update.url(product));
    }

    return (
        <>
            <Head title={`Editar — ${product.name}`} />

            <div className="mx-auto w-full max-w-4xl space-y-6 p-6">
                <Heading
                    title="Editar producto"
                    description={`Modificando "${product.name}"`}
                />

                <form onSubmit={submit} className="saporo-card space-y-6 p-6">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="sku">SKU *</Label>
                            <Input
                                id="sku"
                                value={data.sku}
                                onChange={(e) => setData('sku', e.target.value)}
                                required
                            />
                            <InputError message={errors.sku} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="barcode">Código de barras</Label>
                            <Input
                                id="barcode"
                                value={data.barcode}
                                onChange={(e) =>
                                    setData('barcode', e.target.value)
                                }
                                placeholder="Opcional"
                            />
                            <InputError message={errors.barcode} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="name">Nombre *</Label>
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            required
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="description">Descripción</Label>
                        <Input
                            id="description"
                            value={data.description}
                            onChange={(e) =>
                                setData('description', e.target.value)
                            }
                            placeholder="Opcional"
                        />
                        <InputError message={errors.description} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="price">Precio de venta *</Label>
                            <Input
                                id="price"
                                type="number"
                                step="0.01"
                                min="0"
                                value={data.price}
                                onChange={(e) =>
                                    setData('price', e.target.value)
                                }
                                required
                            />
                            <InputError message={errors.price} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="cost">Costo</Label>
                            <Input
                                id="cost"
                                type="number"
                                step="0.01"
                                min="0"
                                value={data.cost}
                                onChange={(e) =>
                                    setData('cost', e.target.value)
                                }
                                placeholder="0.00"
                            />
                            <InputError message={errors.cost} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Unidad *</Label>
                            <Select
                                value={data.unit}
                                onValueChange={(v) =>
                                    setData('unit', v as App.Enums.ProductUnit)
                                }
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="Seleccionar unidad" />
                                </SelectTrigger>
                                <SelectContent>
                                    {units.map((u) => (
                                        <SelectItem
                                            key={u.value}
                                            value={u.value}
                                        >
                                            {u.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.unit} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Categoría *</Label>
                            <Select
                                value={data.category_id}
                                onValueChange={(v) => setData('category_id', v)}
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="Seleccionar categoría" />
                                </SelectTrigger>
                                <SelectContent>
                                    {categories.map((cat) => (
                                        <SelectItem
                                            key={cat.id}
                                            value={String(cat.id)}
                                        >
                                            {cat.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.category_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Proveedor</Label>
                            <Select
                                value={data.supplier_id || 'none'}
                                onValueChange={(v) =>
                                    setData(
                                        'supplier_id',
                                        v === 'none' ? '' : v,
                                    )
                                }
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="Sin proveedor" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Sin proveedor
                                    </SelectItem>
                                    {suppliers.map((sup) => (
                                        <SelectItem
                                            key={sup.id}
                                            value={String(sup.id)}
                                        >
                                            {sup.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.supplier_id} />
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="is_active"
                            checked={data.is_active}
                            onCheckedChange={(checked) =>
                                setData('is_active', Boolean(checked))
                            }
                        />
                        <Label htmlFor="is_active">Producto activo</Label>
                    </div>

                    <div className="flex gap-3 pt-2">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Guardando...' : 'Guardar cambios'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={productsIndex.url()}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

ProductsEdit.layout = {
    breadcrumbs: [
        { title: 'Productos', href: productsIndex.url() },
        { title: 'Editar producto', href: '#' },
    ],
};

import { Head, Link, useForm, useHttp, usePage } from '@inertiajs/react';
import {
    ArrowLeftIcon,
    CheckIcon,
    EyeIcon,
    PercentIcon,
    XIcon,
} from 'lucide-react';
import { useState } from 'react';
import {
    index as bulkPricesIndex,
    preview as bulkPricesPreview,
    store as bulkPricesStore,
} from '@/actions/App/Http/Controllers/Catalog/BulkPriceUpdateController';
import { index as productsIndex } from '@/actions/App/Http/Controllers/Catalog/ProductController';
import InputError from '@/components/input-error';
import ProductSearchSelect from '@/components/product-search-select';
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

type ApplyToOption = 'price' | 'cost' | 'both';
type RoundingOption =
    'none' | 'nearest_10' | 'nearest_100' | 'ceil_10' | 'ceil_100';

interface SelectedProduct {
    id: number;
    sku: string;
    name: string;
    price: string;
    cost: string | null;
}

interface BulkPricePreviewPayload {
    supplier_id: number | null;
    category_id: number | null;
    product_ids: number[];
    percentage: string;
    apply_to: ApplyToOption;
    rounding: RoundingOption;
}

interface BulkPricePreviewResponse {
    items: App.Data.Catalog.BulkPricePreviewItemData[];
    summary: {
        count: number;
    };
}

export default function ProductsBulkPrices({
    categories,
    suppliers,
}: {
    categories: App.Data.Shared.OptionData[];
    suppliers: App.Data.Shared.OptionData[];
}) {
    const { flash } = usePage().props;
    const [selectedProducts, setSelectedProducts] = useState<SelectedProduct[]>(
        [],
    );
    const [previewItems, setPreviewItems] = useState<
        App.Data.Catalog.BulkPricePreviewItemData[] | null
    >(null);
    const [previewCount, setPreviewCount] = useState(0);
    const [previewError, setPreviewError] = useState<string | null>(null);

    const { data, setData, post, processing, errors, transform } = useForm<{
        supplier_id: number | '';
        category_id: number | '';
        product_ids: number[];
        percentage: string;
        apply_to: ApplyToOption;
        rounding: RoundingOption;
        reason: string;
    }>({
        supplier_id: '',
        category_id: '',
        product_ids: [],
        percentage: '',
        apply_to: 'price',
        rounding: 'none',
        reason: '',
    });

    const previewHttp = useHttp<
        BulkPricePreviewPayload,
        BulkPricePreviewResponse
    >({
        supplier_id: null,
        category_id: null,
        product_ids: [],
        percentage: '',
        apply_to: 'price',
        rounding: 'none',
    });

    function invalidatePreview() {
        setPreviewItems(null);
        setPreviewCount(0);
        setPreviewError(null);
    }

    function handleSelectProduct(
        product: App.Data.Sales.SaleProductOptionData,
    ) {
        if (selectedProducts.some((item) => item.id === product.id)) {
            return;
        }

        const nextProducts = [
            ...selectedProducts,
            {
                id: product.id,
                sku: product.sku,
                name: product.name,
                price: product.price,
                cost: product.cost,
            },
        ];

        setSelectedProducts(nextProducts);
        setData(
            'product_ids',
            nextProducts.map((item) => item.id),
        );
        invalidatePreview();
    }

    function removeSelectedProduct(productId: number) {
        const nextProducts = selectedProducts.filter(
            (item) => item.id !== productId,
        );
        setSelectedProducts(nextProducts);
        setData(
            'product_ids',
            nextProducts.map((item) => item.id),
        );
        invalidatePreview();
    }

    async function handlePreview() {
        setPreviewError(null);
        previewHttp.clearErrors();
        previewHttp.transform(() => ({
            supplier_id: data.supplier_id === '' ? null : data.supplier_id,
            category_id: data.category_id === '' ? null : data.category_id,
            product_ids: data.product_ids,
            percentage: data.percentage,
            apply_to: data.apply_to,
            rounding: data.rounding,
        }));

        try {
            const response = await previewHttp.post(bulkPricesPreview.url());
            setPreviewItems(response.items);
            setPreviewCount(response.summary.count);
        } catch {
            setPreviewItems(null);
            setPreviewCount(0);

            if (Object.keys(previewHttp.errors).length === 0) {
                setPreviewError(
                    'No se pudo generar la vista previa. Revisá los datos ingresados.',
                );
            }
        }
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();

        transform((current) => ({
            ...current,
            supplier_id:
                current.supplier_id === '' ? null : current.supplier_id,
            category_id:
                current.category_id === '' ? null : current.category_id,
        }));

        post(bulkPricesStore.url(), {
            onSuccess: () => {
                setPreviewItems(null);
                setPreviewCount(0);
            },
        });
    }

    const showCostColumns =
        data.apply_to === 'cost' || data.apply_to === 'both';

    const combinedErrors = {
        supplier_id: errors.supplier_id ?? previewHttp.errors.supplier_id,
        category_id: errors.category_id ?? previewHttp.errors.category_id,
        product_ids: errors.product_ids ?? previewHttp.errors.product_ids,
        percentage: errors.percentage ?? previewHttp.errors.percentage,
        apply_to: errors.apply_to ?? previewHttp.errors.apply_to,
        rounding: errors.rounding ?? previewHttp.errors.rounding,
        reason: errors.reason,
    };

    return (
        <>
            <Head title="Actualización masiva de precios" />

            <div className="mx-auto max-w-5xl space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-3">
                        <Button variant="ghost" size="icon" asChild>
                            <Link href={productsIndex.url()}>
                                <ArrowLeftIcon />
                                <span className="sr-only">Volver</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-xl font-semibold tracking-tight">
                                Actualización masiva de precios
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                Aplicá aumentos o descuentos por proveedor,
                                categoría o productos seleccionados con vista
                                previa antes de confirmar.
                            </p>
                        </div>
                    </div>
                </div>

                {flash.success && (
                    <div className="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800/30 dark:bg-green-900/20 dark:text-green-400">
                        {flash.success}
                    </div>
                )}

                {previewError && (
                    <div className="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        {previewError}
                    </div>
                )}

                <form onSubmit={handleSubmit} className="space-y-6">
                    <div className="space-y-4 rounded-md border p-4">
                        <div>
                            <h2 className="text-sm font-semibold">
                                1. Selección de productos
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Elegí al menos un proveedor, una categoría o
                                agregá productos específicos. Si combinás
                                filtros, se aplican en conjunto.
                            </p>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="supplier_id">Proveedor</Label>
                                <Select
                                    value={
                                        data.supplier_id !== ''
                                            ? String(data.supplier_id)
                                            : 'all'
                                    }
                                    onValueChange={(value) => {
                                        setData(
                                            'supplier_id',
                                            value === 'all'
                                                ? ''
                                                : Number(value),
                                        );
                                        invalidatePreview();
                                    }}
                                >
                                    <SelectTrigger
                                        id="supplier_id"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Todos los proveedores" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos los proveedores
                                        </SelectItem>
                                        {suppliers.map((supplier) => (
                                            <SelectItem
                                                key={supplier.id}
                                                value={String(supplier.id)}
                                            >
                                                {supplier.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={combinedErrors.supplier_id}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="category_id">Categoría</Label>
                                <Select
                                    value={
                                        data.category_id !== ''
                                            ? String(data.category_id)
                                            : 'all'
                                    }
                                    onValueChange={(value) => {
                                        setData(
                                            'category_id',
                                            value === 'all'
                                                ? ''
                                                : Number(value),
                                        );
                                        invalidatePreview();
                                    }}
                                >
                                    <SelectTrigger
                                        id="category_id"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Todas las categorías" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas las categorías
                                        </SelectItem>
                                        {categories.map((category) => (
                                            <SelectItem
                                                key={category.id}
                                                value={String(category.id)}
                                            >
                                                {category.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={combinedErrors.category_id}
                                />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="product_pos_search">
                                Productos específicos (opcional)
                            </Label>
                            <ProductSearchSelect
                                onSelect={handleSelectProduct}
                                supplierId={data.supplier_id}
                                placeholder="Buscar por nombre, SKU o código de barras para agregar..."
                            />
                            <InputError message={combinedErrors.product_ids} />

                            {selectedProducts.length > 0 && (
                                <div className="flex flex-wrap gap-2 pt-2">
                                    {selectedProducts.map((product) => (
                                        <Badge
                                            key={product.id}
                                            variant="secondary"
                                            className="flex items-center gap-1.5 py-1 pr-1.5 pl-2.5"
                                        >
                                            <span className="font-mono text-[11px] text-muted-foreground">
                                                {product.sku}
                                            </span>
                                            <span>{product.name}</span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    removeSelectedProduct(
                                                        product.id,
                                                    )
                                                }
                                                className="rounded-full p-0.5 hover:bg-muted"
                                                aria-label={`Quitar ${product.name}`}
                                            >
                                                <XIcon className="size-3" />
                                            </button>
                                        </Badge>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="space-y-4 rounded-md border p-4">
                        <div>
                            <h2 className="text-sm font-semibold">
                                2. Reglas de actualización
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Usá valores positivos para aumentar (ej. 15) o
                                negativos para descontar (ej. -10).
                            </p>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-2">
                                <Label htmlFor="percentage">Porcentaje *</Label>
                                <div className="relative">
                                    <Input
                                        id="percentage"
                                        type="number"
                                        step="0.01"
                                        min="-99"
                                        max="1000"
                                        value={data.percentage}
                                        onChange={(e) => {
                                            setData(
                                                'percentage',
                                                e.target.value,
                                            );
                                            invalidatePreview();
                                        }}
                                        placeholder="Ej. 15 o -10"
                                        className="pr-9"
                                        required
                                    />
                                    <PercentIcon className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                </div>
                                <InputError
                                    message={combinedErrors.percentage}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="apply_to">
                                    Aplicar sobre *
                                </Label>
                                <Select
                                    value={data.apply_to}
                                    onValueChange={(value) => {
                                        setData(
                                            'apply_to',
                                            value as ApplyToOption,
                                        );
                                        invalidatePreview();
                                    }}
                                >
                                    <SelectTrigger
                                        id="apply_to"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="price">
                                            Solo precio de venta
                                        </SelectItem>
                                        <SelectItem value="cost">
                                            Solo costo
                                        </SelectItem>
                                        <SelectItem value="both">
                                            Precio y costo
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={combinedErrors.apply_to} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="rounding">Redondeo *</Label>
                                <Select
                                    value={data.rounding}
                                    onValueChange={(value) => {
                                        setData(
                                            'rounding',
                                            value as RoundingOption,
                                        );
                                        invalidatePreview();
                                    }}
                                >
                                    <SelectTrigger
                                        id="rounding"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            Sin redondeo
                                        </SelectItem>
                                        <SelectItem value="nearest_10">
                                            Redondear a 10
                                        </SelectItem>
                                        <SelectItem value="nearest_100">
                                            Redondear a 100
                                        </SelectItem>
                                        <SelectItem value="ceil_10">
                                            Redondear hacia arriba a 10
                                        </SelectItem>
                                        <SelectItem value="ceil_100">
                                            Redondear hacia arriba a 100
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={combinedErrors.rounding} />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="reason">Motivo (opcional)</Label>
                            <Input
                                id="reason"
                                value={data.reason}
                                onChange={(e) =>
                                    setData('reason', e.target.value)
                                }
                                placeholder="Ej. Lista proveedor mayo"
                                maxLength={255}
                            />
                            <InputError message={combinedErrors.reason} />
                        </div>

                        <div className="flex flex-wrap items-center justify-end gap-3 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={handlePreview}
                                disabled={previewHttp.processing || processing}
                            >
                                <EyeIcon />
                                {previewHttp.processing
                                    ? 'Calculando...'
                                    : 'Vista previa'}
                            </Button>

                            <Button
                                type="submit"
                                disabled={
                                    processing ||
                                    previewHttp.processing ||
                                    previewItems === null ||
                                    previewItems.length === 0
                                }
                            >
                                <CheckIcon />
                                {processing
                                    ? 'Aplicando...'
                                    : 'Confirmar y aplicar cambios'}
                            </Button>
                        </div>
                    </div>
                </form>

                {previewItems !== null && (
                    <div className="space-y-3">
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-semibold">
                                Vista previa ({previewCount} producto
                                {previewCount !== 1 ? 's' : ''})
                            </h2>
                        </div>

                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/50">
                                        <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                            Producto
                                        </th>
                                        <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                            Precio actual
                                        </th>
                                        <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                            Precio nuevo
                                        </th>
                                        <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                            Diferencia
                                        </th>
                                        {showCostColumns && (
                                            <>
                                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                                    Costo actual
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                                    Costo nuevo
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                                    Dif. costo
                                                </th>
                                            </>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {previewItems.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={
                                                    showCostColumns ? 7 : 4
                                                }
                                                className="px-4 py-8 text-center text-muted-foreground"
                                            >
                                                No se encontraron productos
                                                activos para los filtros
                                                seleccionados.
                                            </td>
                                        </tr>
                                    )}
                                    {previewItems.map((item) => (
                                        <tr
                                            key={item.product_id}
                                            className="hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3">
                                                <div className="font-medium">
                                                    {item.name}
                                                </div>
                                                <div className="font-mono text-xs text-muted-foreground">
                                                    {item.sku}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-right text-muted-foreground tabular-nums">
                                                $
                                                {Number(
                                                    item.current_price,
                                                ).toFixed(2)}
                                            </td>
                                            <td className="px-4 py-3 text-right font-medium tabular-nums">
                                                $
                                                {Number(item.new_price).toFixed(
                                                    2,
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                <DiffValue
                                                    value={item.price_diff}
                                                />
                                            </td>
                                            {showCostColumns && (
                                                <>
                                                    <td className="px-4 py-3 text-right text-muted-foreground tabular-nums">
                                                        {item.current_cost !==
                                                        null
                                                            ? `$${Number(item.current_cost).toFixed(2)}`
                                                            : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-medium tabular-nums">
                                                        {item.new_cost !== null
                                                            ? `$${Number(item.new_cost).toFixed(2)}`
                                                            : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums">
                                                        {item.cost_diff !==
                                                        null ? (
                                                            <DiffValue
                                                                value={
                                                                    item.cost_diff
                                                                }
                                                            />
                                                        ) : (
                                                            <span className="text-muted-foreground">
                                                                —
                                                            </span>
                                                        )}
                                                    </td>
                                                </>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

function DiffValue({ value }: { value: string }) {
    const num = Number(value);

    if (num > 0) {
        return (
            <span className="font-medium text-emerald-700 dark:text-emerald-400">
                +${num.toFixed(2)}
            </span>
        );
    }

    if (num < 0) {
        return (
            <span className="font-medium text-destructive">
                -${Math.abs(num).toFixed(2)}
            </span>
        );
    }

    return <span className="text-muted-foreground">$0.00</span>;
}

ProductsBulkPrices.layout = {
    breadcrumbs: [
        { title: 'Productos', href: productsIndex.url() },
        { title: 'Actualización masiva', href: bulkPricesIndex.url() },
    ],
};

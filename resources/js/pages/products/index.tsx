import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    PlusIcon,
    PencilIcon,
    TrashIcon,
    EyeIcon,
    SearchIcon,
    PercentIcon,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { index as bulkPricesIndex } from '@/actions/App/Http/Controllers/Catalog/BulkPriceUpdateController';
import ProductController, {
    index as productsIndex,
} from '@/actions/App/Http/Controllers/Catalog/ProductController';
import ConfirmDialog from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export default function ProductsIndex({
    products,
    categories,
    suppliers,
    filters,
}: {
    products: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Catalog.ProductData
    >;
    categories: App.Data.Shared.OptionData[];
    suppliers: App.Data.Shared.OptionData[];
    filters: {
        search?: string;
        category_id?: string;
        supplier_id?: string;
        is_active?: string;
    };
}) {
    const { auth, flash } = usePage().props;
    const canManageProducts = Boolean(auth.can?.manageProducts);
    const canBulkUpdatePrices = Boolean(auth.can?.bulkUpdatePrices);
    const [search, setSearch] = useState(filters.search ?? '');
    const [prevFilterSearch, setPrevFilterSearch] = useState(filters.search);
    const [deletingProduct, setDeletingProduct] =
        useState<App.Data.Catalog.ProductData | null>(null);
    const isFirstRender = useRef(true);

    if (prevFilterSearch !== filters.search) {
        setPrevFilterSearch(filters.search);
        setSearch(filters.search ?? '');
    }

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;

            return;
        }

        if (search === (filters.search ?? '')) {
            return;
        }

        const timeout = setTimeout(() => {
            router.get(
                productsIndex.url(),
                { ...filters, search: search || undefined },
                { preserveState: true, replace: true },
            );
        }, 300);

        return () => clearTimeout(timeout);
    }, [search, filters]);

    function handleFilter(key: string, value: string) {
        router.get(
            productsIndex.url(),
            { ...filters, [key]: value || undefined },
            { preserveState: true, replace: true },
        );
    }

    function clearFilters() {
        setSearch('');
        router.get(
            productsIndex.url(),
            {},
            { preserveState: true, replace: true },
        );
    }

    const hasActiveFilters = Boolean(
        filters.search ||
        filters.category_id ||
        filters.supplier_id ||
        (filters.is_active !== undefined && filters.is_active !== ''),
    );

    function handleDelete(product: App.Data.Catalog.ProductData) {
        setDeletingProduct(product);
    }

    function confirmDelete() {
        if (!deletingProduct) {
            return;
        }

        router.delete(ProductController.destroy.url(deletingProduct), {
            preserveScroll: true,
            onFinish: () => setDeletingProduct(null),
        });
    }

    return (
        <>
            <Head title="Productos" />

            <div className="space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Productos
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {products.meta.total} producto
                            {products.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    {(canBulkUpdatePrices || canManageProducts) && (
                        <div className="flex items-center gap-2">
                            {canBulkUpdatePrices && (
                                <Button variant="outline" asChild>
                                    <Link href={bulkPricesIndex.url()}>
                                        <PercentIcon />
                                        Actualizar precios
                                    </Link>
                                </Button>
                            )}
                            {canManageProducts && (
                                <Button asChild>
                                    <Link href={ProductController.create.url()}>
                                        <PlusIcon />
                                        Nuevo producto
                                    </Link>
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <div className="relative w-72">
                        <SearchIcon className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            placeholder="Buscar por nombre, SKU o código de barras..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="pl-9"
                        />
                    </div>

                    <Select
                        value={filters.category_id ?? 'all'}
                        onValueChange={(value) =>
                            handleFilter(
                                'category_id',
                                value === 'all' ? '' : value,
                            )
                        }
                    >
                        <SelectTrigger aria-label="Categoría" className="w-48">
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

                    <Select
                        value={filters.supplier_id ?? 'all'}
                        onValueChange={(value) =>
                            handleFilter(
                                'supplier_id',
                                value === 'all' ? '' : value,
                            )
                        }
                    >
                        <SelectTrigger aria-label="Proveedor" className="w-48">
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

                    <Select
                        value={filters.is_active ?? 'all'}
                        onValueChange={(value) =>
                            handleFilter(
                                'is_active',
                                value === 'all' ? '' : value,
                            )
                        }
                    >
                        <SelectTrigger aria-label="Estado" className="w-44">
                            <SelectValue placeholder="Todos los estados" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todos los estados
                            </SelectItem>
                            <SelectItem value="1">Activo</SelectItem>
                            <SelectItem value="0">Inactivo</SelectItem>
                        </SelectContent>
                    </Select>

                    {hasActiveFilters && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={clearFilters}
                        >
                            Limpiar filtros
                        </Button>
                    )}
                </div>

                {flash.success && (
                    <div className="rounded-md border border-border bg-muted/40 px-4 py-3 text-sm text-foreground">
                        {flash.success}
                    </div>
                )}

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Listado de productos"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    SKU
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Nombre
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Categoría
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Precio
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Unidad
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Estado
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {products.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        {hasActiveFilters
                                            ? 'No se encontraron productos.'
                                            : 'No hay productos registrados.'}
                                    </td>
                                </tr>
                            )}
                            {products.data.map((product) => (
                                <tr
                                    key={product.id}
                                    className="hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                        {product.sku}
                                    </td>
                                    <td className="px-4 py-3 font-medium">
                                        {product.name}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {product.category?.name ?? (
                                            <span className="italic">—</span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        ${Number(product.price).toFixed(2)}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {product.unit}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                product.is_active
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {product.is_active
                                                ? 'Activo'
                                                : 'Inactivo'}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center justify-end gap-2">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={ProductController.show.url(
                                                        product,
                                                    )}
                                                >
                                                    <EyeIcon />
                                                    <span className="sr-only">
                                                        Ver
                                                    </span>
                                                </Link>
                                            </Button>
                                            {canManageProducts && (
                                                <>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={ProductController.edit.url(
                                                                product,
                                                            )}
                                                        >
                                                            <PencilIcon />
                                                            <span className="sr-only">
                                                                Editar
                                                            </span>
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        className="text-destructive hover:text-destructive"
                                                        onClick={() =>
                                                            handleDelete(
                                                                product,
                                                            )
                                                        }
                                                    >
                                                        <TrashIcon />
                                                        <span className="sr-only">
                                                            Eliminar
                                                        </span>
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {products.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {products.links.map((link, i) => (
                            <Button
                                key={i}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                asChild={!!link.url && !link.active}
                            >
                                {link.url && !link.active ? (
                                    <Link
                                        href={link.url}
                                        preserveScroll
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : (
                                    <span
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                )}
                            </Button>
                        ))}
                    </div>
                )}
            </div>

            <ConfirmDialog
                open={deletingProduct !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingProduct(null);
                    }
                }}
                title="Eliminar producto"
                description={
                    deletingProduct
                        ? `¿Eliminar el producto "${deletingProduct.name}"? Esta acción no se puede deshacer.`
                        : ''
                }
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />
        </>
    );
}

ProductsIndex.layout = {
    breadcrumbs: [{ title: 'Productos', href: productsIndex.url() }],
};

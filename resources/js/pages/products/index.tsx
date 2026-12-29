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
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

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

    const selectClass =
        'rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2';

    function handleDelete(product: App.Data.Catalog.ProductData) {
        if (confirm(`¿Eliminar el producto "${product.name}"?`)) {
            router.delete(ProductController.destroy.url(product));
        }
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

                    <select
                        aria-label="Categoría"
                        value={filters.category_id ?? ''}
                        onChange={(e) =>
                            handleFilter('category_id', e.target.value)
                        }
                        className={selectClass}
                    >
                        <option value="">Todas las categorías</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>

                    <select
                        aria-label="Proveedor"
                        value={filters.supplier_id ?? ''}
                        onChange={(e) =>
                            handleFilter('supplier_id', e.target.value)
                        }
                        className={selectClass}
                    >
                        <option value="">Todos los proveedores</option>
                        {suppliers.map((supplier) => (
                            <option key={supplier.id} value={supplier.id}>
                                {supplier.name}
                            </option>
                        ))}
                    </select>

                    <select
                        aria-label="Estado"
                        value={filters.is_active ?? ''}
                        onChange={(e) =>
                            handleFilter('is_active', e.target.value)
                        }
                        className={selectClass}
                    >
                        <option value="">Todos los estados</option>
                        <option value="1">Activo</option>
                        <option value="0">Inactivo</option>
                    </select>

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
                    <div className="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800/30 dark:bg-green-900/20 dark:text-green-400">
                        {flash.success}
                    </div>
                )}

                <div className="rounded-md border">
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
        </>
    );
}

ProductsIndex.layout = {
    breadcrumbs: [{ title: 'Productos', href: productsIndex.url() }],
};

import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { PencilIcon, PlusIcon, TrashIcon } from 'lucide-react';
import { useState } from 'react';
import CategoryController, {
    index as categoriesIndex,
} from '@/actions/App/Http/Controllers/Catalog/CategoryController';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function CategoriesIndex({
    categories,
}: {
    categories: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.Catalog.CategoryData
    >;
}) {
    const { auth, flash } = usePage().props;
    const canManageCategories = Boolean(auth.can?.manageCategories);

    const [formOpen, setFormOpen] = useState(false);
    const [editingCategory, setEditingCategory] =
        useState<App.Data.Catalog.CategoryData | null>(null);
    const [deletingCategory, setDeletingCategory] =
        useState<App.Data.Catalog.CategoryData | null>(null);
    const [blockedCategory, setBlockedCategory] =
        useState<App.Data.Catalog.CategoryData | null>(null);

    const form = useForm({
        name: '',
        description: '',
        is_active: true,
    });

    function openCreate() {
        setEditingCategory(null);
        form.setData({ name: '', description: '', is_active: true });
        form.clearErrors();
        setFormOpen(true);
    }

    function openEdit(category: App.Data.Catalog.CategoryData) {
        setEditingCategory(category);
        form.setData({
            name: category.name,
            description: category.description ?? '',
            is_active: category.is_active,
        });
        form.clearErrors();
        setFormOpen(true);
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();

        if (editingCategory) {
            form.put(CategoryController.update.url(editingCategory), {
                preserveScroll: true,
                onSuccess: () => setFormOpen(false),
            });

            return;
        }

        form.post(CategoryController.store.url(), {
            preserveScroll: true,
            onSuccess: () => setFormOpen(false),
        });
    }

    function handleDeleteClick(category: App.Data.Catalog.CategoryData) {
        if ((category.products_count ?? 0) > 0) {
            setBlockedCategory(category);

            return;
        }

        setDeletingCategory(category);
    }

    function confirmDelete() {
        if (!deletingCategory) {
            return;
        }

        router.delete(CategoryController.destroy.url(deletingCategory), {
            preserveScroll: true,
            onFinish: () => setDeletingCategory(null),
        });
    }

    return (
        <>
            <Head title="Categorías" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Categorías
                        </h1>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {categories.meta.total} categoría
                            {categories.meta.total !== 1 ? 's' : ''}
                        </p>
                    </div>
                    {canManageCategories && (
                        <Button type="button" onClick={openCreate}>
                            <PlusIcon className="size-4" aria-hidden="true" />
                            Nueva categoría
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
                    aria-label="Listado de categorías"
                    className="saporo-table-scroll rounded-md border"
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-muted/50">
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Nombre
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Descripción
                                </th>
                                <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                    Productos
                                </th>
                                <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                    Estado
                                </th>
                                {canManageCategories && (
                                    <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                        Acciones
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {categories.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={canManageCategories ? 5 : 4}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No hay categorías registradas.
                                    </td>
                                </tr>
                            )}
                            {categories.data.map((category) => (
                                <tr
                                    key={category.id}
                                    className="hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3 font-medium">
                                        {category.name}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {category.description ?? (
                                            <span className="italic">—</span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right text-muted-foreground tabular-nums">
                                        {category.products_count ?? 0}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                category.is_active
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {category.is_active
                                                ? 'Activa'
                                                : 'Inactiva'}
                                        </Badge>
                                    </td>
                                    {canManageCategories && (
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        openEdit(category)
                                                    }
                                                >
                                                    <PencilIcon
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    <span className="sr-only">
                                                        Editar
                                                    </span>
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="text-destructive hover:text-destructive"
                                                    onClick={() =>
                                                        handleDeleteClick(
                                                            category,
                                                        )
                                                    }
                                                >
                                                    <TrashIcon
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    <span className="sr-only">
                                                        Eliminar
                                                    </span>
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {categories.meta.last_page > 1 && (
                    <div className="flex items-center justify-center gap-1">
                        {categories.links.map((link, i) => (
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

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {editingCategory
                                ? 'Editar categoría'
                                : 'Nueva categoría'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingCategory
                                ? `Modificando "${editingCategory.name}"`
                                : 'Agregá una categoría para organizar los productos.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="cat-name">Nombre</Label>
                            <Input
                                id="cat-name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                autoComplete="off"
                                placeholder="Ej: Herramientas eléctricas"
                                required
                                autoFocus
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="cat-description">Descripción</Label>
                            <Input
                                id="cat-description"
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                                placeholder="Opcional"
                            />
                            <InputError message={form.errors.description} />
                        </div>

                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="cat-is-active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', Boolean(checked))
                                }
                            />
                            <Label htmlFor="cat-is-active">
                                Categoría activa
                            </Label>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setFormOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Guardando...'
                                    : editingCategory
                                      ? 'Guardar cambios'
                                      : 'Crear categoría'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deletingCategory !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingCategory(null);
                    }
                }}
                title="Eliminar categoría"
                description={
                    deletingCategory
                        ? `¿Eliminar la categoría "${deletingCategory.name}"? Esta acción no se puede deshacer.`
                        : ''
                }
                confirmLabel="Eliminar"
                onConfirm={confirmDelete}
            />

            <Dialog
                open={blockedCategory !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setBlockedCategory(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>No se puede eliminar</DialogTitle>
                        <DialogDescription>
                            {blockedCategory
                                ? `La categoría "${blockedCategory.name}" tiene ${blockedCategory.products_count ?? 0} producto(s) asociado(s). Reasigná o eliminá esos productos antes de eliminarla.`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            onClick={() => setBlockedCategory(null)}
                        >
                            Entendido
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

CategoriesIndex.layout = {
    breadcrumbs: [{ title: 'Categorías', href: categoriesIndex.url() }],
};

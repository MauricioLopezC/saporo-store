import { Form, Head, Link } from '@inertiajs/react';
import { ArrowUpDownIcon } from 'lucide-react';
import ProductStockController, {
    index as stockIndex,
} from '@/actions/App/Http/Controllers/Inventory/ProductStockController';
import StockMovementController from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function ProductStockEdit({
    stock,
}: {
    stock: App.Data.Inventory.ProductStockData;
}) {
    return (
        <>
            <Head title={`Configurar stock — ${stock.product.name}`} />

            <div className="space-y-6 p-6">
                <Heading
                    title="Configurar stock"
                    description={`${stock.product.name} · ${stock.branch.name}`}
                />

                <Form
                    {...ProductStockController.update.form(stock.id)}
                    className="max-w-lg space-y-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label>Producto</Label>
                                <p className="rounded-md border border-input bg-muted/50 px-3 py-2 text-sm text-muted-foreground">
                                    <span className="font-mono text-xs">
                                        [{stock.product.sku}]
                                    </span>{' '}
                                    {stock.product.name}
                                </p>
                            </div>

                            <div className="grid gap-2">
                                <Label>Sucursal</Label>
                                <p className="rounded-md border border-input bg-muted/50 px-3 py-2 text-sm text-muted-foreground">
                                    {stock.branch.name}
                                </p>
                            </div>

                            <div className="grid gap-2 rounded-md border border-border bg-muted/30 p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <Label className="text-muted-foreground">
                                            Stock actual
                                        </Label>
                                        <p className="mt-1 text-2xl font-semibold tabular-nums">
                                            {stock.stock}
                                        </p>
                                    </div>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        asChild
                                    >
                                        <Link
                                            href={StockMovementController.create.url(
                                                {
                                                    query: {
                                                        product_id:
                                                            stock.product.id,
                                                        branch_id:
                                                            stock.branch.id,
                                                    },
                                                },
                                            )}
                                        >
                                            <ArrowUpDownIcon
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Registrar movimiento
                                        </Link>
                                    </Button>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Para modificar la cantidad, registrá un
                                    movimiento de stock para mantener la
                                    trazabilidad del kárdex.
                                </p>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="min_stock">Stock mínimo</Label>
                                <Input
                                    id="min_stock"
                                    name="min_stock"
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    defaultValue={stock.min_stock}
                                    required
                                />
                                <InputError message={errors.min_stock} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="location">
                                    Ubicación en depósito / góndola
                                </Label>
                                <Input
                                    id="location"
                                    name="location"
                                    type="text"
                                    maxLength={100}
                                    defaultValue={stock.location ?? ''}
                                    placeholder="Ej: Pasillo 2 - Estante B"
                                />
                                <InputError message={errors.location} />
                            </div>

                            <div className="flex gap-3 pt-2">
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Guardando...'
                                        : 'Guardar configuración'}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={stockIndex.url()}>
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

ProductStockEdit.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: stockIndex.url() },
        { title: 'Configurar stock', href: '#' },
    ],
};

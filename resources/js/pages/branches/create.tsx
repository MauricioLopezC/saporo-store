import { Head, Link } from '@inertiajs/react';
import { Form } from '@inertiajs/react';
import BranchController, {
    index as branchesIndex,
} from '@/actions/App/Http/Controllers/Branches/BranchController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function BranchesCreate() {
    return (
        <>
            <Head title="Nueva sucursal" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-6">
                <Heading
                    title="Nueva sucursal"
                    description="Registra una nueva sucursal de la ferretería"
                />

                <Form
                    {...BranchController.store.form()}
                    className="saporo-card space-y-5 p-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nombre</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    autoComplete="off"
                                    placeholder="Ej: Sucursal Centro"
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="sale_prefix">
                                    Prefijo de venta
                                </Label>
                                <Input
                                    id="sale_prefix"
                                    name="sale_prefix"
                                    autoComplete="off"
                                    maxLength={10}
                                    placeholder="Ej: SUC1"
                                />
                                <p className="text-xs text-muted-foreground">
                                    Opcional. Solo letras y números. Si se
                                    omite, se usa VTA.
                                </p>
                                <InputError message={errors.sale_prefix} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="address">Dirección</Label>
                                <Input
                                    id="address"
                                    name="address"
                                    autoComplete="off"
                                    placeholder="Ej: Av. Principal #123"
                                    required
                                />
                                <InputError message={errors.address} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="phone">Teléfono</Label>
                                <Input
                                    id="phone"
                                    name="phone"
                                    placeholder="Opcional"
                                />
                                <InputError message={errors.phone} />
                            </div>

                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="is_active"
                                    name="is_active"
                                    defaultChecked
                                    value="1"
                                />
                                <Label htmlFor="is_active">
                                    Sucursal activa
                                </Label>
                            </div>

                            <div className="flex gap-3 pt-2">
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Guardando...'
                                        : 'Registrar sucursal'}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={branchesIndex.url()}>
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

BranchesCreate.layout = {
    breadcrumbs: [
        { title: 'Sucursales', href: branchesIndex.url() },
        { title: 'Nueva sucursal', href: BranchController.create.url() },
    ],
};

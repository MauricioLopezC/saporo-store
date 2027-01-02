import { Head, Link, useForm } from '@inertiajs/react';
import UserController, {
    index as usersIndex,
} from '@/actions/App/Http/Controllers/Users/UserController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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

export default function UsersEdit({
    user,
    roles,
    branches,
}: {
    user: App.Data.Users.UserData;
    roles: App.Data.Shared.EnumOptionData[];
    branches: App.Data.Shared.OptionData[];
}) {
    const { data, setData, put, processing, errors } = useForm<{
        name: string;
        email: string;
        role: App.Enums.UserRole;
        default_branch_id: number | '';
        password: string;
        password_confirmation: string;
    }>({
        name: user.name,
        email: user.email,
        role: user.role,
        default_branch_id: user.default_branch_id ?? '',
        password: '',
        password_confirmation: '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        put(UserController.update.url(user));
    }

    return (
        <>
            <Head title={`Editar — ${user.name}`} />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-6">
                <Heading
                    title="Editar usuario"
                    description={`Modificando la cuenta de ${user.name}`}
                />

                <form onSubmit={submit} className="saporo-card space-y-5 p-6">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="name">Nombre completo</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                                required
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">Correo electrónico</Label>
                            <Input
                                id="email"
                                type="email"
                                value={data.email}
                                onChange={(e) =>
                                    setData('email', e.target.value)
                                }
                                required
                            />
                            <InputError message={errors.email} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Rol</Label>
                            <Select
                                value={data.role}
                                onValueChange={(v) =>
                                    setData('role', v as App.Enums.UserRole)
                                }
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {roles.map((role) => (
                                        <SelectItem
                                            key={role.value}
                                            value={role.value}
                                        >
                                            {role.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.role} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Sucursal por defecto</Label>
                            <Select
                                value={
                                    data.default_branch_id !== ''
                                        ? String(data.default_branch_id)
                                        : 'none'
                                }
                                onValueChange={(v) =>
                                    setData(
                                        'default_branch_id',
                                        v === 'none' ? '' : Number(v),
                                    )
                                }
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="Sin sucursal por defecto" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Sin sucursal por defecto
                                    </SelectItem>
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
                            <InputError message={errors.default_branch_id} />
                        </div>
                    </div>

                    <div className="space-y-4 rounded-lg border p-4">
                        <p className="text-sm text-muted-foreground">
                            Deja en blanco para mantener la contraseña actual.
                        </p>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    Nueva contraseña
                                </Label>
                                <Input
                                    id="password"
                                    type="password"
                                    value={data.password}
                                    onChange={(e) =>
                                        setData('password', e.target.value)
                                    }
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirmar contraseña
                                </Label>
                                <Input
                                    id="password_confirmation"
                                    type="password"
                                    value={data.password_confirmation}
                                    onChange={(e) =>
                                        setData(
                                            'password_confirmation',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        </div>
                    </div>

                    <div className="flex gap-3 pt-2">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Guardando...' : 'Guardar cambios'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={usersIndex.url()}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

UsersEdit.layout = {
    breadcrumbs: [
        { title: 'Usuarios', href: usersIndex.url() },
        { title: 'Editar usuario', href: '#' },
    ],
};

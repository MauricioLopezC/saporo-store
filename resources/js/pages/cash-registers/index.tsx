import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowDownLeftIcon,
    ArrowUpRightIcon,
    EyeIcon,
    LockIcon,
    PlusIcon,
    UnlockIcon,
} from 'lucide-react';
import { useState } from 'react';
import CashRegisterController, {
    index as cashRegistersIndex,
} from '@/actions/App/Http/Controllers/CashRegister/CashRegisterController';
import SaleController from '@/actions/App/Http/Controllers/Sales/SaleController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

function formatMoney(value: string | number | null | undefined): string {
    const num = Number(value ?? 0);

    return `$${num.toFixed(2)}`;
}

function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString('es', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export default function CashRegistersIndex({
    branches,
    selectedBranchId,
    activeRegister,
    closedRegisters,
    manualMovementTypes,
    paymentMethods,
}: {
    branches: App.Data.Shared.OptionData[];
    selectedBranchId: number | null;
    activeRegister: App.Data.CashRegister.CashRegisterData | null;
    closedRegisters: Spatie.LaravelData.PaginatedDataCollection<
        number,
        App.Data.CashRegister.CashRegisterData
    >;
    manualMovementTypes: App.Data.Shared.EnumOptionData[];
    paymentMethods: App.Data.Shared.EnumOptionData[];
}) {
    const { auth, flash } = usePage().props;
    const canCloseCashRegister = Boolean(auth.can?.closeCashRegister);
    const [movementModalOpen, setMovementModalOpen] = useState(false);
    const [closeModalOpen, setCloseModalOpen] = useState(false);

    const openForm = useForm({
        branch_id: selectedBranchId ?? '',
        opening_amount: 0,
        notes: '',
    });

    const movementForm = useForm({
        type: 'EXPENSE',
        payment_method: 'CASH',
        amount: 0,
        description: '',
    });

    const closeForm = useForm({
        actual_closing_amount: Number(
            activeRegister?.summary?.expected_cash ?? 0,
        ),
        notes: '',
    });

    function handleBranchChange(branchId: string) {
        router.get(
            cashRegistersIndex.url(),
            { branch_id: branchId || undefined },
            { preserveState: false, replace: true },
        );
    }

    function submitOpen(e: React.FormEvent) {
        e.preventDefault();
        openForm.post(CashRegisterController.store.url());
    }

    function submitMovement(e: React.FormEvent) {
        e.preventDefault();

        if (!activeRegister) {
            return;
        }

        movementForm.post(
            CashRegisterController.storeMovement.url(activeRegister),
            {
                onSuccess: () => {
                    setMovementModalOpen(false);
                    movementForm.reset();
                },
            },
        );
    }

    function submitClose(e: React.FormEvent) {
        e.preventDefault();

        if (!activeRegister) {
            return;
        }

        closeForm.post(CashRegisterController.close.url(activeRegister), {
            onSuccess: () => {
                setCloseModalOpen(false);
            },
        });
    }

    const expectedCash = Number(activeRegister?.summary?.expected_cash ?? 0);
    const previewDifference = Number(
        (closeForm.data.actual_closing_amount - expectedCash).toFixed(2),
    );
    const totalOutflows =
        Number(activeRegister?.summary?.total_expenses ?? 0) +
        Number(activeRegister?.summary?.total_withdrawals ?? 0) +
        Number(activeRegister?.summary?.total_refunds ?? 0);

    return (
        <>
            <Head title="Caja diaria" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-heading text-xl font-semibold tracking-tight">
                            Caja diaria
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Apertura, movimientos del turno y arqueo de cierre
                            por sucursal
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Select
                            value={
                                selectedBranchId !== null
                                    ? String(selectedBranchId)
                                    : ''
                            }
                            onValueChange={handleBranchChange}
                        >
                            <SelectTrigger
                                aria-label="Seleccionar sucursal"
                                className="w-48"
                            >
                                <SelectValue placeholder="Seleccioná sucursal" />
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

                        {activeRegister && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setMovementModalOpen(true)}
                                >
                                    <PlusIcon />
                                    Movimiento manual
                                </Button>
                                {canCloseCashRegister && (
                                    <Button
                                        onClick={() => {
                                            closeForm.setData(
                                                'actual_closing_amount',
                                                expectedCash,
                                            );
                                            setCloseModalOpen(true);
                                        }}
                                    >
                                        <LockIcon />
                                        Cerrar caja
                                    </Button>
                                )}
                            </>
                        )}
                    </div>
                </div>

                {(flash as any).success && (
                    <div className="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800/30 dark:bg-green-900/20 dark:text-green-400">
                        {(flash as any).success}
                    </div>
                )}

                {selectedBranchId === null ? (
                    <div className="rounded-md border border-dashed p-8 text-center text-sm text-muted-foreground">
                        No hay sucursales activas configuradas.
                    </div>
                ) : activeRegister ? (
                    <div className="space-y-6">
                        {/* Estado actual */}
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border bg-muted/30 px-4 py-3 text-sm">
                            <div className="flex flex-wrap items-center gap-3">
                                <Badge variant="default">Caja abierta</Badge>
                                <span className="font-medium">
                                    {activeRegister.branch?.name}
                                </span>
                                <span className="text-muted-foreground">
                                    Abierta por{' '}
                                    <strong>
                                        {activeRegister.opened_by?.name ?? '—'}
                                    </strong>{' '}
                                    el{' '}
                                    {formatDateTime(activeRegister.opened_at)}
                                </span>
                            </div>
                            <Button variant="ghost" size="sm" asChild>
                                <Link
                                    href={CashRegisterController.show.url(
                                        activeRegister,
                                    )}
                                >
                                    Ver detalle completo
                                </Link>
                            </Button>
                        </div>

                        {/* KPIs del turno */}
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <KpiCard
                                label="Monto inicial"
                                value={formatMoney(
                                    activeRegister.summary?.opening_amount,
                                )}
                            />
                            <KpiCard
                                label="Efectivo esperado en cajón"
                                value={formatMoney(
                                    activeRegister.summary?.expected_cash,
                                )}
                                highlight
                            />
                            <KpiCard
                                label="Ventas cobradas"
                                value={formatMoney(
                                    activeRegister.summary?.total_sales,
                                )}
                            />
                            <KpiCard
                                label="Egresos, retiros y anulaciones"
                                value={formatMoney(totalOutflows)}
                            />
                        </div>

                        {/* Totales netos de ventas por medio de pago */}
                        {activeRegister.summary && (
                            <div className="rounded-md border p-4">
                                <h2 className="mb-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    Ventas netas por medio de pago
                                </h2>
                                <div className="grid gap-3 sm:grid-cols-5">
                                    {activeRegister.summary.totals_by_method.map(
                                        (method) => (
                                            <div
                                                key={method.payment_method}
                                                className="rounded-md border bg-muted/20 px-3 py-2"
                                            >
                                                <p className="text-xs text-muted-foreground">
                                                    {
                                                        method.payment_method_label
                                                    }
                                                </p>
                                                <p className="text-sm font-semibold tabular-nums">
                                                    {formatMoney(method.total)}
                                                </p>
                                            </div>
                                        ),
                                    )}
                                </div>
                            </div>
                        )}

                        {/* Movimientos del turno */}
                        <div className="rounded-md border">
                            <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                Movimientos del turno (
                                {activeRegister.movements?.length ?? 0})
                            </div>
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                            Hora
                                        </th>
                                        <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                            Tipo
                                        </th>
                                        <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                            Descripción
                                        </th>
                                        <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                            Medio
                                        </th>
                                        <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                            Usuario
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium text-muted-foreground">
                                            Importe
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {(!activeRegister.movements ||
                                        activeRegister.movements.length ===
                                            0) && (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-4 py-8 text-center text-muted-foreground"
                                            >
                                                Aún no hay movimientos en esta
                                                caja.
                                            </td>
                                        </tr>
                                    )}
                                    {(activeRegister.movements ?? []).map(
                                        (movement) => (
                                            <tr key={movement.id}>
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    {formatDateTime(
                                                        movement.created_at,
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge
                                                        variant={
                                                            movement.is_inflow
                                                                ? 'default'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {movement.type_label}
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-3">
                                                    {movement.sale_id ? (
                                                        <Link
                                                            href={SaleController.show.url(
                                                                movement.sale_id,
                                                            )}
                                                            className="underline decoration-muted-foreground/50 underline-offset-4 hover:decoration-foreground"
                                                        >
                                                            {
                                                                movement.description
                                                            }
                                                        </Link>
                                                    ) : (
                                                        movement.description
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge variant="outline">
                                                        {
                                                            movement.payment_method_label
                                                        }
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-3 text-muted-foreground">
                                                    {movement.user?.name ?? '—'}
                                                </td>
                                                <td
                                                    className={`px-4 py-3 text-right font-medium tabular-nums ${
                                                        movement.is_inflow
                                                            ? 'text-green-700 dark:text-green-400'
                                                            : 'text-destructive'
                                                    }`}
                                                >
                                                    <span className="inline-flex items-center gap-1">
                                                        {movement.is_inflow ? (
                                                            <ArrowDownLeftIcon className="h-3.5 w-3.5" />
                                                        ) : (
                                                            <ArrowUpRightIcon className="h-3.5 w-3.5" />
                                                        )}
                                                        {movement.is_inflow
                                                            ? '+'
                                                            : '-'}
                                                        {formatMoney(
                                                            movement.amount,
                                                        )}
                                                    </span>
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                ) : (
                    /* Formulario de apertura de caja */
                    <div className="saporo-card mx-auto w-full max-w-xl p-6">
                        <div className="mb-4 flex items-center gap-2">
                            <UnlockIcon className="h-5 w-5 text-muted-foreground" />
                            <div>
                                <h2 className="text-base font-semibold">
                                    Abrir caja
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    Esta sucursal no tiene una caja abierta.
                                    Debes abrirla para registrar ventas
                                    completadas.
                                </p>
                            </div>
                        </div>

                        <form onSubmit={submitOpen} className="space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="opening_amount">
                                    Efectivo inicial en cajón *
                                </Label>
                                <Input
                                    id="opening_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={openForm.data.opening_amount}
                                    onChange={(e) =>
                                        openForm.setData(
                                            'opening_amount',
                                            parseFloat(e.target.value) || 0,
                                        )
                                    }
                                    required
                                    className="text-right tabular-nums"
                                />
                                <InputError
                                    message={openForm.errors.opening_amount}
                                />
                                <InputError
                                    message={openForm.errors.branch_id}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="open_notes">Notas</Label>
                                <Input
                                    id="open_notes"
                                    value={openForm.data.notes}
                                    onChange={(e) =>
                                        openForm.setData(
                                            'notes',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Opcional (ej. Turno mañana)"
                                />
                                <InputError message={openForm.errors.notes} />
                            </div>

                            <Button
                                type="submit"
                                disabled={openForm.processing}
                            >
                                <UnlockIcon />
                                {openForm.processing
                                    ? 'Abriendo...'
                                    : 'Abrir caja'}
                            </Button>
                        </form>
                    </div>
                )}

                {/* Historial de cajas cerradas */}
                <div className="space-y-3">
                    <h2 className="text-base font-semibold">
                        Historial de cajas cerradas
                    </h2>

                    <div className="rounded-md border">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b bg-muted/50">
                                    <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                        Sucursal
                                    </th>
                                    <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                        Apertura / Cierre
                                    </th>
                                    <th className="px-4 py-3 text-left font-medium text-muted-foreground">
                                        Cerrada por
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                        Esperado
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                        Contado
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                        Diferencia
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium text-muted-foreground">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {closedRegisters.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No hay cajas cerradas registradas.
                                        </td>
                                    </tr>
                                )}
                                {closedRegisters.data.map((register) => {
                                    const diff = Number(
                                        register.difference ?? 0,
                                    );

                                    return (
                                        <tr
                                            key={register.id}
                                            className="hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {register.branch?.name ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                <div>
                                                    {formatDateTime(
                                                        register.opened_at,
                                                    )}
                                                </div>
                                                <div>
                                                    {formatDateTime(
                                                        register.closed_at,
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {register.closed_by?.name ??
                                                    '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                {formatMoney(
                                                    register.expected_closing_amount,
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right font-medium tabular-nums">
                                                {formatMoney(
                                                    register.actual_closing_amount,
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Badge
                                                    variant={
                                                        diff === 0
                                                            ? 'default'
                                                            : diff > 0
                                                              ? 'secondary'
                                                              : 'destructive'
                                                    }
                                                    className="tabular-nums"
                                                >
                                                    {diff > 0 ? '+' : ''}
                                                    {formatMoney(diff)}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    asChild
                                                >
                                                    <Link
                                                        href={CashRegisterController.show.url(
                                                            register,
                                                        )}
                                                    >
                                                        <EyeIcon />
                                                        <span className="sr-only">
                                                            Ver detalle
                                                        </span>
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    {closedRegisters.meta.last_page > 1 && (
                        <div className="flex items-center justify-center gap-1">
                            {closedRegisters.links.map((link, i) => (
                                <Button
                                    key={i}
                                    variant={
                                        link.active ? 'default' : 'outline'
                                    }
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
            </div>

            {/* Modal de movimiento manual */}
            <Dialog
                open={movementModalOpen}
                onOpenChange={setMovementModalOpen}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Registrar movimiento manual</DialogTitle>
                        <DialogDescription>
                            Registra un ingreso, gasto menor o retiro de caja.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitMovement} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="movement_type">Tipo *</Label>
                                <Select
                                    value={movementForm.data.type}
                                    onValueChange={(value) =>
                                        movementForm.setData('type', value)
                                    }
                                >
                                    <SelectTrigger
                                        id="movement_type"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {manualMovementTypes.map((t) => (
                                            <SelectItem
                                                key={t.value}
                                                value={t.value}
                                            >
                                                {t.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={movementForm.errors.type}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="movement_method">Medio *</Label>
                                <Select
                                    value={movementForm.data.payment_method}
                                    onValueChange={(value) =>
                                        movementForm.setData(
                                            'payment_method',
                                            value,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        id="movement_method"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {paymentMethods.map((m) => (
                                            <SelectItem
                                                key={m.value}
                                                value={m.value}
                                            >
                                                {m.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={movementForm.errors.payment_method}
                                />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="movement_amount">Importe *</Label>
                            <Input
                                id="movement_amount"
                                type="number"
                                min="0.01"
                                step="0.01"
                                value={movementForm.data.amount}
                                onChange={(e) =>
                                    movementForm.setData(
                                        'amount',
                                        parseFloat(e.target.value) || 0,
                                    )
                                }
                                required
                                className="text-right tabular-nums"
                            />
                            <InputError message={movementForm.errors.amount} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="movement_description">
                                Descripción *
                            </Label>
                            <Input
                                id="movement_description"
                                value={movementForm.data.description}
                                onChange={(e) =>
                                    movementForm.setData(
                                        'description',
                                        e.target.value,
                                    )
                                }
                                placeholder="Ej. Pago de flete, compra de bolsas, retiro a banco"
                                required
                            />
                            <InputError
                                message={movementForm.errors.description}
                            />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setMovementModalOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={movementForm.processing}
                            >
                                {movementForm.processing
                                    ? 'Guardando...'
                                    : 'Guardar movimiento'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal de cierre y arqueo */}
            {canCloseCashRegister && (
                <Dialog open={closeModalOpen} onOpenChange={setCloseModalOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Cierre y arqueo de caja</DialogTitle>
                            <DialogDescription>
                                Ingresa el efectivo real contado en cajón para
                                calcular la diferencia y cerrar el turno.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={submitClose} className="space-y-4">
                            <div className="rounded-md border bg-muted/30 p-3 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">
                                        Efectivo esperado en cajón
                                    </span>
                                    <span className="font-semibold tabular-nums">
                                        {formatMoney(expectedCash)}
                                    </span>
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="actual_closing_amount">
                                    Efectivo contado real *
                                </Label>
                                <Input
                                    id="actual_closing_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={closeForm.data.actual_closing_amount}
                                    onChange={(e) =>
                                        closeForm.setData(
                                            'actual_closing_amount',
                                            parseFloat(e.target.value) || 0,
                                        )
                                    }
                                    required
                                    className="text-right tabular-nums"
                                />
                                <InputError
                                    message={
                                        closeForm.errors.actual_closing_amount
                                    }
                                />
                            </div>

                            <div className="flex items-center justify-between rounded-md border px-3 py-2 text-sm">
                                <span className="text-muted-foreground">
                                    Diferencia estimada
                                </span>
                                <Badge
                                    variant={
                                        previewDifference === 0
                                            ? 'default'
                                            : previewDifference > 0
                                              ? 'secondary'
                                              : 'destructive'
                                    }
                                    className="tabular-nums"
                                >
                                    {previewDifference === 0
                                        ? 'Exacto ($0.00)'
                                        : previewDifference > 0
                                          ? `Sobrante +${formatMoney(previewDifference)}`
                                          : `Faltante ${formatMoney(previewDifference)}`}
                                </Badge>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="close_notes">
                                    Notas de cierre
                                </Label>
                                <Input
                                    id="close_notes"
                                    value={closeForm.data.notes}
                                    onChange={(e) =>
                                        closeForm.setData(
                                            'notes',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Opcional"
                                />
                                <InputError message={closeForm.errors.notes} />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setCloseModalOpen(false)}
                                >
                                    Cancelar
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={closeForm.processing}
                                >
                                    <LockIcon />
                                    {closeForm.processing
                                        ? 'Cerrando...'
                                        : 'Confirmar cierre'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

function KpiCard({
    label,
    value,
    highlight = false,
}: {
    label: string;
    value: string;
    highlight?: boolean;
}) {
    return (
        <div
            className={`rounded-md border p-4 ${highlight ? 'border-primary/40 bg-primary/5' : ''}`}
        >
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 text-xl font-semibold tabular-nums">{value}</p>
        </div>
    );
}

CashRegistersIndex.layout = {
    breadcrumbs: [{ title: 'Caja diaria', href: cashRegistersIndex.url() }],
};

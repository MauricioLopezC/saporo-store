import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowDownLeftIcon,
    ArrowLeftIcon,
    ArrowUpRightIcon,
} from 'lucide-react';
import { index as cashRegistersIndex } from '@/actions/App/Http/Controllers/CashRegister/CashRegisterController';
import SaleController from '@/actions/App/Http/Controllers/Sales/SaleController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

function formatMoney(value: string | number | null | undefined): string {
    return `$${Number(value ?? 0).toFixed(2)}`;
}

function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString('es', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export default function CashRegistersShow({
    cashRegister,
}: {
    cashRegister: App.Data.CashRegister.CashRegisterData;
}) {
    const { flash } = usePage().props;
    const movements = cashRegister.movements ?? [];
    const diff =
        cashRegister.difference !== null
            ? Number(cashRegister.difference)
            : null;

    return (
        <>
            <Head title={`Caja #${cashRegister.id}`} />

            <div className="mx-auto w-full max-w-5xl space-y-6 p-6">
                <div className="flex items-start justify-between">
                    <div className="flex items-center gap-3">
                        <Button variant="ghost" size="icon" asChild>
                            <Link
                                href={cashRegistersIndex.url({
                                    query: cashRegister.branch
                                        ? { branch_id: cashRegister.branch.id }
                                        : undefined,
                                })}
                            >
                                <ArrowLeftIcon />
                                <span className="sr-only">Volver</span>
                            </Link>
                        </Button>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="text-xl font-semibold tracking-tight">
                                    Caja #{cashRegister.id} —{' '}
                                    {cashRegister.branch?.name ?? '—'}
                                </h1>
                                <Badge
                                    variant={
                                        cashRegister.status === 'OPEN'
                                            ? 'default'
                                            : 'secondary'
                                    }
                                >
                                    {cashRegister.status_label}
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Abierta:{' '}
                                {formatDateTime(cashRegister.opened_at)}
                                {cashRegister.closed_at &&
                                    ` · Cerrada: ${formatDateTime(cashRegister.closed_at)}`}
                            </p>
                        </div>
                    </div>
                </div>

                {(flash as { success?: string }).success && (
                    <div className="rounded-md border border-border bg-muted/40 px-4 py-3 text-sm text-foreground">
                        {(flash as { success?: string }).success}
                    </div>
                )}

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="divide-y rounded-md border">
                        <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Información del turno
                        </div>
                        <Row
                            label="Sucursal"
                            value={cashRegister.branch?.name ?? '—'}
                        />
                        <Row
                            label="Abierta por"
                            value={cashRegister.opened_by?.name ?? '—'}
                        />
                        <Row
                            label="Cerrada por"
                            value={cashRegister.closed_by?.name ?? '—'}
                        />
                        {cashRegister.notes && (
                            <Row label="Notas" value={cashRegister.notes} />
                        )}
                    </div>

                    <div className="divide-y rounded-md border">
                        <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Arqueo de efectivo
                        </div>
                        <Row
                            label="Monto inicial"
                            value={formatMoney(cashRegister.opening_amount)}
                        />
                        <Row
                            label="Esperado en cajón"
                            value={formatMoney(
                                cashRegister.expected_closing_amount ??
                                    cashRegister.summary?.expected_cash,
                            )}
                        />
                        {cashRegister.actual_closing_amount !== null && (
                            <Row
                                label="Efectivo contado"
                                value={formatMoney(
                                    cashRegister.actual_closing_amount,
                                )}
                            />
                        )}
                        {diff !== null && (
                            <div className="flex items-center justify-between gap-4 px-4 py-3">
                                <span className="text-sm font-medium text-muted-foreground">
                                    Diferencia
                                </span>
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
                            </div>
                        )}
                    </div>
                </div>

                {cashRegister.summary && (
                    <div className="rounded-md border p-4">
                        <h2 className="mb-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Ventas netas por medio de pago
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-5">
                            {cashRegister.summary.totals_by_method.map(
                                (method) => (
                                    <div
                                        key={method.payment_method}
                                        className="rounded-md border bg-muted/20 px-3 py-2"
                                    >
                                        <p className="text-xs text-muted-foreground">
                                            {method.payment_method_label}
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

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Movimientos de caja"
                    className="saporo-table-scroll rounded-md border"
                >
                    <div className="bg-muted/50 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        Movimientos ({movements.length})
                    </div>
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b">
                                <th className="px-4 py-2 text-left font-medium text-muted-foreground">
                                    Fecha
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
                            {movements.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        Sin movimientos registrados en este
                                        turno.
                                    </td>
                                </tr>
                            )}
                            {movements.map((movement) => (
                                <tr key={movement.id}>
                                    <td className="px-4 py-3 text-xs text-muted-foreground">
                                        {formatDateTime(movement.created_at)}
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
                                                {movement.description}
                                            </Link>
                                        ) : (
                                            movement.description
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge variant="outline">
                                            {movement.payment_method_label}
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
                                            {movement.is_inflow ? '+' : '-'}
                                            {formatMoney(movement.amount)}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-baseline justify-between gap-4 px-4 py-3">
            <span className="text-sm text-muted-foreground">{label}</span>
            <span className="text-sm font-medium tabular-nums">{value}</span>
        </div>
    );
}

CashRegistersShow.layout = {
    breadcrumbs: [
        { title: 'Caja diaria', href: cashRegistersIndex.url() },
        { title: 'Detalle de caja', href: '#' },
    ],
};

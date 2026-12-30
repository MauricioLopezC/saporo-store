import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    Package,
    Plus,
    Receipt,
    ShoppingCart,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Pie,
    PieChart,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { index as cashRegistersIndex } from '@/actions/App/Http/Controllers/CashRegister/CashRegisterController';
import { index as productStockIndex } from '@/actions/App/Http/Controllers/Inventory/ProductStockController';
import { index as stockMovementsIndex } from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
import PurchaseController from '@/actions/App/Http/Controllers/Purchases/PurchaseController';
import SaleController from '@/actions/App/Http/Controllers/Sales/SaleController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { ChartContainer, ChartTooltipContent } from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { dashboard } from '@/routes';

const CATEGORY_COLORS = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
];

function formatPeso(value: number): string {
    return `$${Number(value).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

const statusVariants: Record<
    string,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    COMPLETED: 'default',
    PENDING: 'secondary',
    CANCELLED: 'destructive',
};

const ventasDiaConfig = {
    total: { label: 'Ventas', color: 'var(--chart-1)' },
} satisfies ChartConfig;

const topProductosConfig = {
    total_vendido: { label: 'Cantidad vendida', color: 'var(--chart-2)' },
} satisfies ChartConfig;

export default function Dashboard({
    kpis,
    ventas_por_dia,
    top_productos,
    ventas_por_categoria,
    ultimas_ventas,
    alertas_stock,
}: App.Data.Dashboard.DashboardMetricsData) {
    const { auth } = usePage().props;
    const canManagePurchases = Boolean(auth.can?.managePurchases);
    const totalCategoria = ventas_por_categoria.reduce(
        (sum, c) => sum + c.total,
        0,
    );

    return (
        <>
            <Head title="Dashboard" />

            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Dashboard
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Resumen operativo y comercial de Saporo Tienda
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href={cashRegistersIndex.url()}>
                                <Wallet aria-hidden="true" />
                                Caja diaria
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={SaleController.create.url()}>
                                <Plus aria-hidden="true" />
                                Nueva venta
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* KPI Cards */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="saporo-card-interactive relative overflow-hidden">
                        <CardHeader className="flex flex-row items-center justify-between pb-1">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Ventas hoy
                            </CardTitle>
                            <div className="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                <TrendingUp
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tracking-tight tabular-nums">
                                {formatPeso(kpis.ventas_hoy)}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Ventas completadas hoy
                            </p>
                        </CardContent>
                    </Card>

                    <Card className="saporo-card-interactive relative overflow-hidden">
                        <CardHeader className="flex flex-row items-center justify-between pb-1">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Ventas del mes
                            </CardTitle>
                            <div className="flex size-8 items-center justify-center rounded-lg bg-emerald-500/12 text-emerald-700 dark:text-emerald-400">
                                <ShoppingCart
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tracking-tight tabular-nums">
                                {formatPeso(kpis.ventas_mes)}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Mes corriente
                            </p>
                        </CardContent>
                    </Card>

                    <Card className="saporo-card-interactive relative overflow-hidden">
                        <CardHeader className="flex flex-row items-center justify-between pb-1">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Ticket promedio
                            </CardTitle>
                            <div className="flex size-8 items-center justify-center rounded-lg bg-secondary text-secondary-foreground">
                                <Receipt
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tracking-tight tabular-nums">
                                {formatPeso(kpis.ticket_promedio)}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Por venta este mes
                            </p>
                        </CardContent>
                    </Card>

                    <Card
                        className={`saporo-card-interactive relative overflow-hidden ${kpis.stock_bajo_count > 0 ? 'ring-destructive/30' : ''}`}
                    >
                        <CardHeader className="flex flex-row items-center justify-between pb-1">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Stock bajo
                            </CardTitle>
                            <div
                                className={`flex size-8 items-center justify-center rounded-lg ${
                                    kpis.stock_bajo_count > 0
                                        ? 'bg-destructive/12 text-destructive'
                                        : 'bg-secondary text-muted-foreground'
                                }`}
                            >
                                <AlertTriangle
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div
                                className={`text-2xl font-bold tracking-tight tabular-nums ${kpis.stock_bajo_count > 0 ? 'text-destructive' : ''}`}
                            >
                                {kpis.stock_bajo_count}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {kpis.stock_bajo_count > 0 ? (
                                    <Link
                                        href={productStockIndex.url({
                                            query: { low_stock: '1' },
                                        })}
                                        className="inline-flex items-center gap-0.5 font-medium text-destructive underline underline-offset-2"
                                    >
                                        Ver productos afectados
                                        <ArrowUpRight
                                            aria-hidden="true"
                                            className="size-3"
                                        />
                                    </Link>
                                ) : (
                                    'Todos en nivel correcto'
                                )}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Gráficos: barras por día + dona por categoría */}
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">
                                Ventas últimos 30 días
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Evolución diaria de ingresos
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {ventas_por_dia.length === 0 ? (
                                <div className="flex h-48 items-center justify-center text-sm text-muted-foreground">
                                    Sin ventas en los últimos 30 días
                                </div>
                            ) : (
                                <ChartContainer
                                    config={ventasDiaConfig}
                                    className="h-52 w-full"
                                >
                                    <BarChart
                                        data={ventas_por_dia}
                                        margin={{
                                            top: 4,
                                            right: 4,
                                            left: 0,
                                            bottom: 0,
                                        }}
                                    >
                                        <CartesianGrid
                                            vertical={false}
                                            strokeDasharray="3 3"
                                        />
                                        <XAxis
                                            dataKey="fecha"
                                            tickLine={false}
                                            axisLine={false}
                                            tickFormatter={(v: string) => {
                                                const [, m, d] = v.split('-');

                                                return `${d}/${m}`;
                                            }}
                                            interval="preserveStartEnd"
                                            tick={{ fontSize: 11 }}
                                        />
                                        <YAxis
                                            tickLine={false}
                                            axisLine={false}
                                            tickFormatter={(v: number) =>
                                                `$${(v / 1000).toFixed(0)}k`
                                            }
                                            tick={{ fontSize: 11 }}
                                            width={42}
                                        />
                                        <Tooltip
                                            content={
                                                <ChartTooltipContent
                                                    formatter={(value) => [
                                                        formatPeso(
                                                            value as number,
                                                        ),
                                                        'Ventas',
                                                    ]}
                                                    labelFormatter={(label) => {
                                                        const [y, m, d] = (
                                                            label as string
                                                        ).split('-');

                                                        return `${d}/${m}/${y}`;
                                                    }}
                                                />
                                            }
                                        />
                                        <Bar
                                            dataKey="total"
                                            fill="var(--color-total)"
                                            radius={[4, 4, 0, 0]}
                                        />
                                    </BarChart>
                                </ChartContainer>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">
                                Ventas por categoría
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Participación del mes actual
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {ventas_por_categoria.length === 0 ? (
                                <div className="flex h-48 items-center justify-center text-sm text-muted-foreground">
                                    Sin ventas este mes
                                </div>
                            ) : (
                                <div className="flex flex-col items-center gap-6 sm:flex-row">
                                    <ChartContainer
                                        config={{}}
                                        className="h-48 w-48 shrink-0"
                                    >
                                        <PieChart>
                                            <Pie
                                                data={ventas_por_categoria}
                                                dataKey="total"
                                                nameKey="name"
                                                innerRadius={52}
                                                outerRadius={80}
                                                paddingAngle={2}
                                            >
                                                {ventas_por_categoria.map(
                                                    (_, i) => (
                                                        <Cell
                                                            key={i}
                                                            fill={
                                                                CATEGORY_COLORS[
                                                                    i %
                                                                        CATEGORY_COLORS.length
                                                                ]
                                                            }
                                                        />
                                                    ),
                                                )}
                                            </Pie>
                                            <Tooltip
                                                formatter={(value, name) => [
                                                    formatPeso(value as number),
                                                    name,
                                                ]}
                                            />
                                        </PieChart>
                                    </ChartContainer>
                                    <ul className="w-full flex-1 space-y-2.5 text-sm">
                                        {ventas_por_categoria.map((cat, i) => (
                                            <li
                                                key={cat.name}
                                                className="flex items-center justify-between gap-2"
                                            >
                                                <div className="flex min-w-0 items-center gap-2">
                                                    <span
                                                        aria-hidden="true"
                                                        className="size-2.5 shrink-0 rounded-full"
                                                        style={{
                                                            backgroundColor:
                                                                CATEGORY_COLORS[
                                                                    i %
                                                                        CATEGORY_COLORS.length
                                                                ],
                                                        }}
                                                    />
                                                    <span className="truncate text-muted-foreground">
                                                        {cat.name}
                                                    </span>
                                                </div>
                                                <span className="shrink-0 font-semibold tabular-nums">
                                                    {totalCategoria > 0
                                                        ? Math.round(
                                                              (cat.total /
                                                                  totalCategoria) *
                                                                  100,
                                                          )
                                                        : 0}
                                                    %
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Top 5 productos */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-sm font-semibold">
                            Top 5 productos más vendidos
                        </CardTitle>
                        <CardDescription className="text-xs">
                            Unidades vendidas durante el mes actual
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {top_productos.length === 0 ? (
                            <div className="flex h-32 items-center justify-center text-sm text-muted-foreground">
                                Sin ventas este mes
                            </div>
                        ) : (
                            <ChartContainer
                                config={topProductosConfig}
                                className="h-48 w-full"
                            >
                                <BarChart
                                    data={top_productos}
                                    layout="vertical"
                                    margin={{
                                        top: 0,
                                        right: 16,
                                        left: 8,
                                        bottom: 0,
                                    }}
                                >
                                    <CartesianGrid
                                        horizontal={false}
                                        strokeDasharray="3 3"
                                    />
                                    <XAxis
                                        type="number"
                                        tickLine={false}
                                        axisLine={false}
                                        tick={{ fontSize: 11 }}
                                    />
                                    <YAxis
                                        type="category"
                                        dataKey="name"
                                        tickLine={false}
                                        axisLine={false}
                                        width={160}
                                        tick={{ fontSize: 11 }}
                                        tickFormatter={(v: string) =>
                                            v.length > 22
                                                ? v.slice(0, 22) + '…'
                                                : v
                                        }
                                    />
                                    <Tooltip
                                        content={
                                            <ChartTooltipContent
                                                formatter={(value) => [
                                                    `${value} uds.`,
                                                    'Cantidad',
                                                ]}
                                            />
                                        }
                                    />
                                    <Bar
                                        dataKey="total_vendido"
                                        fill="var(--color-total_vendido)"
                                        radius={[0, 4, 4, 0]}
                                    />
                                </BarChart>
                            </ChartContainer>
                        )}
                    </CardContent>
                </Card>

                {/* Tablas: últimas ventas + alertas de stock */}
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-sm font-semibold">
                                Últimas ventas
                            </CardTitle>
                            <Link
                                href={SaleController.index.url()}
                                className="inline-flex items-center gap-0.5 text-xs font-medium text-primary hover:underline"
                            >
                                Ver todas
                                <ArrowUpRight
                                    aria-hidden="true"
                                    className="size-3"
                                />
                            </Link>
                        </CardHeader>
                        <CardContent className="p-0">
                            {ultimas_ventas.length === 0 ? (
                                <div className="px-6 py-8 text-center text-sm text-muted-foreground">
                                    Sin ventas registradas
                                </div>
                            ) : (
                                <div
                                    tabIndex={0}
                                    role="region"
                                    aria-label="Últimas ventas"
                                    className="saporo-table-scroll"
                                >
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-y bg-muted/60">
                                                <th className="px-4 py-2.5 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    N° venta
                                                </th>
                                                <th className="px-4 py-2.5 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    Cliente
                                                </th>
                                                <th className="px-4 py-2.5 text-right text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    Total
                                                </th>
                                                <th className="px-4 py-2.5 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    Estado
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {ultimas_ventas.map((venta) => (
                                                <tr
                                                    key={venta.id}
                                                    className="transition-colors hover:bg-muted/40"
                                                >
                                                    <td className="px-4 py-2.5 whitespace-nowrap">
                                                        <Link
                                                            href={SaleController.show.url(
                                                                venta.id,
                                                            )}
                                                            className="font-mono text-xs font-semibold text-primary hover:underline"
                                                        >
                                                            {venta.sale_number}
                                                        </Link>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-muted-foreground">
                                                        {venta.customer}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums">
                                                        {formatPeso(
                                                            venta.total,
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2.5">
                                                        <Badge
                                                            variant={
                                                                statusVariants[
                                                                    venta.status
                                                                ] ?? 'outline'
                                                            }
                                                            className="text-xs"
                                                        >
                                                            {venta.status_label}
                                                        </Badge>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between gap-2">
                            <CardTitle className="text-sm font-semibold">
                                Alertas de stock bajo
                            </CardTitle>
                            <div className="flex flex-wrap items-center gap-3">
                                {canManagePurchases &&
                                    alertas_stock.length > 0 && (
                                        <Link
                                            href={PurchaseController.create.url(
                                                {
                                                    query: {
                                                        from_low_stock: '1',
                                                    },
                                                },
                                            )}
                                            className="text-xs font-medium text-primary underline underline-offset-2"
                                        >
                                            Reponer con compra
                                        </Link>
                                    )}
                                <Link
                                    href={stockMovementsIndex.url()}
                                    className="text-xs text-muted-foreground underline underline-offset-2 hover:text-foreground"
                                >
                                    Registrar movimiento
                                </Link>
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                            {alertas_stock.length === 0 ? (
                                <div className="px-6 py-8 text-center text-sm text-muted-foreground">
                                    <Package
                                        aria-hidden="true"
                                        className="mx-auto mb-2 size-6 text-muted-foreground/50"
                                    />
                                    Todos los productos en nivel correcto
                                </div>
                            ) : (
                                <div
                                    tabIndex={0}
                                    role="region"
                                    aria-label="Alertas de stock bajo"
                                    className="saporo-table-scroll"
                                >
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-y bg-muted/60">
                                                <th className="px-4 py-2.5 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    Producto
                                                </th>
                                                <th className="px-4 py-2.5 text-right text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    Stock
                                                </th>
                                                <th className="px-4 py-2.5 text-right text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    Mínimo
                                                </th>
                                                <th className="px-4 py-2.5">
                                                    <span className="sr-only">
                                                        Acciones
                                                    </span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {alertas_stock.map((alerta) => (
                                                <tr
                                                    key={`${alerta.branch_id}-${alerta.product_id}`}
                                                    className="transition-colors hover:bg-muted/40"
                                                >
                                                    <td className="px-4 py-2.5">
                                                        <div className="font-medium">
                                                            {alerta.name}
                                                        </div>
                                                        <div className="font-mono text-xs text-muted-foreground">
                                                            {alerta.sku} ·{' '}
                                                            {alerta.branch}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right font-semibold text-destructive tabular-nums">
                                                        {alerta.stock}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right text-muted-foreground tabular-nums">
                                                        {alerta.min_stock}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right">
                                                        <div className="flex items-center justify-end gap-2">
                                                            {alerta.stock ===
                                                                0 && (
                                                                <Badge
                                                                    variant="destructive"
                                                                    className="text-xs"
                                                                >
                                                                    Crítico
                                                                </Badge>
                                                            )}
                                                            {canManagePurchases && (
                                                                <Link
                                                                    href={PurchaseController.create.url(
                                                                        {
                                                                            query: {
                                                                                from_low_stock:
                                                                                    '1',
                                                                                branch_id:
                                                                                    alerta.branch_id,
                                                                                ...(alerta.supplier_id
                                                                                    ? {
                                                                                          supplier_id:
                                                                                              alerta.supplier_id,
                                                                                      }
                                                                                    : {
                                                                                          product_id:
                                                                                              alerta.product_id,
                                                                                      }),
                                                                            },
                                                                        },
                                                                    )}
                                                                    className="text-xs font-medium text-primary hover:underline"
                                                                >
                                                                    Reponer
                                                                </Link>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};

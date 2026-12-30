import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Building2,
    Info,
    Package,
    ShoppingCart,
    Wallet,
} from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';

const highlights = [
    { icon: ShoppingCart, label: 'Ventas rápidas' },
    { icon: Wallet, label: 'Caja diaria' },
    { icon: Package, label: 'Control de stock' },
    { icon: Building2, label: 'Multi-sucursal' },
];

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Saporo Tienda" />
            <div className="saporo-ambient-bg relative flex min-h-svh flex-col items-center justify-center bg-background p-6 text-foreground">
                <main className="w-full max-w-xl">
                    <div className="saporo-card rounded-2xl border border-border/80 bg-card/95 p-8 text-center backdrop-blur-sm sm:p-10">
                        <div className="mx-auto mb-5 flex flex-col items-center gap-3">
                            <div className="saporo-brand-mark flex size-14 items-center justify-center rounded-2xl text-primary-foreground">
                                <AppLogoIcon
                                    aria-hidden="true"
                                    className="size-7 fill-current"
                                />
                            </div>
                            <span className="inline-flex items-center rounded-full border border-primary/20 bg-primary/8 px-3 py-1 text-xs font-medium text-primary">
                                Gestión comercial integral
                            </span>
                        </div>

                        <h1 className="font-heading text-[clamp(2rem,1.4rem+2.5vw,3rem)] font-bold tracking-tight text-foreground">
                            Saporo Tienda
                        </h1>
                        <p className="mx-auto mt-3 max-w-md text-base text-muted-foreground">
                            Sistema de gestión de inventario, ventas, compras y
                            caja diaria diseñado para operar con claridad.
                        </p>

                        <ul
                            aria-label="Módulos principales"
                            className="mt-6 flex flex-wrap items-center justify-center gap-2"
                        >
                            {highlights.map(({ icon: Icon, label }) => (
                                <li
                                    key={label}
                                    className="inline-flex items-center gap-1.5 rounded-full border border-border/80 bg-muted/60 px-3 py-1 text-xs font-medium text-muted-foreground"
                                >
                                    <Icon
                                        aria-hidden="true"
                                        className="size-3.5 text-primary"
                                    />
                                    <span>{label}</span>
                                </li>
                            ))}
                        </ul>

                        <div className="mt-8 flex justify-center">
                            {auth.user ? (
                                <Button size="lg" asChild className="px-6">
                                    <Link href={dashboard()}>
                                        Ir al Dashboard
                                        <ArrowRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            ) : (
                                <Button size="lg" asChild className="px-6">
                                    <Link href={login()}>
                                        Iniciar sesión
                                        <ArrowRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            )}
                        </div>

                        <div
                            role="note"
                            className="mt-8 flex items-start gap-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3.5 text-left text-sm text-amber-950 dark:text-amber-200"
                        >
                            <Info
                                aria-hidden="true"
                                className="mt-0.5 size-4 shrink-0 text-amber-700 dark:text-amber-300"
                            />
                            <div>
                                <p className="font-semibold">
                                    Entorno de demostración
                                </p>
                                <p className="mt-0.5 text-xs leading-relaxed text-amber-900/90 dark:text-amber-200/85">
                                    Este sitio es una aplicación de
                                    demostración. No representa una tienda real
                                    ni procesa transacciones reales.
                                </p>
                            </div>
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}

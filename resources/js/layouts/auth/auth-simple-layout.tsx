import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="saporo-ambient-bg flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10">
            <div className="w-full max-w-sm">
                <div className="saporo-card flex flex-col gap-6 rounded-2xl border border-border/80 bg-card/95 p-7 backdrop-blur-sm sm:p-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link
                            href={home()}
                            className="group flex flex-col items-center gap-2 font-medium"
                        >
                            <div className="saporo-brand-mark flex size-11 items-center justify-center rounded-xl text-primary-foreground transition-transform group-hover:scale-[1.03]">
                                <AppLogoIcon
                                    aria-hidden="true"
                                    className="size-6 fill-current"
                                />
                            </div>
                            <span className="font-heading text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                Saporo Tienda
                            </span>
                            <span className="sr-only">{title}</span>
                        </Link>

                        <div className="space-y-1.5 text-center">
                            <h1 className="font-heading text-xl font-semibold tracking-tight">
                                {title}
                            </h1>
                            <p className="text-center text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}

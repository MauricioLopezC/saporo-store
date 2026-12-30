import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="saporo-brand-mark flex aspect-square size-8 shrink-0 items-center justify-center rounded-lg text-sidebar-primary-foreground">
                <AppLogoIcon
                    aria-hidden="true"
                    className="size-4.5 fill-current"
                />
            </div>
            <div className="ml-1.5 grid flex-1 text-left leading-tight">
                <span className="truncate font-heading text-sm font-semibold tracking-tight text-sidebar-foreground">
                    Saporo Tienda
                </span>
                <span className="truncate text-[11px] font-medium text-muted-foreground">
                    Gestión comercial
                </span>
            </div>
        </>
    );
}

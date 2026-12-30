import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavGroup, NavItem } from '@/types';

function renderItems(
    items: NavItem[],
    isCurrentUrl: ReturnType<typeof useCurrentUrl>['isCurrentUrl'],
) {
    return (
        <SidebarMenu>
            {items.map((item) => {
                const active = isCurrentUrl(item.href);

                return (
                    <SidebarMenuItem key={item.title}>
                        <SidebarMenuButton
                            asChild
                            isActive={active}
                            tooltip={{ children: item.title }}
                            className="relative transition-colors data-[active=true]:bg-sidebar-accent data-[active=true]:font-medium data-[active=true]:text-sidebar-accent-foreground data-[active=true]:before:absolute data-[active=true]:before:inset-y-1.5 data-[active=true]:before:left-0 data-[active=true]:before:w-0.5 data-[active=true]:before:rounded-full data-[active=true]:before:bg-sidebar-primary"
                        >
                            <Link href={item.href} prefetch>
                                {item.icon && (
                                    <item.icon
                                        aria-hidden="true"
                                        className={
                                            active
                                                ? 'text-sidebar-primary'
                                                : 'text-muted-foreground'
                                        }
                                    />
                                )}
                                <span>{item.title}</span>
                                {item.badge != null && item.badge > 0 && (
                                    <span
                                        aria-label={`${item.badge} alertas`}
                                        className="ml-auto inline-flex min-h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1.5 text-[10px] font-semibold text-destructive-foreground tabular-nums"
                                    >
                                        {item.badge > 99 ? '99+' : item.badge}
                                    </span>
                                )}
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                );
            })}
        </SidebarMenu>
    );
}

export function NavMain({
    items = [],
    groups,
}: {
    items?: NavItem[];
    groups?: NavGroup[];
}) {
    const { isCurrentUrl } = useCurrentUrl();

    if (groups && groups.length > 0) {
        return (
            <>
                {groups
                    .filter((group) => group.items.length > 0)
                    .map((group) => (
                        <SidebarGroup key={group.label} className="px-2 py-1">
                            <SidebarGroupLabel className="text-[11px] font-semibold tracking-wider text-muted-foreground/80 uppercase">
                                {group.label}
                            </SidebarGroupLabel>
                            {renderItems(group.items, isCurrentUrl)}
                        </SidebarGroup>
                    ))}
            </>
        );
    }

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>Navegación</SidebarGroupLabel>
            {renderItems(items, isCurrentUrl)}
        </SidebarGroup>
    );
}

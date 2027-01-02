import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Building2,
    ClipboardList,
    LayoutGrid,
    Package,
    ShieldCheck,
    ShoppingCart,
    Tag,
    Truck,
    TrendingUp,
    Users,
    Wallet,
    Warehouse,
} from 'lucide-react';
import { index as branchesIndex } from '@/actions/App/Http/Controllers/Branches/BranchController';
import { index as cashRegistersIndex } from '@/actions/App/Http/Controllers/CashRegister/CashRegisterController';
import { index as categoriesIndex } from '@/actions/App/Http/Controllers/Catalog/CategoryController';
import { index as productsIndex } from '@/actions/App/Http/Controllers/Catalog/ProductController';
import { index as customersIndex } from '@/actions/App/Http/Controllers/Customers/CustomerController';
import { index as productStockIndex } from '@/actions/App/Http/Controllers/Inventory/ProductStockController';
import { index as stockMovementsIndex } from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
import { index as stockTransfersIndex } from '@/actions/App/Http/Controllers/Inventory/StockTransferController';
import { index as purchasesIndex } from '@/actions/App/Http/Controllers/Purchases/PurchaseController';
import { index as salesIndex } from '@/actions/App/Http/Controllers/Sales/SaleController';
import { index as suppliersIndex } from '@/actions/App/Http/Controllers/Suppliers/SupplierController';
import { index as usersIndex } from '@/actions/App/Http/Controllers/Users/UserController';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavGroup, NavItem } from '@/types';

const footerNavItems: NavItem[] = [];

export function AppSidebar() {
    const { auth, lowStockCount } = usePage().props;
    const can = auth.can;

    const navGroups: NavGroup[] = [
        {
            label: 'General',
            items: [
                {
                    title: 'Dashboard',
                    href: dashboard(),
                    icon: LayoutGrid,
                },
            ],
        },
        {
            label: 'Operaciones',
            items: [
                {
                    title: 'Ventas',
                    href: salesIndex.url(),
                    icon: ShoppingCart,
                },
                {
                    title: 'Caja diaria',
                    href: cashRegistersIndex.url(),
                    icon: Wallet,
                },
                {
                    title: 'Clientes',
                    href: customersIndex.url(),
                    icon: Users,
                },
                ...(can?.managePurchases
                    ? [
                          {
                              title: 'Compras',
                              href: purchasesIndex.url(),
                              icon: ClipboardList,
                          },
                      ]
                    : []),
                ...(can?.manageSuppliers
                    ? [
                          {
                              title: 'Proveedores',
                              href: suppliersIndex.url(),
                              icon: Truck,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Catálogo e inventario',
            items: [
                {
                    title: 'Productos',
                    href: productsIndex.url(),
                    icon: Package,
                },
                {
                    title: 'Categorías',
                    href: categoriesIndex.url(),
                    icon: Tag,
                },
                {
                    title: 'Inventario',
                    href: productStockIndex.url(),
                    icon: Warehouse,
                    badge: lowStockCount,
                },
                {
                    title: 'Movimientos',
                    href: stockMovementsIndex.url(),
                    icon: TrendingUp,
                },
                {
                    title: 'Transferencias',
                    href: stockTransfersIndex.url(),
                    icon: ArrowLeftRight,
                },
            ],
        },
        {
            label: 'Administración',
            items: [
                ...(can?.manageBranches
                    ? [
                          {
                              title: 'Sucursales',
                              href: branchesIndex.url(),
                              icon: Building2,
                          },
                      ]
                    : []),
                ...(can?.manageUsers
                    ? [
                          {
                              title: 'Usuarios',
                              href: usersIndex.url(),
                              icon: ShieldCheck,
                          },
                      ]
                    : []),
            ],
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="pb-2">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={navGroups} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

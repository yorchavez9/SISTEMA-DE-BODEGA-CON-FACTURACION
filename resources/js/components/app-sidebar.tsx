import { Link } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Boxes,
    ChartColumn,
    CircleDollarSign,
    Contact,
    FileCheck2,
    History,
    LayoutGrid,
    HandCoins,
    Package,
    ReceiptText,
    Settings,
    ShieldCheck,
    ShoppingBasket,
    Tags,
    Truck,
    Users,
    Wallet,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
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
import { usePermisos } from '@/hooks/use-permisos';
import { dashboard } from '@/routes';
import { index as conexiones } from '@/routes/conexiones';
import { edit as empresa } from '@/routes/configuracion/empresa';
import { index as actividad } from '@/routes/actividad';
import { index as comprobantes } from '@/routes/comprobantes';
import { index as compras } from '@/routes/compras';
import { index as clientes } from '@/routes/clientes';
import { index as proveedores } from '@/routes/proveedores';
import { index as categorias } from '@/routes/categorias';
import { index as inventario } from '@/routes/inventario';
import { index as productos } from '@/routes/productos';
import { index as transferencias } from '@/routes/transferencias';
import { index as caja } from '@/routes/caja';
import { index as fiados } from '@/routes/fiados';
import { index as reportes } from '@/routes/reportes';
import { index as vender } from '@/routes/pos';
import { index as ventas } from '@/routes/ventas';
import { index as roles } from '@/routes/roles';
import { index as usuarios } from '@/routes/usuarios';
import type { NavItem } from '@/types';

type Enlace = NavItem & { permiso: string };

const mainNavItems: NavItem[] = [
    {
        title: 'Inicio',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const venta: Enlace[] = [
    {
        title: 'Vender',
        href: vender(),
        icon: CircleDollarSign,
        permiso: 'pos.usar',
    },
    {
        title: 'Ventas',
        href: ventas(),
        icon: ReceiptText,
        permiso: 'ventas.cobrar',
    },
    {
        title: 'Comprobantes',
        href: comprobantes(),
        icon: FileCheck2,
        permiso: 'comprobantes.gestionar',
    },
    {
        title: 'Fiados',
        href: fiados(),
        icon: HandCoins,
        permiso: 'ventas.cobrar',
    },
    {
        title: 'Caja',
        href: caja(),
        icon: Wallet,
        permiso: 'ventas.cobrar',
    },
    {
        title: 'Reportes',
        href: reportes(),
        icon: ChartColumn,
        permiso: 'reportes.ver',
    },
];

const almacen: Enlace[] = [
    {
        title: 'Productos',
        href: productos(),
        icon: Package,
        permiso: 'productos.ver',
    },
    {
        title: 'Categorías y marcas',
        href: categorias(),
        icon: Tags,
        permiso: 'productos.gestionar',
    },
    {
        title: 'Inventario',
        href: inventario(),
        icon: Boxes,
        permiso: 'inventario.ver',
    },
    {
        title: 'Compras',
        href: compras(),
        icon: ShoppingBasket,
        permiso: 'compras.gestionar',
    },
    {
        title: 'Transferencias',
        href: transferencias(),
        icon: ArrowLeftRight,
        permiso: 'transferencias.gestionar',
    },
];

const directorio: Enlace[] = [
    {
        title: 'Clientes',
        href: clientes(),
        icon: Contact,
        permiso: 'clientes.gestionar',
    },
    {
        title: 'Proveedores',
        href: proveedores(),
        icon: Truck,
        permiso: 'proveedores.gestionar',
    },
];

const administracion: Enlace[] = [
    {
        title: 'Usuarios',
        href: usuarios(),
        icon: Users,
        permiso: 'usuarios.gestionar',
    },
    {
        title: 'Roles y permisos',
        href: roles(),
        icon: ShieldCheck,
        permiso: 'roles.gestionar',
    },
    {
        title: 'Actividad',
        href: actividad(),
        icon: History,
        permiso: 'actividad.ver',
    },
];

export function AppSidebar() {
    const puede = usePermisos();
    const destino = puede('configuracion.gestionar')
        ? empresa()
        : puede('conexiones.gestionar')
          ? conexiones()
          : null;
    const configuracion: NavItem[] = destino
        ? [
              {
                  title: 'Configuración',
                  href: destino,
                  icon: Settings,
                  prefijo: '/configuracion',
              },
          ]
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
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
                <NavMain titulo="Menú" items={mainNavItems} />
                <NavMain
                    titulo="Ventas"
                    items={venta.filter(({ permiso }) => puede(permiso))}
                />
                <NavMain
                    titulo="Almacén"
                    items={almacen.filter(({ permiso }) => puede(permiso))}
                />
                <NavMain
                    titulo="Directorio"
                    items={directorio.filter(({ permiso }) => puede(permiso))}
                />
                <NavMain
                    titulo="Administración"
                    items={[
                        ...administracion.filter(({ permiso }) =>
                            puede(permiso),
                        ),
                        ...configuracion,
                    ]}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

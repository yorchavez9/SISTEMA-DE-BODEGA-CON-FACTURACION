import { Link } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BadgeCheck,
    Boxes,
    Building2,
    CalendarClock,
    ChartColumn,
    CircleDollarSign,
    ClipboardCheck,
    Contact,
    CreditCard,
    FileCheck2,
    HandCoins,
    History,
    LayoutGrid,
    Package,
    Plug,
    ReceiptText,
    Settings,
    ShieldCheck,
    ShoppingBasket,
    Store,
    Tags,
    Truck,
    Users,
    Wallet,
    Warehouse,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import type { Enlace, Entrada, Seccion } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
} from '@/components/ui/sidebar';
import { usePermisos } from '@/hooks/use-permisos';
import { dashboard } from '@/routes';
import { index as actividad } from '@/routes/actividad';
import { index as caja } from '@/routes/caja';
import { index as categorias } from '@/routes/categorias';
import { index as clientes } from '@/routes/clientes';
import { index as compras } from '@/routes/compras';
import { index as comprobantes } from '@/routes/comprobantes';
import { index as conexiones } from '@/routes/conexiones';
import { index as cobro } from '@/routes/configuracion/cobro';
import { index as ajustesComprobantes } from '@/routes/configuracion/comprobantes';
import { edit as empresa } from '@/routes/configuracion/empresa';
import { index as sucursales } from '@/routes/configuracion/sucursales';
import { index as conteos } from '@/routes/conteos';
import { index as fiados } from '@/routes/fiados';
import { index as inventario } from '@/routes/inventario';
import { index as vender } from '@/routes/pos';
import { index as productos } from '@/routes/productos';
import { index as proveedores } from '@/routes/proveedores';
import { index as reportes } from '@/routes/reportes';
import { index as roles } from '@/routes/roles';
import { index as transferencias } from '@/routes/transferencias';
import { index as usuarios } from '@/routes/usuarios';
import { index as vencimientos } from '@/routes/vencimientos';
import { index as ventas } from '@/routes/ventas';

type Permitido = Enlace & { permiso?: string };

type Menu = {
    titulo: string;
    entradas: (
        | Permitido
        | { titulo: string; icono: Enlace['icono']; enlaces: Permitido[] }
    )[];
};

/** Agrupado por lo que se hace en la bodega, no por cómo está el código. */
const menu: Menu[] = [
    {
        titulo: 'Principal',
        entradas: [
            { titulo: 'Inicio', href: dashboard(), icono: LayoutGrid },
            {
                titulo: 'Vender',
                href: vender(),
                icono: CircleDollarSign,
                permiso: 'pos.usar',
            },
        ],
    },
    {
        titulo: 'Operación',
        entradas: [
            {
                titulo: 'Ventas',
                icono: ReceiptText,
                enlaces: [
                    {
                        titulo: 'Historial de ventas',
                        href: ventas(),
                        icono: ReceiptText,
                        permiso: 'ventas.cobrar',
                    },
                    {
                        titulo: 'Comprobantes',
                        href: comprobantes(),
                        icono: FileCheck2,
                        permiso: 'comprobantes.gestionar',
                    },
                    {
                        titulo: 'Fiados',
                        href: fiados(),
                        icono: HandCoins,
                        permiso: 'ventas.cobrar',
                    },
                    {
                        titulo: 'Caja',
                        href: caja(),
                        icono: Wallet,
                        permiso: 'ventas.cobrar',
                    },
                ],
            },
            {
                titulo: 'Catálogo',
                icono: Package,
                enlaces: [
                    {
                        titulo: 'Productos',
                        href: productos(),
                        icono: Package,
                        permiso: 'productos.ver',
                    },
                    {
                        titulo: 'Categorías y marcas',
                        href: categorias(),
                        icono: Tags,
                        permiso: 'productos.gestionar',
                    },
                ],
            },
            {
                titulo: 'Inventario',
                icono: Warehouse,
                enlaces: [
                    {
                        titulo: 'Existencias',
                        href: inventario(),
                        icono: Boxes,
                        permiso: 'inventario.ver',
                    },
                    {
                        titulo: 'Vencimientos',
                        href: vencimientos(),
                        icono: CalendarClock,
                        permiso: 'inventario.ver',
                    },
                    {
                        titulo: 'Conteo físico',
                        href: conteos(),
                        icono: ClipboardCheck,
                        permiso: 'inventario.mover',
                    },
                    {
                        titulo: 'Transferencias',
                        href: transferencias(),
                        icono: ArrowLeftRight,
                        permiso: 'transferencias.gestionar',
                    },
                ],
            },
            {
                titulo: 'Compras',
                href: compras(),
                icono: ShoppingBasket,
                permiso: 'compras.gestionar',
            },
            {
                titulo: 'Contactos',
                icono: Contact,
                enlaces: [
                    {
                        titulo: 'Clientes',
                        href: clientes(),
                        icono: Contact,
                        permiso: 'clientes.gestionar',
                    },
                    {
                        titulo: 'Proveedores',
                        href: proveedores(),
                        icono: Truck,
                        permiso: 'proveedores.gestionar',
                    },
                ],
            },
            {
                titulo: 'Reportes',
                href: reportes(),
                icono: ChartColumn,
                permiso: 'reportes.ver',
            },
        ],
    },
    {
        titulo: 'Sistema',
        entradas: [
            {
                titulo: 'Administración',
                icono: ShieldCheck,
                enlaces: [
                    {
                        titulo: 'Usuarios',
                        href: usuarios(),
                        icono: Users,
                        permiso: 'usuarios.gestionar',
                    },
                    {
                        titulo: 'Roles y permisos',
                        href: roles(),
                        icono: ShieldCheck,
                        permiso: 'roles.gestionar',
                    },
                    {
                        titulo: 'Actividad',
                        href: actividad(),
                        icono: History,
                        permiso: 'actividad.ver',
                    },
                ],
            },
            {
                titulo: 'Configuración',
                icono: Settings,
                enlaces: [
                    {
                        titulo: 'Empresa',
                        href: empresa(),
                        icono: Building2,
                        permiso: 'configuracion.gestionar',
                    },
                    {
                        titulo: 'Sucursales',
                        href: sucursales(),
                        icono: Store,
                        permiso: 'configuracion.gestionar',
                    },
                    {
                        titulo: 'Comprobantes',
                        href: ajustesComprobantes(),
                        icono: BadgeCheck,
                        permiso: 'configuracion.gestionar',
                    },
                    {
                        titulo: 'Cobro e impresión',
                        href: cobro(),
                        icono: CreditCard,
                        permiso: 'configuracion.gestionar',
                    },
                    {
                        titulo: 'Conexiones',
                        href: conexiones(),
                        icono: Plug,
                        permiso: 'conexiones.gestionar',
                    },
                ],
            },
        ],
    },
];

/**
 * Solo lo que la persona puede abrir. Un módulo con un único enlace
 * permitido se muestra directo, sin submenú de una sola opción.
 */
function permitidas(puede: (permiso: string) => boolean): Seccion[] {
    const deja = ({ permiso }: Permitido) => !permiso || puede(permiso);

    return menu
        .map(({ titulo, entradas }) => ({
            titulo,
            entradas: entradas.flatMap((entrada): Entrada[] => {
                if (!('enlaces' in entrada)) {
                    return deja(entrada) ? [entrada] : [];
                }

                const enlaces = entrada.enlaces.filter(deja);

                if (enlaces.length === 1) {
                    return [{ ...enlaces[0], icono: entrada.icono }];
                }

                return enlaces.length ? [{ ...entrada, enlaces }] : [];
            }),
        }))
        .filter(({ entradas }) => entradas.length > 0);
}

export function AppSidebar() {
    const puede = usePermisos();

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
                <NavMain secciones={permitidas(puede)} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}

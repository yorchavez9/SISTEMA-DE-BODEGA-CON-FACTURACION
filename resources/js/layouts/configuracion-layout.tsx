import type { InertiaLinkProps } from '@inertiajs/react';
import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Building2,
    CreditCard,
    HandCoins,
    Palette,
    Plug,
    Printer,
    Store,
} from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { useEffect, useRef } from 'react';
import { ProteccionCambios } from '@/components/ajustes/cambios-pendientes';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { usePermisos } from '@/hooks/use-permisos';
import { cn } from '@/lib/utils';
import { index as conexiones } from '@/routes/conexiones';
import { fiados, tickets } from '@/routes/configuracion';
import { index as apariencia } from '@/routes/configuracion/apariencia';
import { index as cobro } from '@/routes/configuracion/cobro';
import { index as empresas } from '@/routes/configuracion/empresas';
import { index as sucursales } from '@/routes/configuracion/sucursales';

type SeccionConfiguracion = {
    titulo: string;
    descripcion: string;
    icono: LucideIcon;
    href: NonNullable<InertiaLinkProps['href']>;
    permiso: string;
    /** También abarca las páginas de detalle que cuelgan de ella. */
    prefijo?: boolean;
};

/**
 * El mapa de Configuración: por propósito, de lo que más se usa a lo
 * avanzado. Lo tributario vive dentro de cada empresa, que es quien emite.
 */
const GRUPOS: { titulo: string; secciones: SeccionConfiguracion[] }[] = [
    {
        titulo: 'Negocio',
        secciones: [
            {
                titulo: 'Empresas',
                descripcion:
                    'Datos fiscales, facturación electrónica, régimen y series de cada RUC.',
                icono: Building2,
                href: empresas(),
                permiso: 'configuracion.gestionar',
                prefijo: true,
            },
            {
                titulo: 'Sucursales',
                descripcion:
                    'Tus locales. Cada uno tiene su stock, sus cajas y sus series, y emite con el RUC de su empresa.',
                icono: Store,
                href: sucursales(),
                permiso: 'configuracion.gestionar',
            },
        ],
    },
    {
        titulo: 'Ventas',
        secciones: [
            {
                titulo: 'Cobro y caja',
                descripcion:
                    'Cómo te pagan, dónde se cobra y hasta cuánto se puede descontar.',
                icono: CreditCard,
                href: cobro(),
                permiso: 'configuracion.gestionar',
            },
            {
                titulo: 'Tickets',
                descripcion: 'Cómo sale impreso el ticket de cada venta.',
                icono: Printer,
                href: tickets(),
                permiso: 'configuracion.gestionar',
            },
            {
                titulo: 'Fiados y vencimientos',
                descripcion:
                    'Plazos para fiar, cuándo avisar los vencimientos y el mensaje para cobrar.',
                icono: HandCoins,
                href: fiados(),
                permiso: 'configuracion.gestionar',
            },
        ],
    },
    {
        titulo: 'General',
        secciones: [
            {
                titulo: 'Apariencia',
                descripcion:
                    'El nombre del sistema, el logo del menú y el ícono de la pestaña.',
                icono: Palette,
                href: apariencia(),
                permiso: 'configuracion.gestionar',
            },
        ],
    },
    {
        titulo: 'Integraciones',
        secciones: [
            {
                titulo: 'Conexiones',
                descripcion:
                    'Servicios externos que completan datos por ti. La facturación electrónica se conecta en cada empresa.',
                icono: Plug,
                href: conexiones(),
                permiso: 'conexiones.gestionar',
            },
        ],
    },
];

/** Con una sola empresa, la sección habla de «la empresa», no de una lista. */
const UNA_EMPRESA = {
    titulo: 'Empresa',
    descripcion:
        'Datos fiscales, facturación electrónica, régimen y series de tu RUC.',
};

function useSecciones() {
    const puede = usePermisos();
    const { multiempresa } = usePage().props;
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const grupos = GRUPOS.map(({ titulo, secciones }) => ({
        titulo,
        secciones: secciones
            .filter(({ permiso }) => puede(permiso))
            .map((seccion) => ({
                ...seccion,
                ...(!multiempresa && seccion.titulo === 'Empresas'
                    ? UNA_EMPRESA
                    : {}),
                actual: seccion.prefijo
                    ? isCurrentOrParentUrl(seccion.href)
                    : isCurrentUrl(seccion.href),
                // En el detalle de una empresa, su página trae su propio encabezado.
                enDetalle:
                    seccion.prefijo === true &&
                    isCurrentOrParentUrl(seccion.href) &&
                    !isCurrentUrl(seccion.href),
            })),
    })).filter(({ secciones }) => secciones.length > 0);

    return {
        grupos,
        actual: grupos
            .flatMap(({ secciones }) => secciones)
            .find(({ actual }) => actual),
    };
}

type Secciones = ReturnType<typeof useSecciones>['grupos'];

/** En pantallas anchas: lista vertical por grupos, fija al desplazarse. */
function MenuLateral({ grupos }: { grupos: Secciones }) {
    return (
        <nav
            aria-label="Secciones de configuración"
            className="sticky top-20 hidden space-y-6 self-start lg:block"
        >
            {grupos.map(({ titulo, secciones }) => (
                <div key={titulo} className="space-y-1">
                    <p className="px-3 text-xs font-medium text-muted-foreground">
                        {titulo}
                    </p>
                    <ul className="space-y-0.5">
                        {secciones.map((seccion) => (
                            <li key={seccion.titulo}>
                                <Link
                                    href={seccion.href}
                                    prefetch
                                    aria-current={
                                        seccion.actual ? 'page' : undefined
                                    }
                                    className={cn(
                                        'flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-foreground/70 transition-colors duration-150 hover:bg-foreground/5 hover:text-foreground focus-visible:foco-interno',
                                        seccion.actual &&
                                            'bg-foreground/7 text-foreground hover:bg-foreground/9',
                                    )}
                                >
                                    <seccion.icono
                                        className={cn(
                                            'size-4 shrink-0 text-foreground/55',
                                            seccion.actual && 'text-primary',
                                        )}
                                        aria-hidden="true"
                                    />
                                    {seccion.titulo}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </nav>
    );
}

/** En pantallas angostas: una fila que se desliza, con la sección actual a la vista. */
function MenuDeslizable({ grupos }: { grupos: Secciones }) {
    const lista = useRef<HTMLDivElement>(null);
    const actual = grupos
        .flatMap(({ secciones }) => secciones)
        .find((seccion) => seccion.actual)?.titulo;

    // Solo desliza la fila: la página no se mueve.
    useEffect(() => {
        const fila = lista.current;
        const enlace = fila?.querySelector<HTMLElement>('[aria-current=page]');

        if (fila && enlace) {
            fila.scrollLeft =
                enlace.offsetLeft - (fila.clientWidth - enlace.offsetWidth) / 2;
        }
    }, [actual]);

    return (
        <nav aria-label="Secciones de configuración" className="lg:hidden">
            <div
                ref={lista}
                className="relative -mx-4 scrollbar-none flex gap-1 overflow-x-auto px-4 md:-mx-6 md:px-6"
            >
                <div className="flex gap-1 rounded-xl bg-muted p-1">
                    {grupos
                        .flatMap(({ secciones }) => secciones)
                        .map((seccion) => (
                            <Link
                                key={seccion.titulo}
                                href={seccion.href}
                                aria-current={
                                    seccion.actual ? 'page' : undefined
                                }
                                className={cn(
                                    'flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:foco-interno',
                                    seccion.actual &&
                                        'bg-background font-medium text-foreground',
                                )}
                            >
                                <seccion.icono
                                    className={cn(
                                        'size-4 shrink-0',
                                        seccion.actual && 'text-primary',
                                    )}
                                    aria-hidden="true"
                                />
                                {seccion.titulo}
                            </Link>
                        ))}
                </div>
            </div>
        </nav>
    );
}

export default function ConfiguracionLayout({ children }: PropsWithChildren) {
    const { grupos, actual } = useSecciones();

    return (
        <ProteccionCambios>
            <div className="mx-auto w-full max-w-screen-2xl p-4 md:p-6">
                <div className="mb-6 space-y-1 lg:mb-8">
                    <h1 className="text-xl font-bold tracking-tight md:text-2xl">
                        Configuración
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Todo lo que define cómo trabaja tu negocio.
                    </p>
                </div>
                <div className="space-y-6 lg:grid lg:grid-cols-[12.5rem_minmax(0,1fr)] lg:gap-10 lg:space-y-0 xl:gap-14">
                    <MenuLateral grupos={grupos} />
                    <MenuDeslizable grupos={grupos} />
                    <div className="max-w-5xl min-w-0">
                        {actual && !actual.enDetalle && (
                            <header className="mb-8 flex items-start gap-3.5">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted text-primary">
                                    <actual.icono
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div className="min-w-0 space-y-0.5">
                                    <h2 className="text-lg font-semibold tracking-tight">
                                        {actual.titulo}
                                    </h2>
                                    <p className="text-sm text-pretty text-muted-foreground">
                                        {actual.descripcion}
                                    </p>
                                </div>
                            </header>
                        )}
                        <div className="space-y-10">{children}</div>
                    </div>
                </div>
            </div>
        </ProteccionCambios>
    );
}

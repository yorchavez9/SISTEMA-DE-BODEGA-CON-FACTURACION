import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { usePermisos } from '@/hooks/use-permisos';
import { cn } from '@/lib/utils';
import { index as conexiones } from '@/routes/conexiones';
import { index as cobro } from '@/routes/configuracion/cobro';
import { index as comprobantes } from '@/routes/configuracion/comprobantes';
import { edit as empresa } from '@/routes/configuracion/empresa';
import { index as sucursales } from '@/routes/configuracion/sucursales';

const secciones = [
    {
        titulo: 'Empresa',
        href: empresa(),
        permiso: 'configuracion.gestionar',
    },
    {
        titulo: 'Sucursales',
        href: sucursales(),
        permiso: 'configuracion.gestionar',
    },
    {
        titulo: 'Comprobantes',
        href: comprobantes(),
        permiso: 'configuracion.gestionar',
    },
    {
        titulo: 'Cobro e impresión',
        href: cobro(),
        permiso: 'configuracion.gestionar',
    },
    {
        titulo: 'Conexiones',
        href: conexiones(),
        permiso: 'conexiones.gestionar',
    },
];

export default function ConfiguracionLayout({ children }: PropsWithChildren) {
    const { isCurrentUrl } = useCurrentUrl();
    const puede = usePermisos();

    return (
        <div className="p-4 md:p-6">
            <Heading
                title="Configuración"
                description="Datos del negocio y conexiones"
            />
            <nav
                aria-label="Configuración"
                className="mb-6 flex gap-1 overflow-x-auto border-b"
            >
                {secciones
                    .filter(({ permiso }) => puede(permiso))
                    .map(({ titulo, href }) => (
                        <Link
                            key={titulo}
                            href={href}
                            aria-current={
                                isCurrentUrl(href) ? 'page' : undefined
                            }
                            className={cn(
                                '-mb-px border-b-2 border-transparent px-3 py-2 text-sm whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground',
                                isCurrentUrl(href) &&
                                    'border-primary font-medium text-foreground',
                            )}
                        >
                            {titulo}
                        </Link>
                    ))}
            </nav>
            <div className="max-w-5xl space-y-10">{children}</div>
        </div>
    );
}

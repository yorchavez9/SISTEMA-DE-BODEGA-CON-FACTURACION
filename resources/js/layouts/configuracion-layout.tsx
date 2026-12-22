import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Pestanas } from '@/components/shared/pestanas';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { usePermisos } from '@/hooks/use-permisos';
import { index as conexiones } from '@/routes/conexiones';
import { index as apariencia } from '@/routes/configuracion/apariencia';
import { index as cobro } from '@/routes/configuracion/cobro';
import { index as empresas } from '@/routes/configuracion/empresas';
import { index as sucursales } from '@/routes/configuracion/sucursales';

const secciones = [
    {
        titulo: 'Empresas',
        href: empresas(),
        permiso: 'configuracion.gestionar',
        // También el detalle de cada una.
        prefijo: true,
    },
    {
        titulo: 'Sucursales',
        href: sucursales(),
        permiso: 'configuracion.gestionar',
    },
    {
        titulo: 'Cobro e impresión',
        href: cobro(),
        permiso: 'configuracion.gestionar',
    },
    {
        titulo: 'Apariencia',
        href: apariencia(),
        permiso: 'configuracion.gestionar',
    },
    {
        titulo: 'Conexiones',
        href: conexiones(),
        permiso: 'conexiones.gestionar',
    },
];

export default function ConfiguracionLayout({ children }: PropsWithChildren) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const puede = usePermisos();

    return (
        <div className="p-4 md:p-6">
            <Heading
                title="Configuración"
                description="Empresas, sucursales, cobro, apariencia y conexiones"
            />
            <Pestanas
                etiqueta="Configuración"
                pestanas={secciones
                    .filter(({ permiso }) => puede(permiso))
                    .map(({ titulo, href, prefijo }) => ({
                        clave: titulo,
                        titulo,
                        href,
                        actual: prefijo
                            ? isCurrentOrParentUrl(href)
                            : isCurrentUrl(href),
                    }))}
            />
            <div className="max-w-5xl space-y-10">{children}</div>
        </div>
    );
}

import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Pestanas } from '@/components/shared/pestanas';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { usePermisos } from '@/hooks/use-permisos';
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
            <Pestanas
                etiqueta="Configuración"
                pestanas={secciones
                    .filter(({ permiso }) => puede(permiso))
                    .map(({ titulo, href }) => ({
                        clave: titulo,
                        titulo,
                        href,
                        actual: isCurrentUrl(href),
                    }))}
            />
            <div className="max-w-5xl space-y-10">{children}</div>
        </div>
    );
}

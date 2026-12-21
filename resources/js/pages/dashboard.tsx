import { usePage } from '@inertiajs/react';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Pagina } from '@/components/shared/pagina';
import { Badge } from '@/components/ui/badge';
import { formatearFecha } from '@/lib/formato';
import { dashboard } from '@/routes';

type Servicio = {
    nombre: string;
    activo: boolean;
    detalle: string;
};

type DashboardProps = {
    cola: {
        activa: boolean;
        ultimo_latido: string | null;
    } | null;
};

const columnas: Columna<Servicio>[] = [
    { clave: 'nombre', titulo: 'Servicio', celda: (fila) => fila.nombre },
    {
        clave: 'estado',
        titulo: 'Estado',
        celda: (fila) => (
            <Badge variant={fila.activo ? 'default' : 'destructive'}>
                {fila.activo ? 'Activo' : 'Detenido'}
            </Badge>
        ),
    },
    {
        clave: 'detalle',
        titulo: 'Detalle',
        celda: (fila) => fila.detalle,
        secundaria: true,
    },
];

export default function Dashboard({ cola }: DashboardProps) {
    const { user } = usePage().props.auth;

    if (!cola) {
        return <Pagina titulo="Inicio" descripcion={`Hola, ${user.name}`} />;
    }

    const servicios: Servicio[] = [
        {
            nombre: 'Procesos en segundo plano',
            activo: cola.activa,
            detalle: cola.ultimo_latido
                ? `Última actividad: ${formatearFecha(cola.ultimo_latido)}`
                : 'Sin actividad registrada',
        },
    ];

    return (
        <Pagina titulo="Inicio" descripcion="Estado del sistema">
            <DataTable
                columnas={columnas}
                filas={servicios}
                claveFila={(fila) => fila.nombre}
            />
        </Pagina>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Inicio', href: dashboard() }],
};

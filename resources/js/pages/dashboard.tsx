import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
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
    };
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
        <div className="p-4 md:p-6">
            <Head title="Inicio" />
            <Heading title="Inicio" description="Estado del sistema" />
            <DataTable
                columnas={columnas}
                filas={servicios}
                claveFila={(fila) => fila.nombre}
            />
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Inicio', href: dashboard() }],
};

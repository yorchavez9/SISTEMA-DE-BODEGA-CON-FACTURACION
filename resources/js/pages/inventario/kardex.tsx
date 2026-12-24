import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
import {
    formatearCantidad,
    formatearFecha,
    formatearSoles,
} from '@/lib/formato';
import { index } from '@/routes/inventario';
import type { Paginado } from '@/types/paginacion';

type Movimiento = {
    id: number;
    fecha: string;
    tipo: string;
    usuario: string;
    motivo: string | null;
    cantidad: string;
    saldo_cantidad: string;
    costo_unitario: string | null;
    saldo_costo: string | null;
};

type Props = {
    producto: {
        id: number;
        codigo_interno: string;
        nombre: string;
        unidad: string;
    };
    sucursal: string;
    verCostos: boolean;
    movimientos: Paginado<Movimiento>;
};

const columnas: Columna<Movimiento>[] = [
    {
        clave: 'fecha',
        ordenable: true,
        titulo: 'Fecha',
        celda: (fila) => (
            <>
                {formatearFecha(fila.fecha)}
                <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                    {fila.usuario}
                </span>
            </>
        ),
    },
    {
        clave: 'tipo',
        titulo: 'Movimiento',
        celda: (fila) => (
            <>
                {fila.tipo}
                {fila.motivo && (
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {fila.motivo}
                    </span>
                )}
            </>
        ),
    },
    {
        clave: 'cantidad',
        ordenable: true,
        titulo: 'Cantidad',
        celda: (fila) =>
            `${Number(fila.cantidad) > 0 ? '+' : ''}${formatearCantidad(fila.cantidad)}`,
        numerica: true,
    },
    {
        clave: 'saldo',
        titulo: 'Saldo',
        celda: (fila) => formatearCantidad(fila.saldo_cantidad),
        numerica: true,
    },
];

const costos: Columna<Movimiento>[] = [
    {
        clave: 'costo',
        titulo: 'Costo unitario',
        celda: (fila) => formatearSoles(fila.costo_unitario ?? 0),
        numerica: true,
        secundaria: true,
    },
    {
        clave: 'promedio',
        titulo: 'Costo promedio',
        celda: (fila) => formatearSoles(fila.saldo_costo ?? 0),
        numerica: true,
        secundaria: true,
    },
];

export default function Kardex({
    producto,
    sucursal,
    verCostos,
    movimientos,
}: Props) {
    return (
        <Pagina
            titulo={producto.nombre}
            descripcion={`Kardex en ${sucursal} · ${producto.codigo_interno} · ${producto.unidad}`}
            acciones={
                <Button variant="outline" asChild>
                    <Link href={index()}>
                        <ArrowLeft /> Volver al inventario
                    </Link>
                </Button>
            }
        >
            <DataTable
                columnas={verCostos ? [...columnas, ...costos] : columnas}
                filas={movimientos.data}
                claveFila={(fila) => fila.id}
                vacio="Este producto no tiene movimientos en esta sucursal."
                pagina={movimientos}
            />
        </Pagina>
    );
}

Kardex.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: index() },
        { title: 'Kardex', href: index() },
    ],
};

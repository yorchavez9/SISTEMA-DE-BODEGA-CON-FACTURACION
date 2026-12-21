import { Link } from '@inertiajs/react';
import { ArrowDownToLine, ArrowUpFromLine, Lock, Wallet } from 'lucide-react';
import { useState } from 'react';
import { Diferencia } from '@/components/caja/diferencia';
import { FormularioApertura } from '@/components/caja/formulario-apertura';
import type { CajaDisponible } from '@/components/caja/formulario-apertura';
import {
    FormularioCierre,
    FormularioMovimiento,
} from '@/components/caja/formularios';
import type { TipoMovimiento, Turno } from '@/components/caja/formularios';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Paginacion } from '@/components/shared/paginacion';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { formatearFecha, formatearSoles } from '@/lib/formato';
import { index, show } from '@/routes/caja';
import type { Paginado } from '@/types/paginacion';

type Props = {
    propia: Turno | null;
    cajas: CajaDisponible[];
    denominaciones: string[];
    sesiones: Paginado<Turno>;
};

export default function Caja({
    propia,
    cajas,
    denominaciones,
    sesiones,
}: Props) {
    const apertura = useModal();
    const cierre = useModal<Turno>();
    const movimiento = useModal<Turno>();
    const [tipo, setTipo] = useState<TipoMovimiento>('ingreso');
    const mover = (turno: Turno, nuevo: TipoMovimiento) => {
        setTipo(nuevo);
        movimiento.abrir(turno);
    };

    const columnas: Columna<Turno>[] = [
        {
            clave: 'caja',
            titulo: 'Turno',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.caja}</span>
                    <span className="block text-sm text-muted-foreground">
                        {fila.usuario}
                    </span>
                </>
            ),
        },
        {
            clave: 'horario',
            titulo: 'Abierta y cerrada',
            celda: (fila) => (
                <>
                    {formatearFecha(fila.abierta_at)}
                    <span className="block text-sm text-muted-foreground">
                        {fila.cerrada_at
                            ? formatearFecha(fila.cerrada_at)
                            : 'Sin cerrar'}
                    </span>
                </>
            ),
            secundaria: true,
        },
        {
            clave: 'resultado',
            titulo: 'Resultado',
            celda: (fila) =>
                fila.diferencia === null ? (
                    <Badge>Abierta</Badge>
                ) : (
                    <Diferencia monto={fila.diferencia} />
                ),
        },
        {
            clave: 'esperado',
            titulo: 'Esperado',
            celda: (fila) =>
                fila.esperado === null ? '—' : formatearSoles(fila.esperado),
            numerica: true,
            secundaria: true,
        },
        {
            clave: 'contado',
            titulo: 'Contado',
            celda: (fila) =>
                fila.efectivo_contado === null
                    ? '—'
                    : formatearSoles(fila.efectivo_contado),
            numerica: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <div className="flex flex-wrap justify-end gap-1">
                    <Button variant="ghost" size="sm" asChild>
                        <Link
                            href={show(fila.id)}
                            aria-label={`Ver turno de ${fila.usuario} en ${fila.caja}`}
                        >
                            Ver
                        </Link>
                    </Button>
                    {fila.cerrada_at === null && !fila.propia && (
                        <Button
                            variant="ghost"
                            size="sm"
                            aria-label={`Cerrar ${fila.caja} de ${fila.usuario}`}
                            onClick={() => cierre.abrir(fila)}
                        >
                            Cerrar
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Caja"
            descripcion="Turnos de esta sucursal"
            acciones={
                propia === null && (
                    <Button onClick={() => apertura.abrir()}>
                        <Wallet /> Abrir caja
                    </Button>
                )
            }
        >
            <div className="space-y-8">
                {propia && (
                    <Seccion
                        titulo={`Tu turno en ${propia.caja}`}
                        acciones={
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    onClick={() => mover(propia, 'ingreso')}
                                >
                                    <ArrowDownToLine /> Ingreso
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => mover(propia, 'egreso')}
                                >
                                    <ArrowUpFromLine /> Egreso
                                </Button>
                                <Button onClick={() => cierre.abrir(propia)}>
                                    <Lock /> Cerrar caja
                                </Button>
                            </div>
                        }
                    >
                        <Datos
                            filas={[
                                ['Abierta', formatearFecha(propia.abierta_at)],
                                [
                                    'Efectivo inicial',
                                    formatearSoles(propia.monto_apertura),
                                ],
                                [
                                    'Debe haber en efectivo',
                                    propia.esperado === null
                                        ? 'Se sabrá al cerrar'
                                        : formatearSoles(propia.esperado),
                                ],
                            ]}
                        />
                    </Seccion>
                )}
                <Seccion titulo="Historial">
                    <DataTable
                        columnas={columnas}
                        filas={sesiones.data}
                        claveFila={(fila) => fila.id}
                        vacio="Todavía no se abrió ninguna caja."
                    />
                    <Paginacion pagina={sesiones} />
                </Seccion>
            </div>
            <Modal
                abierto={apertura.abierto}
                onCerrar={apertura.cerrar}
                icono={Wallet}
                titulo="Abrir caja"
                descripcion="Para cobrar en esta sucursal"
            >
                <FormularioApertura cajas={cajas} onCerrar={apertura.cerrar} />
            </Modal>
            {movimiento.registro && (
                <Modal
                    abierto={movimiento.abierto}
                    onCerrar={movimiento.cerrar}
                    icono={
                        tipo === 'ingreso' ? ArrowDownToLine : ArrowUpFromLine
                    }
                    titulo={
                        tipo === 'ingreso'
                            ? 'Ingreso de efectivo'
                            : 'Egreso de efectivo'
                    }
                    descripcion={`${movimiento.registro.caja}, sin relación con una venta`}
                >
                    <FormularioMovimiento
                        turno={movimiento.registro}
                        tipo={tipo}
                        onCerrar={movimiento.cerrar}
                    />
                </Modal>
            )}
            {cierre.registro && (
                <Modal
                    abierto={cierre.abierto}
                    onCerrar={cierre.cerrar}
                    icono={Lock}
                    titulo={`Cerrar ${cierre.registro.caja}`}
                    descripcion={`Turno de ${cierre.registro.usuario}`}
                    amplio
                >
                    <FormularioCierre
                        turno={cierre.registro}
                        denominaciones={denominaciones}
                        onCerrar={cierre.cerrar}
                    />
                </Modal>
            )}
        </Pagina>
    );
}

Caja.layout = {
    breadcrumbs: [{ title: 'Caja', href: index() }],
};

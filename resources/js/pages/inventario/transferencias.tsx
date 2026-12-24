import { router } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Ban,
    Eye,
    PackageCheck,
    PackageOpen,
    Plus,
    Truck,
} from 'lucide-react';
import {
    GuiaRemision,
    TONOS_GUIA,
} from '@/components/inventario/guia-remision';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Datos } from '@/components/shared/seccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { formatearCantidad, formatearFecha } from '@/lib/formato';
import { anular, index } from '@/routes/transferencias';
import type { Paginado } from '@/types/paginacion';
import {
    FormularioEnvio,
    FormularioRecepcion,
} from './formularios-transferencia';
import type { Detalle, Transferencia } from './formularios-transferencia';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

const VARIANTES = {
    enviada: 'outline',
    recibida: 'default',
    anulada: 'secondary',
} as const;

const columnasDetalle: Columna<Detalle>[] = [
    {
        clave: 'producto',
        titulo: 'Producto',
        celda: (fila) => (
            <>
                {fila.producto}
                {fila.motivo_diferencia && (
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {fila.motivo_diferencia}
                    </span>
                )}
            </>
        ),
    },
    {
        clave: 'enviada',
        titulo: 'Enviado',
        celda: (fila) => formatearCantidad(fila.cantidad_enviada),
        numerica: true,
    },
    {
        clave: 'recibida',
        titulo: 'Recibido',
        celda: (fila) =>
            fila.cantidad_recibida === null
                ? '—'
                : formatearCantidad(fila.cantidad_recibida),
        numerica: true,
    },
];

type Props = {
    transferencias: Paginado<Transferencia>;
    destinos: Opcion[];
};

export default function Transferencias({ transferencias, destinos }: Props) {
    const envio = useModal();
    const recepcion = useModal<Transferencia>();
    const detalle = useModal<Transferencia>();
    const guia = useModal<Transferencia>();

    const columnas: Columna<Transferencia>[] = [
        {
            clave: 'fecha',
            ordenable: true,
            titulo: 'Enviada',
            celda: (fila) => (
                <>
                    {formatearFecha(fila.fecha)}
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        N.º {fila.id} · {fila.envia}
                    </span>
                </>
            ),
        },
        {
            clave: 'ruta',
            titulo: 'De → a',
            celda: (fila) => `${fila.origen} → ${fila.destino}`,
        },
        {
            clave: 'productos',
            titulo: 'Productos',
            celda: (fila) => fila.detalles.length,
            numerica: true,
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <>
                    <Badge variant={VARIANTES[fila.estado]}>
                        {fila.estado_nombre}
                    </Badge>
                    {fila.guia && (
                        <span className="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-muted-foreground">
                            {fila.guia.nombre}
                            <EstadoComprobante
                                estado={fila.guia.estado}
                                nombre={fila.guia.estado_nombre}
                                tono={TONOS_GUIA[fila.guia.estado]}
                            />
                        </span>
                    )}
                </>
            ),
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    {fila.estado === 'enviada' && !fila.saliente && (
                        <AccionFila
                            etiqueta="Recibir"
                            icono={PackageCheck}
                            tono="principal"
                            aria-label={`Recibir transferencia ${fila.id}`}
                            onClick={() => recepcion.abrir(fila)}
                        />
                    )}
                    {fila.estado === 'enviada' && fila.saliente && (
                        <Confirmar
                            titulo="¿Anular la transferencia?"
                            detalle={`Lo enviado a ${fila.destino} volverá al stock de ${fila.origen}. Hazlo solo si la mercadería no salió o ya regresó.`}
                            accion="Anular transferencia"
                            onConfirmar={() =>
                                router.visit(anular(fila.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            <AccionFila
                                etiqueta="Anular"
                                icono={Ban}
                                tono="peligro"
                                aria-label={`Anular transferencia ${fila.id}`}
                            />
                        </Confirmar>
                    )}
                    {(fila.guia !== null ||
                        (fila.estado === 'enviada' && fila.saliente)) && (
                        <AccionFila
                            etiqueta="Guía de remisión"
                            icono={Truck}
                            aria-label={`Guía de remisión de la transferencia ${fila.id}`}
                            onClick={() => guia.abrir(fila)}
                        />
                    )}
                    <AccionFila
                        etiqueta="Ver detalle"
                        icono={Eye}
                        aria-label={`Ver transferencia ${fila.id}`}
                        onClick={() => detalle.abrir(fila)}
                    />
                </AccionesFila>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Transferencias"
            descripcion="Mercadería enviada y recibida entre tus sucursales"
            acciones={
                <Button
                    onClick={() => envio.abrir()}
                    disabled={destinos.length === 0}
                >
                    <Plus /> Nueva transferencia
                </Button>
            }
        >
            {destinos.length === 0 && (
                <p className="mb-4 panel p-4 text-sm">
                    Necesitas otra sucursal activa para transferir. Créala en
                    Configuración → Sucursales.
                </p>
            )}
            <DataTable
                columnas={columnas}
                filas={transferencias.data}
                claveFila={(fila) => fila.id}
                vacio="Todavía no hay transferencias."
                pagina={transferencias}
            />
            <Modal
                abierto={envio.abierto}
                onCerrar={envio.cerrar}
                icono={ArrowLeftRight}
                amplio
                titulo="Nueva transferencia"
                descripcion="El stock sale ahora y entra al destino cuando lo reciban"
            >
                <FormularioEnvio destinos={destinos} onCerrar={envio.cerrar} />
            </Modal>
            {recepcion.registro && (
                <Modal
                    abierto={recepcion.abierto}
                    onCerrar={recepcion.cerrar}
                    icono={PackageCheck}
                    amplio
                    titulo={`Recibir de ${recepcion.registro.origen}`}
                    descripcion={`Transferencia N.º ${recepcion.registro.id}`}
                >
                    <FormularioRecepcion
                        transferencia={recepcion.registro}
                        onCerrar={recepcion.cerrar}
                    />
                </Modal>
            )}
            {guia.registro && (
                <Modal
                    abierto={guia.abierto}
                    onCerrar={guia.cerrar}
                    icono={Truck}
                    amplio
                    titulo="Guía de remisión"
                    descripcion={`Transferencia N.º ${guia.registro.id}: ${guia.registro.origen} → ${guia.registro.destino}`}
                >
                    <GuiaRemision
                        key={guia.registro.id}
                        fuente={{
                            tipo: 'traslado',
                            id: guia.registro.id,
                            origen: guia.registro.origen,
                        }}
                        onCerrar={guia.cerrar}
                    />
                </Modal>
            )}
            {detalle.registro && (
                <Modal
                    abierto={detalle.abierto}
                    onCerrar={detalle.cerrar}
                    icono={PackageOpen}
                    amplio
                    titulo={`Transferencia N.º ${detalle.registro.id}`}
                    descripcion={`${detalle.registro.origen} → ${detalle.registro.destino}`}
                >
                    <div className="space-y-5 overflow-y-auto p-6">
                        <Datos
                            filas={[
                                ['Estado', detalle.registro.estado_nombre],
                                ['Enviada por', detalle.registro.envia],
                                [
                                    'Cerrada',
                                    detalle.registro.cerrada
                                        ? formatearFecha(
                                              detalle.registro.cerrada,
                                          )
                                        : null,
                                ],
                                ['Nota', detalle.registro.nota],
                            ]}
                        />
                        <DataTable
                            columnas={columnasDetalle}
                            filas={detalle.registro.detalles}
                            claveFila={(fila) => fila.id}
                        />
                    </div>
                </Modal>
            )}
        </Pagina>
    );
}

Transferencias.layout = {
    breadcrumbs: [{ title: 'Transferencias', href: index() }],
};

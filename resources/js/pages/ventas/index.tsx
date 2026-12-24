import { Link, router } from '@inertiajs/react';
import {
    Ban,
    CircleDollarSign,
    Eye,
    FileText,
    Printer,
    ReceiptText,
    Send,
    Truck,
    Undo2,
} from 'lucide-react';
import {
    GuiaRemision,
    TONOS_GUIA,
} from '@/components/inventario/guia-remision';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import { EnviarComprobante } from '@/components/ventas/enviar-comprobante';
import type { Columna } from '@/components/shared/data-table';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import { Filtro } from '@/components/shared/filtros';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearFecha, formatearSoles } from '@/lib/formato';
import { imprimir } from '@/lib/imprimir';
import { index as vender } from '@/routes/pos';
import { anularDeuda, index, pdf, ticket } from '@/routes/ventas';
import type { Paginado } from '@/types/paginacion';
import { DetalleVenta, FormularioDevolucion } from './detalle-venta';
import type { Venta } from './detalle-venta';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

const ESTADOS = {
    pagada: { texto: 'Pagada', variante: 'default' },
    fiada: { texto: 'Fiada', variante: 'aviso' },
    devuelta_parcial: { texto: 'Devuelta en parte', variante: 'secondary' },
    devuelta: { texto: 'Devuelta', variante: 'secondary' },
    anulada: { texto: 'Anulada', variante: 'secondary' },
} as const;

type Filtros = { buscar: string; filtro: string; fecha: string };

type Props = {
    ventas: Paginado<Venta>;
    filtros: Filtros;
    metodos: { id: number; nombre: string }[];
};

export default function Ventas({ ventas, filtros, metodos }: Props) {
    const devuelve = usePermisos()('ventas.devolver');
    const detalle = useModal<Venta>();
    const devolucion = useModal<Venta>();
    const envio = useModal<Venta>();
    const guia = useModal<Venta>();
    // Tras anular un abono, el detalle abierto debe mostrar los datos nuevos.
    const abierta =
        ventas.data.find(({ id }) => id === detalle.registro?.id) ??
        detalle.registro;

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(
            index({ query: { ...filtros, ...cambio, orden: ordenElegido() } }),
            {
                preserveState: true,
            },
        );

    const columnas: Columna<Venta>[] = [
        {
            clave: 'venta',
            ordenable: true,
            titulo: 'Venta',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.nombre}</span>
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {formatearFecha(fila.fecha)} · {fila.usuario}
                    </span>
                </>
            ),
        },
        {
            clave: 'cliente',
            titulo: 'Cliente',
            celda: (fila) => (
                <>
                    {fila.cliente ?? 'Sin cliente'}
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {fila.comprobante?.nombre ??
                            (fila.sin_emitir
                                ? `${fila.documento} sin emitir`
                                : fila.documento)}
                    </span>
                </>
            ),
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <div className="flex flex-wrap gap-1">
                    <Badge variant={ESTADOS[fila.estado].variante}>
                        {ESTADOS[fila.estado].texto}
                    </Badge>
                    {fila.comprobante && (
                        <EstadoComprobante
                            estado={fila.comprobante.estado}
                            nombre={fila.comprobante.estado_nombre}
                            tono={fila.comprobante.tono}
                        />
                    )}
                    {fila.guia && (
                        <EstadoComprobante
                            estado={fila.guia.estado}
                            nombre={`${fila.guia.nombre}: ${fila.guia.estado_nombre}`}
                            tono={TONOS_GUIA[fila.guia.estado]}
                        />
                    )}
                </div>
            ),
        },
        {
            clave: 'total',
            ordenable: true,
            titulo: 'Total',
            celda: (fila) => formatearSoles(fila.total),
            numerica: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    <AccionFila
                        etiqueta="Ver detalle"
                        icono={Eye}
                        aria-label={`Ver ${fila.nombre}`}
                        onClick={() => detalle.abrir(fila)}
                    />
                    {!fila.es_deuda_anterior && (
                        <AccionFila
                            etiqueta="Imprimir ticket"
                            icono={Printer}
                            aria-label={`Ticket de ${fila.nombre}`}
                            onClick={() => imprimir(ticket.url(fila.id))}
                        />
                    )}
                    {fila.comprobante?.pdf && (
                        <AccionFila
                            etiqueta="Abrir PDF"
                            icono={FileText}
                            externo={pdf.url(fila.id)}
                            aria-label={`PDF de ${fila.comprobante.nombre}`}
                        />
                    )}
                    {fila.comprobante?.compartible && (
                        <AccionFila
                            etiqueta="Enviar al cliente"
                            icono={Send}
                            aria-label={`Enviar ${fila.comprobante.nombre} al cliente`}
                            onClick={() => envio.abrir(fila)}
                        />
                    )}
                    {(fila.guia !== null ||
                        (!fila.es_deuda_anterior &&
                            fila.cliente !== null &&
                            fila.estado !== 'devuelta')) && (
                        <AccionFila
                            etiqueta="Guía de remisión"
                            icono={Truck}
                            aria-label={`Guía de remisión de ${fila.nombre}`}
                            onClick={() => guia.abrir(fila)}
                        />
                    )}
                    {devuelve &&
                        fila.es_deuda_anterior &&
                        fila.estado === 'fiada' && (
                            <Confirmar
                                titulo="¿Anular la deuda?"
                                detalle={`${fila.cliente} dejará de deber ${formatearSoles(fila.saldo)}. Úsalo solo si se cargó mal.`}
                                accion="Anular deuda"
                                onConfirmar={() =>
                                    router.visit(anularDeuda(fila.id), {
                                        preserveScroll: true,
                                        preserveState: true,
                                    })
                                }
                            >
                                <AccionFila
                                    etiqueta="Anular deuda"
                                    icono={Ban}
                                    tono="peligro"
                                    aria-label={`Anular ${fila.nombre}`}
                                />
                            </Confirmar>
                        )}
                    {devuelve &&
                        !fila.es_deuda_anterior &&
                        fila.estado !== 'devuelta' && (
                            <AccionFila
                                etiqueta="Devolver o anular"
                                icono={Undo2}
                                tono="peligro"
                                aria-label={`Devolver ${fila.nombre}`}
                                onClick={() => devolucion.abrir(fila)}
                            />
                        )}
                </AccionesFila>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Ventas"
            descripcion="Historial de esta sucursal"
            acciones={
                <Button asChild>
                    <Link href={vender()}>
                        <CircleDollarSign /> Vender
                    </Link>
                </Button>
            }
        >
            <DataTable
                columnas={columnas}
                filas={ventas.data}
                claveFila={(fila) => fila.id}
                vacio="No se encontraron ventas."
                pagina={ventas}

                busqueda={{
                    etiqueta: 'Buscar por número o cliente',
                    valor: filtros.buscar,
                    onBuscar: (buscar) => filtrar({ buscar }),
                }}
                herramientas={
                    <>
                        {' '}
                        <Input
                            type="date"
                            className="w-auto"
                            aria-label="Fecha"
                            value={filtros.fecha}
                            onChange={(e) => filtrar({ fecha: e.target.value })}
                        />
                        <Filtro
                            etiqueta="Estado"
                            valor={filtros.filtro}
                            opciones={[
                                { valor: 'todas', etiqueta: 'Todas' },
                                { valor: 'fiadas', etiqueta: 'Por cobrar' },
                                {
                                    valor: 'devueltas',
                                    etiqueta: 'Con devolución',
                                },
                            ]}
                            onCambiar={(filtro) => filtrar({ filtro })}
                        />
                    </>
                }
            />
            {abierta && (
                <Modal
                    abierto={detalle.abierto}
                    onCerrar={detalle.cerrar}
                    icono={ReceiptText}
                    amplio
                    titulo={abierta.nombre}
                    descripcion={ESTADOS[abierta.estado].texto}
                >
                    <DetalleVenta venta={abierta} puedeAnular={devuelve} />
                </Modal>
            )}
            {devolucion.registro && (
                <Modal
                    abierto={devolucion.abierto}
                    onCerrar={devolucion.cerrar}
                    icono={Undo2}
                    titulo="Devolución"
                    descripcion={devolucion.registro.nombre}
                >
                    <FormularioDevolucion
                        venta={devolucion.registro}
                        metodos={metodos}
                        onCerrar={devolucion.cerrar}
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
                    descripcion={`Reparto de la ${guia.registro.nombre}${guia.registro.cliente ? ` a ${guia.registro.cliente}` : ''}`}
                >
                    <GuiaRemision
                        key={guia.registro.id}
                        fuente={{ tipo: 'venta', id: guia.registro.id }}
                        onCerrar={guia.cerrar}
                    />
                </Modal>
            )}
            {envio.registro?.comprobante && (
                <Modal
                    abierto={envio.abierto}
                    onCerrar={envio.cerrar}
                    icono={Send}
                    titulo="Enviar al cliente"
                    descripcion={envio.registro.comprobante.nombre}
                >
                    <EnviarComprobante
                        key={envio.registro.id}
                        venta={envio.registro.id}
                        onCerrar={envio.cerrar}
                    />
                </Modal>
            )}
        </Pagina>
    );
}

Ventas.layout = {
    breadcrumbs: [{ title: 'Ventas', href: index() }],
};

import { Link, router } from '@inertiajs/react';
import { CircleDollarSign, ReceiptText, Undo2 } from 'lucide-react';
import { Busqueda } from '@/components/shared/busqueda';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import { Filtro } from '@/components/shared/filtros';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Paginacion } from '@/components/shared/paginacion';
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

const ESTADOS = {
    pagada: { texto: 'Pagada', variante: 'default' },
    fiada: { texto: 'Fiada', variante: 'outline' },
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
    // Tras anular un abono, el detalle abierto debe mostrar los datos nuevos.
    const abierta =
        ventas.data.find(({ id }) => id === detalle.registro?.id) ??
        detalle.registro;

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(index({ query: { ...filtros, ...cambio } }), {
            preserveState: true,
        });

    const columnas: Columna<Venta>[] = [
        {
            clave: 'venta',
            titulo: 'Venta',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.nombre}</span>
                    <span className="block text-sm text-muted-foreground">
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
                    <span className="block text-sm text-muted-foreground">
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
                        />
                    )}
                </div>
            ),
        },
        {
            clave: 'total',
            titulo: 'Total',
            celda: (fila) => formatearSoles(fila.total),
            numerica: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <div className="flex flex-wrap justify-end gap-1">
                    <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Ver ${fila.nombre}`}
                        onClick={() => detalle.abrir(fila)}
                    >
                        Ver
                    </Button>
                    {!fila.es_deuda_anterior && (
                        <Button
                            variant="ghost"
                            size="sm"
                            aria-label={`Ticket de ${fila.nombre}`}
                            onClick={() => imprimir(ticket.url(fila.id))}
                        >
                            Ticket
                        </Button>
                    )}
                    {fila.comprobante?.pdf && (
                        <Button variant="ghost" size="sm" asChild>
                            <a
                                href={pdf.url(fila.id)}
                                target="_blank"
                                rel="noreferrer"
                                aria-label={`PDF de ${fila.comprobante.nombre}`}
                            >
                                PDF
                            </a>
                        </Button>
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
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    aria-label={`Anular ${fila.nombre}`}
                                >
                                    Anular
                                </Button>
                            </Confirmar>
                        )}
                    {devuelve &&
                        !fila.es_deuda_anterior &&
                        fila.estado !== 'devuelta' && (
                            <Button
                                variant="ghost"
                                size="sm"
                                aria-label={`Devolver ${fila.nombre}`}
                                onClick={() => devolucion.abrir(fila)}
                            >
                                Devolver
                            </Button>
                        )}
                </div>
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
            <div className="mb-4 flex flex-wrap gap-2">
                <Busqueda
                    valor={filtros.buscar}
                    etiqueta="Buscar por número o cliente"
                    onBuscar={(buscar) => filtrar({ buscar })}
                />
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
                        { valor: 'devueltas', etiqueta: 'Con devolución' },
                    ]}
                    onCambiar={(filtro) => filtrar({ filtro })}
                />
            </div>
            <DataTable
                columnas={columnas}
                filas={ventas.data}
                claveFila={(fila) => fila.id}
                vacio="No se encontraron ventas."
            />
            <Paginacion pagina={ventas} />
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
        </Pagina>
    );
}

Ventas.layout = {
    breadcrumbs: [{ title: 'Ventas', href: index() }],
};

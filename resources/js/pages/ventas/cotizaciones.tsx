import { Link, router } from '@inertiajs/react';
import {
    Ban,
    CircleDollarSign,
    ClipboardList,
    Eye,
    MessageCircle,
    Printer,
} from 'lucide-react';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import type { TonoEstado } from '@/components/shared/estado-comprobante';
import { Filtro } from '@/components/shared/filtros';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import {
    formatearCantidad,
    formatearDia,
    formatearFecha,
    formatearSoles,
} from '@/lib/formato';
import { imprimir as abrirImpresion } from '@/lib/imprimir';
import { index as vender } from '@/routes/pos';
import { anular, imprimir, index } from '@/routes/cotizaciones';
import type { Paginado } from '@/types/paginacion';

type Detalle = {
    id: number;
    descripcion: string;
    presentacion: string;
    cantidad: string;
    precio_unitario: string;
    descuento: string;
    total: string;
};

type Cotizacion = {
    id: number;
    numero: string;
    fecha: string;
    vence_el: string;
    estado: 'vigente' | 'vencida' | 'aceptada' | 'anulada';
    estado_nombre: string;
    cliente: string | null;
    celular: string | null;
    usuario: string;
    nota: string | null;
    total: string;
    venta: number | null;
    detalles: Detalle[];
};

type Filtros = { buscar: string; filtro: string };

const TONOS: Record<Cotizacion['estado'], TonoEstado> = {
    vigente: 'aviso',
    aceptada: 'exito',
    vencida: 'neutro',
    anulada: 'neutro',
};

/** El presupuesto en texto, para WhatsApp: cabe en un mensaje y se lee sin abrir nada. */
function mensaje(cotizacion: Cotizacion): string {
    return [
        `${cotizacion.cliente ? `Hola, ${cotizacion.cliente}.` : 'Hola.'} Te enviamos la cotización ${cotizacion.numero}:`,
        '',
        ...cotizacion.detalles.map(
            (detalle) =>
                `• ${formatearCantidad(detalle.cantidad)} ${detalle.presentacion} ${detalle.descripcion}: ${formatearSoles(detalle.total)}`,
        ),
        '',
        `Total: ${formatearSoles(cotizacion.total)}`,
        `Válida hasta el ${formatearDia(cotizacion.vence_el)}. Precios sujetos a stock disponible.`,
        ...(cotizacion.nota ? ['', cotizacion.nota] : []),
    ].join('\n');
}

export default function Cotizaciones({
    cotizaciones,
    filtros,
}: {
    cotizaciones: Paginado<Cotizacion>;
    filtros: Filtros;
}) {
    const detalle = useModal<Cotizacion>();

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(
            index({ query: { ...filtros, ...cambio, orden: ordenElegido() } }),
            { preserveState: true },
        );

    const columnas: Columna<Cotizacion>[] = [
        {
            clave: 'cotizacion',
            ordenable: true,
            titulo: 'Cotización',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.numero}</span>
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {formatearFecha(fila.fecha)} · {fila.usuario}
                    </span>
                </>
            ),
        },
        {
            clave: 'cliente',
            titulo: 'Cliente',
            celda: (fila) => fila.cliente ?? 'Sin cliente',
            secundaria: true,
        },
        {
            clave: 'vence',
            ordenable: true,
            titulo: 'Válida hasta',
            celda: (fila) => formatearDia(fila.vence_el),
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <EstadoComprobante
                    estado={fila.estado}
                    nombre={fila.estado_nombre}
                    tono={TONOS[fila.estado]}
                />
            ),
        },
        {
            clave: 'total',
            ordenable: true,
            titulo: 'Total',
            numerica: true,
            celda: (fila) => formatearSoles(fila.total),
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
                        aria-label={`Ver ${fila.numero}`}
                        onClick={() => detalle.abrir(fila)}
                    />
                    <AccionFila
                        etiqueta="Imprimir"
                        icono={Printer}
                        aria-label={`Imprimir ${fila.numero}`}
                        onClick={() => abrirImpresion(imprimir.url(fila.id))}
                    />
                    <AccionFila
                        etiqueta="Enviar por WhatsApp"
                        icono={MessageCircle}
                        externo={`https://wa.me/${fila.celular ?? ''}?text=${encodeURIComponent(mensaje(fila))}`}
                        aria-label={`Enviar ${fila.numero} por WhatsApp`}
                    />
                    {fila.estado === 'vigente' && (
                        <>
                            <AccionFila
                                etiqueta="Vender"
                                icono={CircleDollarSign}
                                aria-label={`Vender ${fila.numero}`}
                                onClick={() =>
                                    router.visit(
                                        vender({
                                            query: { cotizacion: fila.id },
                                        }),
                                    )
                                }
                            />
                            <Confirmar
                                titulo={`¿Anular ${fila.numero}?`}
                                detalle="Ya no se podrá convertir en venta. Queda en la lista como anulada."
                                accion="Anular"
                                onConfirmar={() =>
                                    router.post(
                                        anular.url(fila.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <AccionFila
                                    etiqueta="Anular"
                                    icono={Ban}
                                    tono="peligro"
                                    aria-label={`Anular ${fila.numero}`}
                                />
                            </Confirmar>
                        </>
                    )}
                </AccionesFila>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Cotizaciones"
            descripcion="Presupuestos de esta sucursal. Se arman en Vender."
            acciones={
                <Button asChild>
                    <Link href={vender()}>
                        <ClipboardList /> Nueva cotización
                    </Link>
                </Button>
            }
        >
            <DataTable
                columnas={columnas}
                filas={cotizaciones.data}
                claveFila={(fila) => fila.id}
                vacio="Todavía no hay cotizaciones. En Vender, arma el carrito y guárdalo como cotización."
                pagina={cotizaciones}
                busqueda={{
                    etiqueta: 'Buscar por número o cliente',
                    valor: filtros.buscar,
                    onBuscar: (buscar) => filtrar({ buscar }),
                }}
                herramientas={
                    <Filtro
                        etiqueta="Estado"
                        valor={filtros.filtro}
                        opciones={[
                            { valor: 'todas', etiqueta: 'Todas' },
                            { valor: 'vigentes', etiqueta: 'Vigentes' },
                            { valor: 'vencidas', etiqueta: 'Vencidas' },
                            { valor: 'vendidas', etiqueta: 'Vendidas' },
                            { valor: 'anuladas', etiqueta: 'Anuladas' },
                        ]}
                        onCambiar={(filtro) => filtrar({ filtro })}
                    />
                }
            />
            {detalle.registro && (
                <Modal
                    abierto={detalle.abierto}
                    onCerrar={detalle.cerrar}
                    icono={ClipboardList}
                    titulo={detalle.registro.numero}
                    descripcion={`${detalle.registro.cliente ?? 'Sin cliente'} · válida hasta el ${formatearDia(detalle.registro.vence_el)}`}
                >
                    <DetalleCotizacion cotizacion={detalle.registro} />
                </Modal>
            )}
        </Pagina>
    );
}

function DetalleCotizacion({ cotizacion }: { cotizacion: Cotizacion }) {
    return (
        <div className="min-h-0 space-y-4 overflow-y-auto px-6 pt-3 pb-6">
            <ul className="rounded-2xl bg-muted/50 px-4 py-1">
                {cotizacion.detalles.map((linea) => (
                    <li
                        key={linea.id}
                        className="flex items-start justify-between gap-4 py-3"
                    >
                        <div className="min-w-0">
                            <p className="font-medium">{linea.descripcion}</p>
                            <p className="text-sm text-muted-foreground">
                                {formatearCantidad(linea.cantidad)}{' '}
                                {linea.presentacion} ×{' '}
                                {formatearSoles(linea.precio_unitario)}
                                {Number(linea.descuento) > 0 &&
                                    ` · descuento ${formatearSoles(linea.descuento)}`}
                            </p>
                        </div>
                        <span className="shrink-0 tabular-nums">
                            {formatearSoles(linea.total)}
                        </span>
                    </li>
                ))}
            </ul>
            <p className="flex items-end justify-between gap-4">
                <span className="text-sm text-muted-foreground">Total</span>
                <span className="text-2xl font-semibold tabular-nums">
                    {formatearSoles(cotizacion.total)}
                </span>
            </p>
            {cotizacion.nota && (
                <p className="rounded-xl bg-muted/50 p-4 text-sm">
                    {cotizacion.nota}
                </p>
            )}
            {cotizacion.estado === 'aceptada' && cotizacion.venta && (
                <p className="text-sm text-muted-foreground">
                    Se vendió en la venta N.º {cotizacion.venta}.
                </p>
            )}
        </div>
    );
}

Cotizaciones.layout = {
    breadcrumbs: [{ title: 'Cotizaciones', href: index() }],
};

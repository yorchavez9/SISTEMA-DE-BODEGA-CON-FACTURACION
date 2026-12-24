import { Link, router } from '@inertiajs/react';
import {
    Ban,
    Banknote,
    Eye,
    HandCoins,
    Plus,
    ReceiptText,
    ShoppingBasket,
    ShoppingCart,
} from 'lucide-react';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { formatearDia, formatearSoles } from '@/lib/formato';
import { index, sugerido } from '@/routes/compras';
import type { Paginado } from '@/types/paginacion';
import {
    DetalleCompra,
    FormularioAnulacion,
    FormularioPago,
} from './detalle-compra';
import { RESULTADOS_SUNAT, tonoSunat } from './detalle-compra';
import type { Compra } from './detalle-compra';
import { FormularioCompra } from './formulario-compra';
import type { OpcionesCompra } from './formulario-compra';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

const ESTADOS = {
    pagada: { texto: 'Pagada', variante: 'default' },
    pendiente: { texto: 'Por pagar', variante: 'outline' },
    vencida: { texto: 'Vencida', variante: 'destructive' },
    anulada: { texto: 'Anulada', variante: 'secondary' },
} as const;

type Filtros = { buscar: string; filtro: string };

type Props = {
    compras: Paginado<Compra>;
    filtros: Filtros;
    resumen: { deuda: string; vencido: string };
    opciones: OpcionesCompra;
};

export default function Compras({
    compras,
    filtros,
    resumen,
    opciones,
}: Props) {
    const nueva = useModal();
    const detalle = useModal<Compra>();
    const pago = useModal<Compra>();
    const anulacion = useModal<Compra>();

    // Tras anular un pago, el detalle abierto debe mostrar los datos nuevos.
    const abierta =
        compras.data.find(({ id }) => id === detalle.registro?.id) ??
        detalle.registro;

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(
            index({ query: { ...filtros, ...cambio, orden: ordenElegido() } }),
            {
                preserveState: true,
            },
        );

    const columnas: Columna<Compra>[] = [
        {
            clave: 'documento',
            ordenable: true,
            titulo: 'Compra',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.proveedor}</span>
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {fila.documento} · {formatearDia(fila.fecha)}
                    </span>
                    {fila.sunat && (
                        <span className="mt-1 block">
                            <EstadoComprobante
                                estado={fila.sunat.resultado}
                                nombre={
                                    RESULTADOS_SUNAT[fila.sunat.resultado]
                                        .nombre
                                }
                                tono={tonoSunat(fila.sunat)}
                            />
                        </span>
                    )}
                </>
            ),
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <>
                    <Badge variant={ESTADOS[fila.estado].variante}>
                        {ESTADOS[fila.estado].texto}
                    </Badge>
                    {fila.vence_el && Number(fila.saldo) > 0 && (
                        <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                            Vence {formatearDia(fila.vence_el)}
                        </span>
                    )}
                </>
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
            clave: 'saldo',
            ordenable: true,
            titulo: 'Falta pagar',
            celda: (fila) => formatearSoles(fila.saldo),
            numerica: true,
            secundaria: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    {Number(fila.saldo) > 0 && (
                        <AccionFila
                            etiqueta="Pagar"
                            icono={HandCoins}
                            tono="principal"
                            aria-label={`Pagar ${fila.documento}`}
                            onClick={() => pago.abrir(fila)}
                        />
                    )}
                    <AccionFila
                        etiqueta="Ver detalle"
                        icono={Eye}
                        aria-label={`Ver ${fila.documento}`}
                        onClick={() => detalle.abrir(fila)}
                    />
                    {fila.estado !== 'anulada' && (
                        <AccionFila
                            etiqueta="Anular"
                            icono={Ban}
                            tono="peligro"
                            aria-label={`Anular ${fila.documento}`}
                            onClick={() => anulacion.abrir(fila)}
                        />
                    )}
                </AccionesFila>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Compras"
            descripcion="Mercadería que entró a esta sucursal y lo que debes"
            acciones={
                <>
                    <Button variant="outline" asChild>
                        <Link href={sugerido()}>
                            <ShoppingCart /> Pedido sugerido
                        </Link>
                    </Button>
                    <Button onClick={() => nueva.abrir()}>
                        <Plus /> Nueva compra
                    </Button>
                </>
            }
        >
            <dl className="mb-6 grid gap-3 sm:grid-cols-2">
                {[
                    ['Por pagar a proveedores', resumen.deuda],
                    ['Vencido', resumen.vencido],
                ].map(([titulo, valor]) => (
                    <div key={titulo} className="panel p-4">
                        <dt className="text-sm text-muted-foreground">
                            {titulo}
                        </dt>
                        <dd className="text-2xl font-semibold tabular-nums">
                            {formatearSoles(valor)}
                        </dd>
                    </div>
                ))}
            </dl>
            <DataTable
                columnas={columnas}
                filas={compras.data}
                claveFila={(fila) => fila.id}
                vacio="No se encontraron compras."
                pagina={compras}

                busqueda={{
                    etiqueta: 'Buscar por proveedor o número',
                    valor: filtros.buscar,
                    onBuscar: (buscar) => filtrar({ buscar }),
                }}
                herramientas={
                    <>
                        {' '}
                        <Filtro
                            etiqueta="Estado"
                            valor={filtros.filtro}
                            opciones={[
                                { valor: 'todas', etiqueta: 'Todas' },
                                { valor: 'por-pagar', etiqueta: 'Por pagar' },
                                { valor: 'vencidas', etiqueta: 'Vencidas' },
                                { valor: 'anuladas', etiqueta: 'Anuladas' },
                            ]}
                            onCambiar={(filtro) => filtrar({ filtro })}
                        />
                    </>
                }
            />
            <Modal
                abierto={nueva.abierto}
                onCerrar={nueva.cerrar}
                icono={ShoppingBasket}
                amplio
                titulo="Nueva compra"
                descripcion="Al registrarla, la mercadería entra al stock"
            >
                <FormularioCompra opciones={opciones} onCerrar={nueva.cerrar} />
            </Modal>
            {abierta && (
                <Modal
                    abierto={detalle.abierto}
                    onCerrar={detalle.cerrar}
                    icono={ReceiptText}
                    amplio
                    titulo={abierta.documento}
                    descripcion={abierta.proveedor}
                >
                    <DetalleCompra compra={abierta} />
                </Modal>
            )}
            {pago.registro && (
                <Modal
                    abierto={pago.abierto}
                    onCerrar={pago.cerrar}
                    icono={Banknote}
                    titulo="Pagar compra"
                    descripcion={`${pago.registro.documento} · ${pago.registro.proveedor}`}
                >
                    <FormularioPago
                        compra={pago.registro}
                        metodos={opciones.metodos}
                        caja={opciones.caja}
                        onCerrar={pago.cerrar}
                    />
                </Modal>
            )}
            {anulacion.registro && (
                <Modal
                    abierto={anulacion.abierto}
                    onCerrar={anulacion.cerrar}
                    icono={Ban}
                    titulo="Anular compra"
                    descripcion={`${anulacion.registro.documento} · ${anulacion.registro.proveedor}`}
                >
                    <FormularioAnulacion
                        compra={anulacion.registro}
                        onCerrar={anulacion.cerrar}
                    />
                </Modal>
            )}
        </Pagina>
    );
}

Compras.layout = {
    breadcrumbs: [{ title: 'Compras', href: index() }],
};

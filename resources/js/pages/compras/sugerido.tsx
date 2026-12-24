import { router } from '@inertiajs/react';
import { Copy, MessageCircle, Printer } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import type { TonoEstado } from '@/components/shared/estado-comprobante';
import { Filtro } from '@/components/shared/filtros';
import { Indicador } from '@/components/shared/indicador';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
import { formatearCantidad, formatearSoles } from '@/lib/formato';
import { imprimir as abrirImpresion } from '@/lib/imprimir';
import { copiar } from '@/lib/portapapeles';
import { index as compras, sugerido } from '@/routes/compras';
import { imprimir } from '@/routes/compras/sugerido';

type Urgencia = 'agotado' | 'urgente' | 'bajo_minimo' | 'reponer';

type Sugerido = {
    producto_id: number;
    producto: string;
    codigo: string;
    unidad: string;
    stock: string;
    minimo: string;
    por_dia: string;
    alcanza: number | null;
    urgencia: Urgencia;
    pedir: string;
    presentacion: string | null;
    paquetes: string | null;
    proveedor_id: number | null;
    proveedor: string | null;
    celular: string | null;
    /** Nulo sin permiso para ver costos, o sin compras anteriores. */
    costo: string | null;
    importe: string | null;
};

type Props = {
    sucursal: string;
    filtros: { periodo: number; cobertura: number };
    periodos: number[];
    coberturas: number[];
    productos: Sugerido[];
};

const URGENCIAS: Record<Urgencia, { texto: string; tono: TonoEstado }> = {
    agotado: { texto: 'Agotado', tono: 'peligro' },
    urgente: { texto: 'Se acaba pronto', tono: 'aviso' },
    bajo_minimo: { texto: 'Bajo el mínimo', tono: 'aviso' },
    reponer: { texto: 'Reponer', tono: 'neutro' },
};

const TODOS = 'todos';
const SIN_PROVEEDOR = 'sin';

/** «1 Caja x 12» si se compra por presentación; si no, «12 Unidad». */
const cantidadAPedir = (fila: Sugerido) =>
    fila.paquetes !== null
        ? `${formatearCantidad(fila.paquetes)} ${fila.presentacion}`
        : `${formatearCantidad(fila.pedir)} ${fila.unidad}`;

function mensaje(proveedor: string, filas: Sugerido[]): string {
    return [
        `Hola, ${proveedor}. Quisiera hacer este pedido:`,
        '',
        ...filas.map((fila) => `• ${fila.producto}: ${cantidadAPedir(fila)}`),
        '',
        'Gracias.',
    ].join('\n');
}

export default function PedidoSugerido({
    sucursal,
    filtros,
    periodos,
    coberturas,
    productos,
}: Props) {
    const [proveedor, setProveedor] = useState(TODOS);
    const conCostos = productos.some(({ costo }) => costo !== null);

    const proveedores = [
        ...new Map(
            productos
                .filter(({ proveedor_id }) => proveedor_id !== null)
                .map(({ proveedor_id, proveedor: nombre }) => [
                    String(proveedor_id),
                    nombre ?? '',
                ]),
        ),
    ].sort(([, a], [, b]) => a.localeCompare(b));

    const visibles = productos.filter((fila) =>
        proveedor === TODOS
            ? true
            : proveedor === SIN_PROVEEDOR
              ? fila.proveedor_id === null
              : String(fila.proveedor_id) === proveedor,
    );
    const elegido =
        proveedor !== TODOS && proveedor !== SIN_PROVEEDOR
            ? (visibles[0] ?? null)
            : null;
    const importe = visibles.reduce(
        (suma, { importe: valor }) =>
            suma + Math.round(Number(valor ?? 0) * 100),
        0,
    );

    const recalcular = (cambio: Partial<Props['filtros']>) =>
        router.visit(sugerido({ query: { ...filtros, ...cambio } }), {
            preserveState: true,
            preserveScroll: true,
        });

    const columnas: Columna<Sugerido>[] = [
        {
            clave: 'producto',
            titulo: 'Producto',
            ordenable: true,
            valor: (fila) => fila.producto,
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.producto}</span>
                    <span className="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <EstadoComprobante
                            estado={fila.urgencia}
                            nombre={URGENCIAS[fila.urgencia].texto}
                            tono={URGENCIAS[fila.urgencia].tono}
                        />
                        {fila.codigo}
                    </span>
                </>
            ),
        },
        {
            clave: 'proveedor',
            titulo: 'Proveedor',
            ordenable: true,
            secundaria: true,
            valor: (fila) => fila.proveedor ?? '',
            celda: (fila) =>
                fila.proveedor ?? (
                    <span className="text-muted-foreground">
                        Sin compras anteriores
                    </span>
                ),
        },
        {
            clave: 'stock',
            titulo: 'Hay',
            numerica: true,
            ordenable: true,
            valor: (fila) => Number(fila.stock),
            celda: (fila) => (
                <>
                    {formatearCantidad(fila.stock)}
                    {Number(fila.minimo) > 0 && (
                        <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                            mín. {formatearCantidad(fila.minimo)}
                        </span>
                    )}
                </>
            ),
        },
        {
            clave: 'por_dia',
            titulo: 'Vende al día',
            numerica: true,
            ordenable: true,
            secundaria: true,
            valor: (fila) => Number(fila.por_dia),
            celda: (fila) =>
                Number(fila.por_dia) > 0
                    ? formatearCantidad(fila.por_dia)
                    : 'Sin ventas',
        },
        {
            clave: 'alcanza',
            titulo: 'Alcanza para',
            numerica: true,
            ordenable: true,
            valor: (fila) => fila.alcanza ?? Number.MAX_SAFE_INTEGER,
            celda: (fila) =>
                fila.alcanza === null
                    ? '—'
                    : fila.alcanza === 1
                      ? '1 día'
                      : `${fila.alcanza} días`,
        },
        {
            clave: 'pedir',
            titulo: 'Pedir',
            numerica: true,
            prioridad: 1,
            valor: (fila) => Number(fila.pedir),
            celda: (fila) => (
                <>
                    <span className="font-semibold text-primary-texto">
                        {cantidadAPedir(fila)}
                    </span>
                    {fila.paquetes !== null && (
                        <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                            {formatearCantidad(fila.pedir)} {fila.unidad}
                        </span>
                    )}
                </>
            ),
        },
        ...(conCostos
            ? [
                  {
                      clave: 'importe',
                      titulo: 'Costo estimado',
                      numerica: true,
                      ordenable: true,
                      secundaria: true,
                      valor: (fila: Sugerido) => Number(fila.importe ?? 0),
                      celda: (fila: Sugerido) =>
                          fila.importe !== null ? (
                              <>
                                  {formatearSoles(fila.importe)}
                                  <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                                      {formatearSoles(fila.costo ?? 0)} c/u
                                  </span>
                              </>
                          ) : (
                              '—'
                          ),
                  },
              ]
            : []),
    ];

    const urgentes = productos.filter(({ urgencia }) =>
        ['agotado', 'urgente'].includes(urgencia),
    ).length;

    return (
        <Pagina
            titulo="Pedido sugerido"
            descripcion={`${sucursal} · según lo vendido en los últimos ${filtros.periodo} días`}
        >
            <div className="space-y-6">
                <div className="grid gap-4 sm:grid-cols-3">
                    <Indicador
                        titulo="Productos por pedir"
                        valor={productos.length}
                        detalle={`Para cubrir ${filtros.cobertura} días de venta`}
                    />
                    <Indicador
                        titulo="Agotados o por acabarse"
                        valor={urgentes}
                        detalle="Se acaban en menos de 3 días"
                    />
                    {conCostos && (
                        <Indicador
                            titulo="Costo estimado"
                            valor={formatearSoles(importe / 100)}
                            detalle={
                                proveedor === TODOS
                                    ? 'Con el último costo de compra'
                                    : 'De la selección actual'
                            }
                        />
                    )}
                </div>

                <DataTable
                    columnas={columnas}
                    filas={visibles}
                    claveFila={(fila) => fila.producto_id}
                    porPagina={50}
                    vacio={
                        productos.length === 0
                            ? 'No hace falta comprar nada: el stock cubre los días elegidos.'
                            : 'Este proveedor no tiene productos por pedir.'
                    }
                    busqueda={{ etiqueta: 'Buscar producto' }}
                    herramientas={
                        <>
                            <Filtro
                                etiqueta="Proveedor"
                                valor={proveedor}
                                opciones={[
                                    {
                                        valor: TODOS,
                                        etiqueta: 'Todos los proveedores',
                                    },
                                    ...proveedores.map(([valor, etiqueta]) => ({
                                        valor,
                                        etiqueta,
                                    })),
                                    {
                                        valor: SIN_PROVEEDOR,
                                        etiqueta: 'Sin proveedor',
                                    },
                                ]}
                                onCambiar={setProveedor}
                            />
                            <Filtro
                                etiqueta="Ventas de"
                                valor={String(filtros.periodo)}
                                opciones={periodos.map((dias) => ({
                                    valor: String(dias),
                                    etiqueta: `Ventas de ${dias} días`,
                                }))}
                                onCambiar={(valor) =>
                                    recalcular({ periodo: Number(valor) })
                                }
                            />
                            <Filtro
                                etiqueta="Cubrir"
                                valor={String(filtros.cobertura)}
                                opciones={coberturas.map((dias) => ({
                                    valor: String(dias),
                                    etiqueta: `Cubrir ${dias} días`,
                                }))}
                                onCambiar={(valor) =>
                                    recalcular({ cobertura: Number(valor) })
                                }
                            />
                        </>
                    }
                    acciones={
                        elegido && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={async () => {
                                        const copiado = await copiar(
                                            mensaje(
                                                elegido.proveedor ?? '',
                                                visibles,
                                            ),
                                        );

                                        if (copiado) {
                                            toast.success('Pedido copiado.');
                                        } else {
                                            toast.error('No se pudo copiar.');
                                        }
                                    }}
                                >
                                    <Copy /> Copiar
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        abrirImpresion(
                                            imprimir.url({
                                                query: {
                                                    ...filtros,
                                                    proveedor:
                                                        elegido.proveedor_id,
                                                },
                                            }),
                                        )
                                    }
                                >
                                    <Printer /> Imprimir
                                </Button>
                                <Button asChild>
                                    <a
                                        href={`https://wa.me/${elegido.celular ?? ''}?text=${encodeURIComponent(mensaje(elegido.proveedor ?? '', visibles))}`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <MessageCircle /> WhatsApp
                                    </a>
                                </Button>
                            </>
                        )
                    }
                />
                <p className="text-sm text-muted-foreground">
                    Se calcula con lo vendido cada día por los días a cubrir,
                    sin bajar del stock mínimo ni pasar del máximo. El
                    proveedor, la presentación y el costo salen de la última
                    compra de cada producto. Elige un proveedor para enviarle el
                    pedido.
                </p>
            </div>
        </Pagina>
    );
}

PedidoSugerido.layout = {
    breadcrumbs: [
        { title: 'Compras', href: compras() },
        { title: 'Pedido sugerido', href: sugerido() },
    ],
};

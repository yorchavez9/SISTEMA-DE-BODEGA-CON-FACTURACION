import { Deferred, Link, router, useForm } from '@inertiajs/react';
import {
    CircleAlert,
    CloudDownload,
    Hourglass,
    PlugZap,
    RefreshCw,
} from 'lucide-react';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import type { TonoEstado } from '@/components/shared/estado-comprobante';
import { Filtro } from '@/components/shared/filtros';
import { Indicador } from '@/components/shared/indicador';
import { Pagina } from '@/components/shared/pagina';
import { Vacio } from '@/components/shared/vacio';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { formatearDia, formatearSoles } from '@/lib/formato';
import { conciliar, index as compras } from '@/routes/compras';
import { pedir } from '@/routes/compras/conciliar';
import { index as empresas } from '@/routes/configuracion/empresas';

type Situacion = 'falta' | 'diferencia' | 'no_esta' | 'coincide';

type Fila = {
    situacion: Situacion;
    tipo: string;
    documento: string;
    proveedor: string;
    ruc: string;
    fecha: string;
    moneda: string;
    total_sunat: string | null;
    total_sistema: string | null;
    compra_id: number | null;
    sucursal: string | null;
};

type Conciliacion =
    | { estado: 'sin_conexion' | 'sin_pedir' }
    | { estado: 'error'; mensaje: string }
    | { estado: 'preparando'; ticket: string; pedido_el: string | null }
    | {
          estado: 'fallida';
          mensaje: string | null;
          ticket: string;
          pedido_el: string | null;
      }
    | {
          estado: 'lista';
          ticket?: string;
          pedido_el?: string | null;
          resumen: {
              coincide: number;
              falta: number;
              diferencia: number;
              no_esta: number;
              igv_sin_registrar: string;
          };
          filas: Fila[];
      };

type Props = {
    periodo: string;
    periodos: { valor: string; etiqueta: string }[];
    conciliacion?: Conciliacion;
};

const SITUACIONES: Record<
    Situacion,
    { texto: string; tono: TonoEstado; ayuda: string }
> = {
    falta: {
        texto: 'Falta registrar',
        tono: 'peligro',
        ayuda: 'SUNAT la tiene y aquí no está.',
    },
    diferencia: {
        texto: 'Otro monto',
        tono: 'aviso',
        ayuda: 'Está en los dos, con distinto total.',
    },
    no_esta: {
        texto: 'SUNAT no la tiene',
        tono: 'info',
        ayuda: 'Revisa la serie y el número, o pídele al proveedor que la emita.',
    },
    coincide: {
        texto: 'Coincide',
        tono: 'exito',
        ayuda: 'Igual en los dos.',
    },
};

const TIPOS: Record<string, string> = {
    '01': 'Factura',
    '03': 'Boleta',
    '07': 'Nota de crédito',
    '08': 'Nota de débito',
    '12': 'Ticket',
};

export default function ConciliarSunat({
    periodo,
    periodos,
    conciliacion,
}: Props) {
    const elegir = (valor: string) =>
        router.visit(conciliar({ query: { periodo: valor } }), {
            preserveScroll: true,
        });

    return (
        <Pagina
            titulo="Conciliar con SUNAT"
            descripcion="Tus compras del mes frente a los comprobantes que tus proveedores emitieron a tu RUC (SIRE)."
            acciones={
                <Filtro
                    etiqueta="Mes"
                    valor={periodo}
                    opciones={periodos}
                    onCambiar={elegir}
                />
            }
        >
            <Deferred data="conciliacion" fallback={<Cargando />}>
                <Contenido periodo={periodo} conciliacion={conciliacion} />
            </Deferred>
        </Pagina>
    );
}

function Contenido({
    periodo,
    conciliacion,
}: {
    periodo: string;
    conciliacion?: Conciliacion;
}) {
    if (!conciliacion) {
        return <Cargando />;
    }

    switch (conciliacion.estado) {
        case 'sin_conexion':
            return (
                <Vacio icono={PlugZap}>
                    <p>
                        La lista de SUNAT llega por la API de facturación.
                        Primero conéctala.
                    </p>
                    <Button asChild variant="secondary" className="mt-4">
                        <Link href={empresas()}>Ir a Configuración</Link>
                    </Button>
                </Vacio>
            );
        case 'sin_pedir':
            return (
                <Vacio icono={CloudDownload}>
                    <p>
                        Aún no se pidió a SUNAT la lista de este mes. Suele
                        tardar unos minutos.
                    </p>
                    <Pedir periodo={periodo} className="mt-4" />
                </Vacio>
            );
        case 'preparando':
            return (
                <Vacio icono={Hourglass}>
                    <p>
                        SUNAT está preparando la lista
                        {conciliacion.ticket &&
                            ` (ticket ${conciliacion.ticket})`}
                        . Revisa en unos minutos.
                    </p>
                    <Revisar className="mt-4" />
                </Vacio>
            );
        case 'fallida':
            return (
                <Vacio icono={CircleAlert}>
                    <p>
                        SUNAT no pudo preparar la lista
                        {conciliacion.mensaje && `: ${conciliacion.mensaje}`}.
                    </p>
                    <Pedir periodo={periodo} className="mt-4" otraVez />
                </Vacio>
            );
        case 'error':
            return (
                <Vacio icono={CircleAlert}>
                    <p>{conciliacion.mensaje}</p>
                    <Revisar className="mt-4" />
                </Vacio>
            );
        case 'lista':
            return <Resultado periodo={periodo} conciliacion={conciliacion} />;
    }
}

function Resultado({
    periodo,
    conciliacion,
}: {
    periodo: string;
    conciliacion: Extract<Conciliacion, { estado: 'lista' }>;
}) {
    const { resumen, filas } = conciliacion;

    const columnas: Columna<Fila>[] = [
        {
            clave: 'documento',
            titulo: 'Comprobante',
            valor: (fila) => `${fila.documento} ${fila.proveedor} ${fila.ruc}`,
            celda: (fila) => (
                <>
                    <span className="font-medium tabular-nums">
                        {TIPOS[fila.tipo] ?? fila.tipo} {fila.documento}
                    </span>
                    <span className="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <EstadoComprobante
                            estado={fila.situacion}
                            nombre={SITUACIONES[fila.situacion].texto}
                            tono={SITUACIONES[fila.situacion].tono}
                        />
                        {formatearDia(fila.fecha)}
                    </span>
                </>
            ),
        },
        {
            clave: 'proveedor',
            titulo: 'Proveedor',
            secundaria: true,
            valor: (fila) => fila.proveedor,
            celda: (fila) => (
                <>
                    <span className="block">{fila.proveedor}</span>
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {fila.ruc}
                        {fila.sucursal && ` · ${fila.sucursal}`}
                    </span>
                </>
            ),
        },
        {
            clave: 'sunat',
            titulo: 'En SUNAT',
            numerica: true,
            valor: (fila) => Number(fila.total_sunat ?? 0),
            celda: (fila) =>
                fila.total_sunat === null ? (
                    <span className="text-muted-foreground">—</span>
                ) : fila.moneda === 'PEN' ? (
                    formatearSoles(fila.total_sunat)
                ) : (
                    `${fila.moneda} ${fila.total_sunat}`
                ),
        },
        {
            clave: 'sistema',
            titulo: 'Registrada',
            numerica: true,
            valor: (fila) => Number(fila.total_sistema ?? 0),
            celda: (fila) =>
                fila.total_sistema === null ? (
                    <span className="text-muted-foreground">—</span>
                ) : (
                    formatearSoles(fila.total_sistema)
                ),
        },
    ];

    return (
        <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Indicador
                    titulo="Falta registrar"
                    valor={resumen.falta}
                    detalle={
                        resumen.falta > 0
                            ? `IGV de esas compras: ${formatearSoles(resumen.igv_sin_registrar)}`
                            : 'SUNAT no tiene compras que falten aquí'
                    }
                />
                <Indicador
                    titulo="Con otro monto"
                    valor={resumen.diferencia}
                    detalle={SITUACIONES.diferencia.ayuda}
                />
                <Indicador
                    titulo="SUNAT no las tiene"
                    valor={resumen.no_esta}
                    detalle="Registradas aquí, no en SUNAT"
                />
                <Indicador
                    titulo="Coinciden"
                    valor={resumen.coincide}
                    detalle={SITUACIONES.coincide.ayuda}
                />
            </div>

            <DataTable
                columnas={columnas}
                filas={filas}
                claveFila={(fila) =>
                    `${fila.situacion}-${fila.ruc}-${fila.tipo}-${fila.documento}`
                }
                porPagina={50}
                vacio="Ni SUNAT ni este sistema tienen compras con comprobante en este mes."
                busqueda={{ etiqueta: 'Buscar comprobante o proveedor' }}
                acciones={
                    <Pedir periodo={periodo} otraVez variante="secondary" />
                }
            />

            <p className="text-sm text-muted-foreground">
                Compras con factura, boleta o ticket de todas las sucursales.
                Para registrar lo que falta, ve a{' '}
                <Link
                    href={compras()}
                    className="font-medium text-foreground underline-offset-4 hover:underline"
                >
                    Registro de compras
                </Link>
                . Lo registrado aquí se ve al momento; lo de SUNAT, cuando
                vuelves a pedir la lista.
            </p>
        </div>
    );
}

function Pedir({
    periodo,
    otraVez = false,
    variante = 'default',
    className,
}: {
    periodo: string;
    otraVez?: boolean;
    variante?: 'default' | 'secondary';
    className?: string;
}) {
    const { post, processing } = useForm({ periodo });

    return (
        <Button
            variant={variante}
            className={className}
            disabled={processing}
            onClick={() => post(pedir().url, { preserveScroll: true })}
        >
            <CloudDownload />
            {otraVez ? 'Pedir de nuevo a SUNAT' : 'Pedir la lista a SUNAT'}
        </Button>
    );
}

function Revisar({ className }: { className?: string }) {
    return (
        <Button
            variant="secondary"
            className={className}
            onClick={() =>
                router.reload({
                    only: ['conciliacion'],
                    reset: ['conciliacion'],
                })
            }
        >
            <RefreshCw /> Revisar ahora
        </Button>
    );
}

function Cargando() {
    return (
        <div className="space-y-4" aria-busy="true">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {Array.from({ length: 4 }, (_, indice) => (
                    <Skeleton key={indice} className="h-24 rounded-2xl" />
                ))}
            </div>
            <Skeleton className="h-64 rounded-2xl" />
            <span className="sr-only">Consultando a SUNAT…</span>
        </div>
    );
}

ConciliarSunat.layout = {
    breadcrumbs: [
        { title: 'Compras', href: compras() },
        { title: 'Conciliar con SUNAT', href: conciliar() },
    ],
};

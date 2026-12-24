import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Banknote,
    CalendarClock,
    ChartColumn,
    CircleDollarSign,
    FileWarning,
    HandCoins,
    PackageMinus,
    Receipt,
    ReceiptText,
    Scale,
    ShieldAlert,
    ShoppingBasket,
    Sparkles,
    Store,
    TrendingUp,
    TriangleAlert,
    Users,
    Wallet,
    Zap,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Children, isValidElement, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { Vacio } from '@/components/shared/vacio';
import { PrimerosPasos } from '@/components/tablero/primeros-pasos';
import type { PasoInicial } from '@/components/tablero/primeros-pasos';
import { IndicadorEnVivo, useEnVivo } from '@/components/tablero/en-vivo';
import {
    COMPARACION,
    FiltrosTablero,
} from '@/components/tablero/filtros-tablero';
import {
    AnilloMargen,
    colorDe,
    ESTADOS_SUNAT,
    GraficoBarras,
    GraficoSunat,
    GraficoVentas,
} from '@/components/tablero/graficos';
import {
    ListaProporcional,
    Tarjeta,
    Variacion,
} from '@/components/tablero/tarjeta';
import type { FiltrosPanel, Panel } from '@/components/tablero/tipos';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearDia, formatearFecha, formatearSoles } from '@/lib/formato';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as caja } from '@/routes/caja';
import { index as clientes } from '@/routes/clientes';
import { index as compras } from '@/routes/compras';
import { index as comprobantes } from '@/routes/comprobantes';
import { index as fiados } from '@/routes/fiados';
import { index as inventario } from '@/routes/inventario';
import { index as vender } from '@/routes/pos';
import { index as reportes } from '@/routes/reportes';
import { edit as seguridad } from '@/routes/security';
import { index as vencimientos } from '@/routes/vencimientos';
import { index as ventas } from '@/routes/ventas';

type DashboardProps = {
    cola: { activa: boolean; ultimo_latido: string | null } | null;
    panel: Panel | null;
    sin_respaldo: boolean;
    sin_doble_factor: boolean;
    primeros_pasos: PasoInicial[] | null;
};

const NOMBRE_PERIODO: Record<FiltrosPanel['periodo'], string> = {
    hoy: 'Hoy',
    ayer: 'Ayer',
    semana: 'Esta semana',
    mes: 'Este mes',
    anio: 'Este año',
    personalizado: '',
};

const hora = new Intl.DateTimeFormat('es-PE', {
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'America/Lima',
});

const fechaLarga = new Intl.DateTimeFormat('es-PE', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    timeZone: 'America/Lima',
});

function saludo(): string {
    const ahora = Number(
        new Intl.DateTimeFormat('es-PE', {
            hour: 'numeric',
            hourCycle: 'h23',
            timeZone: 'America/Lima',
        }).format(new Date()),
    );

    return ahora < 12
        ? 'Buenos días'
        : ahora < 19
          ? 'Buenas tardes'
          : 'Buenas noches';
}

const diaCorto = new Intl.DateTimeFormat('es-PE', {
    day: 'numeric',
    month: 'short',
    timeZone: 'America/Lima',
});

/** Cuándo pasó, corto: "hoy 14:05", "ayer 09:10" o "22 dic. 18:34". */
function momento(fecha: string): string {
    const dia = new Date(fecha);
    const ayer = new Date();
    ayer.setDate(ayer.getDate() - 1);
    const cuando =
        dia.toDateString() === new Date().toDateString()
            ? 'hoy'
            : dia.toDateString() === ayer.toDateString()
              ? 'ayer'
              : diaCorto.format(dia);

    return `${cuando} ${hora.format(dia)}`;
}

const SPAN: Record<number, string> = {
    3: 'lg:col-span-3',
    4: 'lg:col-span-4',
    5: 'lg:col-span-5',
    6: 'lg:col-span-6',
    7: 'lg:col-span-7',
    8: 'lg:col-span-8',
    12: 'lg:col-span-12',
};

/**
 * Una franja del panel. Los bloques que el usuario no ve no dejan huecos:
 * con todos se usan los pesos pedidos; si faltan, se reparte parejo.
 */
function Fila({ pesos, children }: { pesos: number[]; children: ReactNode }) {
    const visibles = Children.toArray(children).filter(
        isValidElement,
    ) as ReactElement<{ className?: string }>[];

    if (visibles.length === 0) {
        return null;
    }

    const reparto =
        visibles.length === pesos.length
            ? pesos
            : Array(visibles.length).fill(12 / visibles.length);

    return (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-12">
            {visibles.map((bloque, indice) => (
                <div
                    key={indice}
                    className={cn(
                        'flex min-w-0 *:flex-1',
                        SPAN[reparto[indice]] ?? 'lg:col-span-4',
                        // En tableta, el que queda solo ocupa todo el ancho.
                        visibles.length % 2 === 1 &&
                            indice === visibles.length - 1 &&
                            'md:col-span-2',
                    )}
                >
                    {bloque}
                </div>
            ))}
        </div>
    );
}

function Cifra({
    etiqueta,
    valor,
    detalle,
}: {
    etiqueta: string;
    valor: string;
    detalle?: string;
}) {
    return (
        <div className="min-w-0">
            <p className="text-xs text-muted-foreground">{etiqueta}</p>
            <p className="mt-0.5 truncate text-lg font-semibold tracking-tight tabular-nums">
                {valor}
            </p>
            {detalle && (
                <p className="text-xs text-muted-foreground">{detalle}</p>
            )}
        </div>
    );
}

/** El bloque principal: cuánto se vendió, cómo va contra antes y su evolución. */
function Ventas({ panel }: { panel: Panel }) {
    const resumen = panel.ventas!;
    const { periodo } = panel.filtros;
    const nombre =
        NOMBRE_PERIODO[periodo] ||
        `Del ${formatearDia(panel.periodo.desde)} al ${formatearDia(panel.periodo.hasta)}`;

    return (
        <Tarjeta
            titulo={resumen.propias ? 'Mis ventas' : 'Ventas'}
            icono={TrendingUp}
            enlace={resumen.propias ? ventas() : reportes('ventas')}
            accion={resumen.propias ? 'Ver mis ventas' : 'Ver reporte'}
            extra={
                <span className="text-xs text-muted-foreground">{nombre}</span>
            }
            className="gap-5"
        >
            <div className="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
                <div className="min-w-0">
                    <p className="text-4xl font-semibold tracking-tight tabular-nums sm:text-5xl">
                        {formatearSoles(resumen.total)}
                    </p>
                    <Variacion
                        valor={resumen.variacion}
                        comparacion={COMPARACION[periodo]}
                        className="mt-2"
                    />
                </div>
                <div className="grid grid-cols-2 gap-x-8 gap-y-3 sm:grid-cols-3">
                    <Cifra
                        etiqueta="Ventas"
                        valor={String(resumen.cantidad)}
                        detalle={`${resumen.cantidad_anterior} antes`}
                    />
                    <Cifra
                        etiqueta="Ticket promedio"
                        valor={
                            resumen.ticket
                                ? formatearSoles(resumen.ticket)
                                : '—'
                        }
                    />
                    {panel.compras && (
                        <Cifra
                            etiqueta="Compras"
                            valor={formatearSoles(panel.compras.total)}
                            detalle={`${panel.compras.cantidad} ${panel.compras.cantidad === 1 ? 'compra' : 'compras'}`}
                        />
                    )}
                </div>
            </div>
            {panel.serie && (
                <div className="-mx-1">
                    <GraficoVentas serie={panel.serie} />
                    <div className="mt-2 flex gap-4 px-1 text-xs text-muted-foreground">
                        <span className="inline-flex items-center gap-1.5">
                            <span className="size-2 rounded-full bg-chart-1" />{' '}
                            Ventas
                        </span>
                        {panel.serie.compras && (
                            <span className="inline-flex items-center gap-1.5">
                                <span className="h-0.5 w-3 rounded-full bg-chart-2" />{' '}
                                Compras
                            </span>
                        )}
                    </div>
                </div>
            )}
        </Tarjeta>
    );
}

/** Hoy, la semana, el mes y el año de un vistazo, sin cambiar el filtro. */
function Ritmo({ panel }: { panel: Panel }) {
    const { pulso } = panel.ventas!;
    const tramos = [
        { clave: 'hoy', nombre: 'Hoy', valor: pulso.hoy },
        { clave: 'semana', nombre: 'Semana', valor: pulso.semana },
        { clave: 'mes', nombre: 'Mes', valor: pulso.mes },
        { clave: 'anio', nombre: 'Año', valor: pulso.anio },
    ];

    return (
        <Tarjeta titulo="Ritmo de ventas" icono={Zap} tono="rosa">
            <div className="grid grid-cols-2 gap-2">
                {tramos.map(({ clave, nombre, valor }) => (
                    <div
                        key={clave}
                        className={cn(
                            'rounded-xl bg-background/70 p-3 transition-colors',
                            panel.filtros.periodo === clave &&
                                'bg-primary/12 text-primary-texto',
                        )}
                    >
                        <p className="text-xs text-muted-foreground">
                            {nombre}
                        </p>
                        <p className="mt-0.5 truncate font-semibold tracking-tight tabular-nums">
                            {formatearSoles(valor)}
                        </p>
                    </div>
                ))}
            </div>
        </Tarjeta>
    );
}

function Utilidad({ panel }: { panel: Panel }) {
    const utilidad = panel.ventas!.utilidad!;
    const margen = utilidad.margen === null ? null : Number(utilidad.margen);

    return (
        <Tarjeta titulo="Rentabilidad" icono={Sparkles} tono="verde">
            <div className="flex items-center gap-4">
                {margen !== null && (
                    <div className="relative">
                        <AnilloMargen margen={margen} />
                        <span className="absolute inset-0 flex flex-col items-center justify-center">
                            <span className="text-sm font-semibold tabular-nums">
                                {margen.toLocaleString('es-PE', {
                                    maximumFractionDigits: 1,
                                })}
                                %
                            </span>
                            <span className="text-[10px] text-muted-foreground">
                                margen
                            </span>
                        </span>
                    </div>
                )}
                <div className="min-w-0 space-y-1.5">
                    <p className="text-xs text-muted-foreground">
                        Utilidad bruta, sin impuestos
                    </p>
                    <p className="text-2xl font-semibold tracking-tight tabular-nums">
                        {formatearSoles(utilidad.monto)}
                    </p>
                    <Variacion valor={utilidad.variacion} />
                </div>
            </div>
        </Tarjeta>
    );
}

function Sunat({ panel }: { panel: Panel }) {
    const sunat = panel.sunat!;
    const validos = sunat.total - sunat.anulados;
    const tasa =
        validos > 0 ? Math.round((sunat.aceptados / validos) * 100) : null;

    return (
        <Tarjeta
            titulo="Comprobantes ante SUNAT"
            icono={BadgeCheck}
            tono="azul"
            enlace={
                sunat.con_problemas > 0
                    ? comprobantes({ query: { filtro: 'problemas' } })
                    : comprobantes()
            }
            accion={sunat.con_problemas > 0 ? 'Revisar' : 'Ver todos'}
        >
            {sunat.no_aplica ? (
                <Vacio icono={Receipt}>
                    Las notas de venta son internas: no se envían a SUNAT.
                </Vacio>
            ) : (
                <>
                    <div className="flex items-center gap-5">
                        <div className="relative">
                            <GraficoSunat sunat={sunat} />
                            <span className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                <span className="text-2xl font-semibold tabular-nums">
                                    {sunat.total}
                                </span>
                                <span className="text-[11px] text-muted-foreground">
                                    emitidos
                                </span>
                            </span>
                        </div>
                        <ul className="min-w-0 flex-1 space-y-2 text-sm">
                            {ESTADOS_SUNAT.map(({ clave, nombre, color }) => (
                                <li
                                    key={clave}
                                    className="flex items-center gap-2"
                                >
                                    <span
                                        className="size-2 shrink-0 rounded-full"
                                        style={{ background: color }}
                                    />
                                    <span className="min-w-0 flex-1 truncate text-muted-foreground">
                                        {nombre}
                                    </span>
                                    <span className="font-medium tabular-nums">
                                        {sunat[clave]}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div className="mt-auto flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        {tasa !== null && (
                            <span className="rounded-md bg-exito/15 px-1.5 py-0.5 font-medium text-exito-foreground">
                                {tasa}% aceptados
                            </span>
                        )}
                        {sunat.por_tipo
                            .filter(({ cantidad }) => cantidad > 0)
                            .map(({ nombre, cantidad }) => (
                                <span key={nombre}>
                                    {cantidad} {nombre.toLowerCase()}
                                    {cantidad === 1 ? '' : 's'}
                                </span>
                            ))}
                        {sunat.beta && (
                            <span className="text-aviso-foreground">
                                · Entorno de prueba
                            </span>
                        )}
                    </div>
                </>
            )}
        </Tarjeta>
    );
}

function Cuentas({ panel }: { panel: Panel }) {
    const lados = [
        panel.por_cobrar && {
            nombre: 'Por cobrar',
            icono: HandCoins,
            ...panel.por_cobrar,
            detalle: `${panel.por_cobrar.clientes} ${panel.por_cobrar.clientes === 1 ? 'cliente' : 'clientes'}`,
            enlace: fiados({ query: panel.fiados ? { ver: 'vencidos' } : {} }),
        },
        panel.por_pagar && {
            nombre: 'Por pagar',
            icono: Wallet,
            ...panel.por_pagar,
            detalle: `${panel.por_pagar.compras} ${panel.por_pagar.compras === 1 ? 'compra' : 'compras'}`,
            enlace: compras(),
        },
    ].filter((lado) => !!lado);

    return (
        <Tarjeta titulo="Cuentas pendientes" icono={Scale} tono="rosa">
            <div className="space-y-5">
                {lados.map(
                    ({
                        nombre,
                        icono: Icono,
                        total,
                        vencido,
                        detalle,
                        enlace,
                    }) => {
                        const parte =
                            Number(total) > 0
                                ? (Number(vencido) / Number(total)) * 100
                                : 0;

                        return (
                            <Link
                                key={nombre}
                                href={enlace}
                                className="group -m-2 block rounded-xl p-2 transition-colors hover:bg-accent/60 focus-visible:foco"
                            >
                                <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                    <Icono
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    {nombre} · {detalle}
                                </div>
                                <p className="mt-1 text-2xl font-semibold tracking-tight tabular-nums">
                                    {formatearSoles(total)}
                                </p>
                                <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className="h-full rounded-full bg-destructive transition-[width] duration-700"
                                        style={{ width: `${parte}%` }}
                                    />
                                </div>
                                <p className="mt-1.5 text-xs text-muted-foreground">
                                    {Number(vencido) > 0 ? (
                                        <>
                                            <span className="font-medium text-destructive-foreground">
                                                {formatearSoles(vencido)}
                                            </span>{' '}
                                            ya vencido
                                        </>
                                    ) : (
                                        'Nada vencido'
                                    )}
                                </p>
                            </Link>
                        );
                    },
                )}
            </div>
        </Tarjeta>
    );
}

/** Qué parte del total es: "46 %". */
function parte(monto: string | number, total: number): string {
    return total > 0 ? `${Math.round((Number(monto) / total) * 100)} %` : '0 %';
}

function Demanda({ panel }: { panel: Panel }) {
    const [ver, setVer] = useState<'productos' | 'categorias'>('productos');
    const filas =
        (ver === 'productos' ? panel.productos : panel.categorias) ?? [];
    const vendido = Number(panel.ventas?.total ?? 0);

    return (
        <Tarjeta
            titulo="Lo más vendido"
            icono={ChartColumn}
            extra={
                <div
                    role="group"
                    aria-label="Ver por"
                    className="flex gap-0.5 rounded-lg bg-muted p-0.5 text-xs"
                >
                    {(['productos', 'categorias'] as const).map((opcion) => (
                        <button
                            key={opcion}
                            type="button"
                            aria-pressed={ver === opcion}
                            onClick={() => setVer(opcion)}
                            className={cn(
                                'rounded-md px-2 py-1 text-muted-foreground transition-colors hover:text-foreground focus-visible:foco-interno',
                                ver === opcion &&
                                    'bg-background font-medium text-foreground',
                            )}
                        >
                            {opcion === 'productos'
                                ? 'Productos'
                                : 'Categorías'}
                        </button>
                    ))}
                </div>
            }
        >
            <ListaProporcional
                filas={filas.map(({ nombre, total }) => ({
                    clave: nombre,
                    nombre,
                    total,
                    detalle: vendido > 0 ? parte(total, vendido) : undefined,
                }))}
                vacio="Sin ventas en este período."
            />
        </Tarjeta>
    );
}

type Porcion = {
    clave: string;
    nombre: string;
    total: string;
    cantidad?: number;
    color: string;
};

/** Una barra partida en porciones y, debajo, cada porción con su monto. */
function Reparto({ titulo, filas }: { titulo: string; filas: Porcion[] }) {
    const total = filas.reduce((suma, fila) => suma + Number(fila.total), 0);
    const visibles = filas.filter((fila) => Number(fila.total) > 0);

    return (
        <div className="space-y-3">
            <div className="flex items-baseline justify-between gap-3">
                <h3 className="text-xs font-medium text-muted-foreground">
                    {titulo}
                </h3>
                <span className="text-xs text-muted-foreground tabular-nums">
                    {formatearSoles(total)}
                </span>
            </div>
            {visibles.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Nada en este período.
                </p>
            ) : (
                <>
                    <div className="flex h-2.5 gap-0.5 overflow-hidden rounded-full">
                        {visibles.map((fila) => (
                            <div
                                key={fila.clave}
                                className="h-full rounded-[3px] transition-[width] duration-700 first:rounded-l-full last:rounded-r-full"
                                style={{
                                    width: `${(Number(fila.total) / total) * 100}%`,
                                    backgroundColor: fila.color,
                                }}
                            />
                        ))}
                    </div>
                    <ul className="space-y-2 text-sm">
                        {visibles.map((fila) => (
                            <li
                                key={fila.clave}
                                className="flex items-center gap-2"
                            >
                                <span
                                    className="size-2 shrink-0 rounded-full"
                                    style={{ backgroundColor: fila.color }}
                                />
                                <span className="min-w-0 flex-1 truncate">
                                    {fila.nombre}
                                    {fila.cantidad !== undefined && (
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {fila.cantidad}
                                        </span>
                                    )}
                                </span>
                                <span className="w-10 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                                    {parte(fila.total, total)}
                                </span>
                                <span className="w-20 shrink-0 text-right font-medium tabular-nums">
                                    {formatearSoles(fila.total)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </div>
    );
}

// Cada documento con su color, aunque cambie el orden.
const COLOR_DOCUMENTO: Record<string, string> = {
    '03': 'var(--chart-1)',
    '01': 'var(--chart-2)',
    '00': 'var(--chart-4)',
};

/** Con qué documento y con qué medio de pago se vendió. */
function ComoSeVendio({ panel }: { panel: Panel }) {
    return (
        <Tarjeta titulo="Cómo se vendió" icono={ReceiptText} tono="violeta">
            <div className="space-y-6">
                {panel.documentos && (
                    <Reparto
                        titulo="Por documento"
                        filas={panel.documentos.map((documento) => ({
                            clave: documento.tipo,
                            nombre: documento.nombre,
                            total: documento.total,
                            cantidad: documento.cantidad,
                            color:
                                COLOR_DOCUMENTO[documento.tipo] ??
                                'var(--chart-3)',
                        }))}
                    />
                )}
                {panel.pagos && (
                    <Reparto
                        titulo="Por medio de pago"
                        filas={panel.pagos.map((pago) => ({
                            clave: pago.nombre,
                            nombre: pago.nombre,
                            total: pago.total,
                            color: colorDe(pago.nombre),
                        }))}
                    />
                )}
            </div>
        </Tarjeta>
    );
}

function Clientes({ panel }: { panel: Panel }) {
    const lista = panel.clientes!;

    return (
        <Tarjeta
            titulo="Clientes frecuentes"
            icono={Users}
            tono="aqua"
            enlace={clientes()}
            accion="Clientes"
        >
            <ListaProporcional
                filas={lista.map(({ id, nombre, ventas: veces, total }) => ({
                    clave: id,
                    nombre,
                    total,
                    detalle: `${veces} ${veces === 1 ? 'compra' : 'compras'}`,
                }))}
                vacio="Ninguna venta con cliente identificado en este período."
                tono="aqua"
            />
        </Tarjeta>
    );
}

function CajasAbiertas({ panel }: { panel: Panel }) {
    if (!panel.cajas?.length) {
        return null;
    }

    return (
        <ul className="mt-auto space-y-1.5 text-xs text-muted-foreground">
            {panel.cajas.map((sesion) => (
                <li key={sesion.id} className="flex items-center gap-2">
                    <span className="size-1.5 shrink-0 rounded-full bg-exito" />
                    <span className="min-w-0">
                        <span className="font-medium text-foreground">
                            {sesion.nombre}
                        </span>{' '}
                        abierta por {sesion.usuario} desde{' '}
                        {momento(sesion.desde)}
                    </span>
                </li>
            ))}
        </ul>
    );
}

function Flujo({ panel }: { panel: Panel }) {
    const ingresos = Number(panel.caja!.ingresos);
    const egresos = Number(panel.caja!.egresos);
    const mayor = Math.max(ingresos, egresos, 1);

    return (
        <Tarjeta
            titulo="Caja del período"
            icono={Banknote}
            tono="verde"
            enlace={caja()}
            accion="Ir a Caja"
        >
            <div>
                <p className="text-xs text-muted-foreground">Neto de caja</p>
                <p className="mt-0.5 text-2xl font-semibold tracking-tight tabular-nums">
                    {formatearSoles(ingresos - egresos)}
                </p>
            </div>
            <dl className="space-y-3 text-sm">
                {[
                    {
                        nombre: 'Ingresos',
                        valor: ingresos,
                        color: 'bg-exito',
                    },
                    {
                        nombre: 'Egresos y gastos',
                        valor: egresos,
                        color: 'bg-destructive',
                    },
                ].map(({ nombre, valor, color }) => (
                    <div key={nombre}>
                        <div className="flex items-baseline justify-between gap-3">
                            <dt className="text-muted-foreground">{nombre}</dt>
                            <dd className="font-medium tabular-nums">
                                {formatearSoles(valor)}
                            </dd>
                        </div>
                        <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted-foreground/10">
                            <div
                                className={cn(
                                    'h-full rounded-full transition-[width] duration-700',
                                    color,
                                )}
                                style={{
                                    width: `${valor > 0 ? Math.max((valor / mayor) * 100, 2) : 0}%`,
                                }}
                            />
                        </div>
                    </div>
                ))}
            </dl>
            <CajasAbiertas panel={panel} />
        </Tarjeta>
    );
}

type Alerta = {
    clave: string;
    icono: LucideIcon;
    titulo: string;
    detalle: string;
    enlace: NonNullable<Parameters<typeof Link>[0]['href']>;
    grave?: boolean;
};

/** Lo pendiente, arriba y a un clic. Si no hay nada, no ocupa lugar. */
function Atencion({ panel }: { panel: Panel }) {
    const alertas: Alerta[] = [];

    if (panel.comprobantes) {
        alertas.push({
            clave: 'comprobantes',
            icono: FileWarning,
            titulo:
                panel.comprobantes === 1
                    ? '1 comprobante con problemas'
                    : `${panel.comprobantes} comprobantes con problemas`,
            detalle: 'Corrígelos para que lleguen a SUNAT',
            enlace: comprobantes({ query: { filtro: 'problemas' } }),
            grave: true,
        });
    }

    if (panel.fiados) {
        alertas.push({
            clave: 'fiados',
            icono: HandCoins,
            titulo: `${formatearSoles(panel.fiados.monto)} en fiados vencidos`,
            detalle:
                panel.fiados.clientes === 1
                    ? 'De 1 cliente'
                    : `De ${panel.fiados.clientes} clientes`,
            enlace: fiados({ query: { ver: 'vencidos' } }),
            grave: true,
        });
    }

    if (panel.vencimientos) {
        const vencidos = panel.vencimientos.lotes.filter(
            ({ dias }) => dias < 0,
        ).length;

        alertas.push({
            clave: 'vencimientos',
            icono: CalendarClock,
            titulo: `${panel.vencimientos.cantidad} ${panel.vencimientos.cantidad === 1 ? 'lote por vencer' : 'lotes por vencer'}`,
            detalle:
                vencidos > 0
                    ? 'Algunos ya vencieron: retíralos de la venta'
                    : 'Véndelos primero o retíralos a tiempo',
            enlace: vencimientos(),
        });
    }

    if (panel.stock?.cantidad) {
        alertas.push({
            clave: 'stock',
            icono: PackageMinus,
            titulo: `${panel.stock.cantidad} ${panel.stock.cantidad === 1 ? 'producto por reponer' : 'productos por reponer'}`,
            detalle: panel.stock.productos
                .map(({ nombre }) => nombre)
                .slice(0, 3)
                .join(', '),
            enlace: inventario({ query: { stock: 'bajo' } }),
        });
    }

    if (alertas.length === 0) {
        return null;
    }

    return (
        <section
            aria-label="Requiere atención"
            className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,17rem),1fr))] gap-3"
        >
            {alertas.map(
                ({ clave, icono: Icono, titulo, detalle, enlace, grave }) => (
                    <Link
                        key={clave}
                        href={enlace}
                        className="group flex animate-in items-center gap-3 panel p-4 transition-colors duration-500 fade-in-0 hover:bg-accent/60 focus-visible:foco motion-reduce:animate-none"
                    >
                        <span
                            className={cn(
                                'flex shrink-0 items-center',
                                grave
                                    ? 'text-destructive-foreground'
                                    : 'text-aviso-foreground',
                            )}
                        >
                            <Icono className="size-5" aria-hidden="true" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-medium">
                                {titulo}
                            </span>
                            <span
                                className="line-clamp-2 text-xs text-muted-foreground"
                                title={detalle}
                            >
                                {detalle}
                            </span>
                        </span>
                        <ArrowRight
                            className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </Link>
                ),
            )}
        </section>
    );
}

const COLOR_ETIQUETA: Record<string, string> = {
    Boleta: 'bg-chart-1/15',
    Factura: 'bg-chart-2/15',
    'Nota de venta': 'bg-chart-4/15',
};

function Actividad({ panel }: { panel: Panel }) {
    const recientes = panel.recientes!;

    return (
        <Tarjeta
            titulo="Actividad reciente"
            icono={Receipt}
            tono="azul"
            enlace={ventas()}
            accion="Todas las ventas"
        >
            {recientes.length === 0 ? (
                <Vacio>Aún no hay ventas.</Vacio>
            ) : (
                <ul className="-mx-2">
                    {recientes.map((venta) => (
                        <li
                            key={venta.id}
                            className="flex items-center gap-3 rounded-xl px-2 py-2.5 text-sm transition-colors hover:bg-accent/40"
                        >
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-medium">
                                    {venta.cliente ?? 'Cliente varios'}
                                </span>
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    Venta N.º {venta.id} ·{' '}
                                    {momento(venta.fecha)}
                                </span>
                            </span>
                            {venta.credito && (
                                <span className="hidden rounded-md bg-aviso/15 px-1.5 py-0.5 text-xs text-aviso-foreground sm:inline">
                                    Fiado
                                </span>
                            )}
                            {venta.devuelta && (
                                <span className="hidden rounded-md bg-muted px-1.5 py-0.5 text-xs text-muted-foreground sm:inline">
                                    Devolución
                                </span>
                            )}
                            <span
                                className={cn(
                                    'hidden w-28 shrink-0 rounded-md px-2 py-0.5 text-center text-xs text-foreground sm:inline',
                                    COLOR_ETIQUETA[venta.documento] ??
                                        'bg-muted',
                                )}
                            >
                                {venta.documento}
                            </span>
                            <span className="w-24 shrink-0 text-right font-semibold tabular-nums">
                                {formatearSoles(venta.total)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {/* Quien ve la caja del período ya tiene ahí las cajas abiertas. */}
            {!panel.caja && <CajasAbiertas panel={panel} />}
        </Tarjeta>
    );
}

function AccionesRapidas() {
    const puede = usePermisos();
    const accesos = [
        puede('compras.gestionar') && {
            titulo: 'Compras',
            icono: ShoppingBasket,
            href: compras(),
        },
        puede('ventas.cobrar') && {
            titulo: 'Fiados',
            icono: HandCoins,
            href: fiados(),
        },
        puede('reportes.ver') && {
            titulo: 'Reportes',
            icono: ChartColumn,
            href: reportes(),
        },
    ].filter((acceso) => !!acceso);

    return (
        <div className="flex flex-wrap gap-2">
            {accesos.map(({ titulo, icono: Icono, href }) => (
                <Button key={titulo} variant="outline" asChild>
                    <Link href={href}>
                        <Icono /> {titulo}
                    </Link>
                </Button>
            ))}
            {puede('pos.usar') && (
                <Button asChild>
                    <Link href={vender()}>
                        <CircleDollarSign /> Vender
                    </Link>
                </Button>
            )}
        </div>
    );
}

export default function Dashboard({
    cola,
    panel,
    sin_respaldo,
    sin_doble_factor,
    primeros_pasos,
}: DashboardProps) {
    const { user } = usePage().props.auth;
    const { estado, actualizar } = useEnVivo();
    const conCuentas = !!(panel?.por_cobrar || panel?.por_pagar);
    // Quien no ve rentabilidad ni caja tiene un hueco junto a sus ventas: ahí van sus cuentas.
    const cuentasAlLado =
        conCuentas && !!panel?.ventas && !panel.ventas.utilidad && !panel.caja;

    return (
        <div className="space-y-6 p-4 md:p-6">
            <Head title="Inicio" />
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-sm text-muted-foreground first-letter:uppercase">
                        {fechaLarga.format(new Date())}
                    </p>
                    <h1 className="mt-0.5 text-2xl font-semibold tracking-tight">
                        {saludo()}, {user.name.split(' ')[0]}
                    </h1>
                </div>
                <AccionesRapidas />
            </header>

            {cola && !cola.activa && (
                <Alert variant="destructive">
                    <TriangleAlert />
                    <AlertDescription>
                        Los procesos en segundo plano están detenidos: no se
                        envían comprobantes.
                        {cola.ultimo_latido &&
                            ` Última actividad: ${formatearFecha(cola.ultimo_latido)}.`}
                    </AlertDescription>
                </Alert>
            )}
            {sin_respaldo && (
                <Alert variant="destructive">
                    <TriangleAlert />
                    <AlertDescription>
                        No hay una copia de seguridad reciente. Avisa a quien
                        administra el servidor.
                    </AlertDescription>
                </Alert>
            )}

            {primeros_pasos && <PrimerosPasos pasos={primeros_pasos} />}

            {sin_doble_factor && (
                <Alert>
                    <ShieldAlert />
                    <AlertDescription>
                        <span>
                            Tu cuenta administra todo el sistema y solo se
                            protege con la contraseña.{' '}
                            <Link
                                href={seguridad()}
                                className="font-medium text-primary-texto underline underline-offset-4"
                            >
                                Activa la verificación en dos pasos
                            </Link>
                            .
                        </span>
                    </AlertDescription>
                </Alert>
            )}

            {!panel ? (
                <Vacio icono={Store}>
                    Aún no tienes una sucursal asignada. Pide al administrador
                    que te asigne una.
                </Vacio>
            ) : (
                <>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <FiltrosTablero
                            key={JSON.stringify(panel.filtros)}
                            filtros={panel.filtros}
                            sucursales={panel.sucursales}
                        />
                        <IndicadorEnVivo
                            generado={panel.generado}
                            estado={estado}
                            onActualizar={actualizar}
                        />
                    </div>

                    <div className="space-y-4">
                        <Atencion panel={panel} />
                        <Fila pesos={[8, 4]}>
                            {panel.ventas && <Ventas panel={panel} />}
                            {panel.ventas && (
                                <div className="flex flex-col gap-4 *:flex-1">
                                    <Ritmo panel={panel} />
                                    {panel.ventas.utilidad ? (
                                        <Utilidad panel={panel} />
                                    ) : panel.caja ? (
                                        <Flujo panel={panel} />
                                    ) : (
                                        cuentasAlLado && (
                                            <Cuentas panel={panel} />
                                        )
                                    )}
                                </div>
                            )}
                        </Fila>
                        <Fila pesos={[4, 4, 4]}>
                            {panel.sunat && <Sunat panel={panel} />}
                            {(panel.pagos || panel.documentos) && (
                                <ComoSeVendio panel={panel} />
                            )}
                            {conCuentas && !cuentasAlLado && (
                                <Cuentas panel={panel} />
                            )}
                        </Fila>
                        <Fila pesos={[7, 5]}>
                            {panel.productos && <Demanda panel={panel} />}
                            {panel.clientes && <Clientes panel={panel} />}
                        </Fila>
                        {panel.rendimiento && panel.rendimiento.length > 0 && (
                            <Tarjeta
                                titulo="Rendimiento por sucursal"
                                icono={Store}
                                tono="aqua"
                            >
                                <GraficoBarras
                                    datos={panel.rendimiento}
                                    nombre="Vendido"
                                />
                            </Tarjeta>
                        )}
                        <Fila pesos={[8, 4]}>
                            {panel.recientes && <Actividad panel={panel} />}
                            {panel.ventas?.utilidad && panel.caja && (
                                <Flujo panel={panel} />
                            )}
                        </Fila>
                    </div>
                </>
            )}
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Inicio', href: dashboard() }],
};

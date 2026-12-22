import { Head, Link, usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    Banknote,
    CalendarClock,
    ChartColumn,
    CheckCheck,
    CircleDollarSign,
    FileWarning,
    HandCoins,
    PackageMinus,
    Receipt,
    ReceiptText,
    Scale,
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
import { IndicadorEnVivo, useEnVivo } from '@/components/tablero/en-vivo';
import {
    COMPARACION,
    FiltrosTablero,
} from '@/components/tablero/filtros-tablero';
import {
    AnilloMargen,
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
import { index as vencimientos } from '@/routes/vencimientos';
import { index as ventas } from '@/routes/ventas';

type DashboardProps = {
    cola: { activa: boolean; ultimo_latido: string | null } | null;
    panel: Panel | null;
    sin_respaldo: boolean;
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

/** Cuándo pasó, corto: "14:05" si fue hoy; si no, el día. */
function momento(fecha: string): string {
    const dia = new Date(fecha);
    const hoy = new Date();

    return dia.toDateString() === hoy.toDateString()
        ? hora.format(dia)
        : formatearDia(fecha.slice(0, 10)).slice(0, 5);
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
        <Tarjeta titulo="Ritmo de ventas" icono={Zap}>
            <div className="grid grid-cols-2 gap-2">
                {tramos.map(({ clave, nombre, valor }) => (
                    <div
                        key={clave}
                        className={cn(
                            'rounded-xl bg-background/60 p-3 transition-colors',
                            panel.filtros.periodo === clave &&
                                'bg-foreground/8',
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
        <Tarjeta titulo="Rentabilidad" icono={Sparkles}>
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
        <Tarjeta titulo="Cuentas pendientes" icono={Scale}>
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

function Demanda({ panel }: { panel: Panel }) {
    const [ver, setVer] = useState<'productos' | 'categorias'>('productos');
    const filas =
        (ver === 'productos' ? panel.productos : panel.categorias) ?? [];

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
                }))}
                vacio="Sin ventas en este período."
            />
        </Tarjeta>
    );
}

/** Cuánto se vendió con nota de venta, boleta y factura. */
function Documentos({ panel }: { panel: Panel }) {
    const documentos = panel.documentos!;
    const total = documentos.reduce(
        (suma, { total: monto }) => suma + Number(monto),
        0,
    );
    // Cada documento con su color, aunque cambie el orden.
    const tonos: Record<string, string> = {
        '03': 'bg-chart-1',
        '01': 'bg-chart-2',
        '00': 'bg-chart-4',
    };

    return (
        <Tarjeta titulo="Por tipo de documento" icono={ReceiptText}>
            <div className="flex h-2.5 gap-0.5 overflow-hidden rounded-full bg-muted-foreground/10">
                {total > 0 &&
                    documentos.map(({ tipo, total: monto }) => (
                        <div
                            key={tipo}
                            className={cn(
                                'h-full transition-[width] duration-700 first:rounded-l-full last:rounded-r-full',
                                tonos[tipo] ?? 'bg-chart-3',
                            )}
                            style={{
                                width: `${(Number(monto) / total) * 100}%`,
                            }}
                        />
                    ))}
            </div>
            <ul className="space-y-2.5 text-sm">
                {documentos.map(({ tipo, nombre, total: monto, cantidad }) => (
                    <li key={tipo} className="flex items-center gap-2">
                        <span
                            className={cn(
                                'size-2 shrink-0 rounded-full',
                                tonos[tipo] ?? 'bg-chart-3',
                            )}
                        />
                        <span className="min-w-0 flex-1 truncate">
                            {nombre}
                        </span>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {cantidad}
                        </span>
                        <span className="shrink-0 text-right font-medium tabular-nums">
                            {formatearSoles(monto)}
                        </span>
                    </li>
                ))}
            </ul>
        </Tarjeta>
    );
}

function iniciales(nombre: string): string {
    return nombre
        .split(/\s+/)
        .slice(0, 2)
        .map((parte) => parte[0])
        .join('')
        .toUpperCase();
}

function Clientes({ panel }: { panel: Panel }) {
    const lista = panel.clientes!;

    return (
        <Tarjeta
            titulo="Clientes frecuentes"
            icono={Users}
            enlace={clientes()}
            accion="Clientes"
        >
            {lista.length === 0 ? (
                <p className="py-6 text-center text-sm text-muted-foreground">
                    Ninguna venta con cliente identificado en este período.
                </p>
            ) : (
                <ul className="space-y-3">
                    {lista.map(({ id, nombre, ventas: veces, total }) => (
                        <li
                            key={id}
                            className="flex items-center gap-3 text-sm"
                        >
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-medium text-primary-texto">
                                {iniciales(nombre)}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate">{nombre}</span>
                                <span className="text-xs text-muted-foreground">
                                    {veces} {veces === 1 ? 'compra' : 'compras'}
                                </span>
                            </span>
                            <span className="font-medium tabular-nums">
                                {formatearSoles(total)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Tarjeta>
    );
}

function Flujo({ panel }: { panel: Panel }) {
    const filas = [
        panel.caja && {
            nombre: 'Ingresos de caja',
            valor: panel.caja.ingresos,
        },
        panel.caja && {
            nombre: 'Egresos de caja (gastos)',
            valor: panel.caja.egresos,
        },
        panel.caja && {
            nombre: 'Neto de caja',
            valor: String(
                Number(panel.caja.ingresos) - Number(panel.caja.egresos),
            ),
            fuerte: true,
        },
    ].filter((fila) => !!fila);

    return (
        <Tarjeta
            titulo="Caja del período"
            icono={Banknote}
            enlace={caja()}
            accion="Ir a Caja"
        >
            <dl className="space-y-3 text-sm">
                {filas.map(({ nombre, valor, fuerte }) => (
                    <div
                        key={nombre}
                        className="flex items-baseline justify-between gap-3"
                    >
                        <dt className="text-muted-foreground">{nombre}</dt>
                        <dd
                            className={cn(
                                'tabular-nums',
                                fuerte
                                    ? 'text-lg font-semibold'
                                    : 'font-medium',
                            )}
                        >
                            {formatearSoles(valor)}
                        </dd>
                    </div>
                ))}
            </dl>
        </Tarjeta>
    );
}

type Alerta = {
    clave: string;
    icono: LucideIcon;
    texto: string;
    enlace: NonNullable<Parameters<typeof Link>[0]['href']>;
    grave?: boolean;
};

function Atencion({ panel }: { panel: Panel }) {
    const alertas: Alerta[] = [];

    if (panel.comprobantes) {
        alertas.push({
            clave: 'comprobantes',
            icono: FileWarning,
            texto:
                panel.comprobantes === 1
                    ? 'Un comprobante necesita corrección'
                    : `${panel.comprobantes} comprobantes necesitan corrección`,
            enlace: comprobantes({ query: { filtro: 'problemas' } }),
            grave: true,
        });
    }

    if (panel.fiados) {
        alertas.push({
            clave: 'fiados',
            icono: HandCoins,
            texto: `${panel.fiados.clientes === 1 ? 'Un cliente tiene' : `${panel.fiados.clientes} clientes tienen`} fiados vencidos por ${formatearSoles(panel.fiados.monto)}`,
            enlace: fiados({ query: { ver: 'vencidos' } }),
            grave: true,
        });
    }

    if (panel.vencimientos) {
        alertas.push({
            clave: 'vencimientos',
            icono: CalendarClock,
            texto: `${panel.vencimientos.cantidad} ${panel.vencimientos.cantidad === 1 ? 'lote vence' : 'lotes vencen'} pronto o ya vencieron`,
            enlace: vencimientos(),
        });
    }

    if (panel.stock?.cantidad) {
        alertas.push({
            clave: 'stock',
            icono: PackageMinus,
            texto: `${panel.stock.cantidad} ${panel.stock.cantidad === 1 ? 'producto por reponer' : 'productos por reponer'}: ${panel.stock.productos
                .map(({ nombre }) => nombre)
                .slice(0, 3)
                .join(', ')}`,
            enlace: inventario({ query: { stock: 'bajo' } }),
        });
    }

    return (
        <Tarjeta titulo="Requiere atención" icono={TriangleAlert}>
            {alertas.length === 0 ? (
                <Vacio icono={CheckCheck}>
                    Todo en orden. No hay nada pendiente.
                </Vacio>
            ) : (
                <ul className="-mx-2 space-y-1">
                    {alertas.map(
                        ({ clave, icono: Icono, texto, enlace, grave }) => (
                            <li key={clave}>
                                <Link
                                    href={enlace}
                                    className="flex items-start gap-3 rounded-xl p-2 text-sm transition-colors hover:bg-accent/60 focus-visible:foco"
                                >
                                    <span
                                        className={cn(
                                            'flex size-7 shrink-0 items-center justify-center rounded-lg',
                                            grave
                                                ? 'bg-destructive/10 text-destructive-foreground'
                                                : 'bg-aviso/15 text-aviso-foreground',
                                        )}
                                    >
                                        <Icono
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <span className="min-w-0 pt-1">
                                        {texto}
                                    </span>
                                </Link>
                            </li>
                        ),
                    )}
                </ul>
            )}
        </Tarjeta>
    );
}

function Actividad({ panel }: { panel: Panel }) {
    const recientes = panel.recientes!;

    return (
        <Tarjeta
            titulo="Actividad reciente"
            icono={Receipt}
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
                            className="flex items-center gap-3 rounded-xl px-2 py-2 text-sm"
                        >
                            <span className="w-11 shrink-0 text-xs text-muted-foreground tabular-nums">
                                {momento(venta.fecha)}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate">
                                    {venta.cliente ?? 'Cliente varios'}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {venta.documento} · N.º {venta.id}
                                </span>
                            </span>
                            {venta.credito && (
                                <span className="rounded-md bg-aviso/15 px-1.5 py-0.5 text-xs text-aviso-foreground">
                                    Fiado
                                </span>
                            )}
                            {venta.devuelta && (
                                <span className="rounded-md bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">
                                    Devolución
                                </span>
                            )}
                            <span className="w-24 text-right font-medium tabular-nums">
                                {formatearSoles(venta.total)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {panel.cajas && panel.cajas.length > 0 && (
                <div className="mt-auto flex flex-wrap gap-2 pt-1 text-xs text-muted-foreground">
                    {panel.cajas.map((sesion) => (
                        <span
                            key={sesion.id}
                            className="inline-flex items-center gap-1.5 rounded-lg bg-background/60 px-2 py-1"
                        >
                            <span className="size-1.5 rounded-full bg-primary" />
                            {sesion.nombre} abierta por {sesion.usuario} desde{' '}
                            {momento(sesion.desde)}
                        </span>
                    ))}
                </div>
            )}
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
                            {panel.pagos && (
                                <Tarjeta
                                    titulo="Métodos de pago"
                                    icono={Wallet}
                                >
                                    {panel.pagos.length ? (
                                        <GraficoBarras
                                            datos={panel.pagos}
                                            nombre="Cobrado"
                                        />
                                    ) : (
                                        <p className="py-6 text-center text-sm text-muted-foreground">
                                            Sin cobros en este período.
                                        </p>
                                    )}
                                </Tarjeta>
                            )}
                            {conCuentas && !cuentasAlLado && (
                                <Cuentas panel={panel} />
                            )}
                        </Fila>
                        <Fila pesos={[5, 3, 4]}>
                            {panel.productos && <Demanda panel={panel} />}
                            {panel.documentos && <Documentos panel={panel} />}
                            {panel.clientes && <Clientes panel={panel} />}
                        </Fila>
                        {panel.rendimiento && panel.rendimiento.length > 0 && (
                            <Tarjeta
                                titulo="Rendimiento por sucursal"
                                icono={Store}
                            >
                                <GraficoBarras
                                    datos={panel.rendimiento}
                                    nombre="Vendido"
                                />
                            </Tarjeta>
                        )}
                        <Fila pesos={[5, 7]}>
                            <div className="flex flex-col gap-4">
                                <Atencion panel={panel} />
                                {panel.ventas?.utilidad && panel.caja && (
                                    <Flujo panel={panel} />
                                )}
                            </div>
                            {panel.recientes && <Actividad panel={panel} />}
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

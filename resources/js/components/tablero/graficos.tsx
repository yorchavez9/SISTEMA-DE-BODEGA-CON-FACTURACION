import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Line,
    Pie,
    PieChart,
    PolarAngleAxis,
    RadialBar,
    RadialBarChart,
    XAxis,
    YAxis,
} from 'recharts';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { formatearDia, formatearMes, formatearSoles } from '@/lib/formato';
import type { Escala, Importe, Serie, Sunat } from './tipos';

const compacto = new Intl.NumberFormat('es-PE', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

const soles = (valor: unknown) => formatearSoles(Number(valor));

function etiquetaCorta(clave: string, escala: Escala): string {
    if (escala === 'hora') {
        return `${clave}h`;
    }

    return escala === 'mes'
        ? formatearMes(clave)
        : formatearDia(clave).slice(0, 5);
}

function etiquetaLarga(clave: string, escala: Escala): string {
    if (escala === 'hora') {
        return `De ${clave}:00 a ${Number(clave) + 1}:00`;
    }

    return escala === 'mes' ? formatearMes(clave) : formatearDia(clave);
}

/** Ventas del período como área; las compras, como línea punteada neutra. */
export function GraficoVentas({ serie }: { serie: Serie }) {
    const config = {
        ventas: { label: 'Ventas', color: 'var(--chart-1)' },
        compras: { label: 'Compras', color: 'var(--chart-2)' },
    } satisfies ChartConfig;
    const datos = serie.puntos.map((punto) => ({
        clave: punto.clave,
        ventas: Number(punto.ventas),
        ...(serie.compras ? { compras: Number(punto.compras) } : {}),
    }));

    return (
        <ChartContainer
            config={config}
            className="aspect-auto h-56 w-full sm:h-64"
        >
            <AreaChart
                data={datos}
                margin={{ left: 0, right: 4, top: 8, bottom: 0 }}
            >
                <defs>
                    <linearGradient
                        id="relleno-ventas"
                        x1="0"
                        y1="0"
                        x2="0"
                        y2="1"
                    >
                        <stop
                            offset="0%"
                            stopColor="var(--color-ventas)"
                            stopOpacity={0.35}
                        />
                        <stop
                            offset="100%"
                            stopColor="var(--color-ventas)"
                            stopOpacity={0.02}
                        />
                    </linearGradient>
                </defs>
                <CartesianGrid vertical={false} strokeDasharray="3 4" />
                <XAxis
                    dataKey="clave"
                    tickLine={false}
                    axisLine={false}
                    tickMargin={10}
                    minTickGap={24}
                    tickFormatter={(clave: string) =>
                        etiquetaCorta(clave, serie.escala)
                    }
                />
                <YAxis
                    tickLine={false}
                    axisLine={false}
                    width={56}
                    tickFormatter={(valor: number) =>
                        `S/ ${compacto.format(valor)}`
                    }
                />
                <ChartTooltip
                    cursor={{ strokeDasharray: '3 4' }}
                    content={
                        <ChartTooltipContent
                            indicator="line"
                            labelFormatter={(clave) =>
                                etiquetaLarga(
                                    typeof clave === 'string' ? clave : '',
                                    serie.escala,
                                )
                            }
                            formatter={soles}
                        />
                    }
                />
                <Area
                    dataKey="ventas"
                    type="monotone"
                    stroke="var(--color-ventas)"
                    strokeWidth={2.5}
                    fill="url(#relleno-ventas)"
                    fillOpacity={1}
                    activeDot={{ r: 4, strokeWidth: 0 }}
                    animationDuration={700}
                />
                {serie.compras && (
                    <Line
                        dataKey="compras"
                        type="monotone"
                        stroke="var(--color-compras)"
                        strokeWidth={1.5}
                        strokeDasharray="4 4"
                        dot={false}
                        activeDot={{ r: 3, strokeWidth: 0 }}
                        animationDuration={700}
                    />
                )}
            </AreaChart>
        </ChartContainer>
    );
}

export const ESTADOS_SUNAT = [
    { clave: 'aceptados', nombre: 'Aceptados', color: 'var(--exito)' },
    { clave: 'en_proceso', nombre: 'En proceso', color: 'var(--aviso)' },
    {
        clave: 'con_problemas',
        nombre: 'Con problemas',
        color: 'var(--destructive)',
    },
    {
        clave: 'anulados',
        nombre: 'Anulados',
        color: 'color-mix(in oklab, var(--muted-foreground) 45%, transparent)',
    },
] as const;

/** Anillo con el estado de los comprobantes; el total, al centro. */
export function GraficoSunat({ sunat }: { sunat: Sunat }) {
    const config = Object.fromEntries(
        ESTADOS_SUNAT.map(({ clave, nombre, color }) => [
            clave,
            { label: nombre, color },
        ]),
    ) satisfies ChartConfig;
    const datos = ESTADOS_SUNAT.map(({ clave, color }) => ({
        clave,
        cantidad: sunat[clave],
        fill: color,
    })).filter(({ cantidad }) => cantidad > 0);

    return (
        <ChartContainer
            config={config}
            className="relative aspect-square h-40 shrink-0"
        >
            <PieChart>
                <ChartTooltip
                    content={<ChartTooltipContent hideLabel nameKey="clave" />}
                />
                <Pie
                    data={
                        datos.length
                            ? datos
                            : [
                                  {
                                      clave: 'vacio',
                                      cantidad: 1,
                                      fill: 'var(--muted)',
                                  },
                              ]
                    }
                    dataKey="cantidad"
                    nameKey="clave"
                    innerRadius="68%"
                    outerRadius="100%"
                    paddingAngle={datos.length > 1 ? 3 : 0}
                    cornerRadius={4}
                    strokeWidth={0}
                    animationDuration={700}
                >
                    {(datos.length ? datos : [{ fill: 'var(--muted)' }]).map(
                        (dato, indice) => (
                            <Cell key={indice} fill={dato.fill} />
                        ),
                    )}
                </Pie>
            </PieChart>
        </ChartContainer>
    );
}

/** Barras horizontales: métodos de pago o sucursales. */
/** Colores fijos de los métodos más comunes: Yape en violeta, como su marca. */
const CONOCIDOS: Record<string, string> = {
    efectivo: 'var(--chart-1)',
    tarjeta: 'var(--chart-2)',
    plin: 'var(--chart-3)',
    yape: 'var(--chart-4)',
    transferencia: 'var(--chart-5)',
};

/** El color sigue a lo que se mide, no a su puesto: no cambia al reordenarse. */
export function colorDe(nombre: string): string {
    const clave = nombre.trim().toLowerCase();

    if (CONOCIDOS[clave]) {
        return CONOCIDOS[clave];
    }

    let suma = 0;

    for (let indice = 0; indice < clave.length; indice++) {
        suma += clave.charCodeAt(indice);
    }

    return `var(--chart-${(suma % 5) + 1})`;
}

export function GraficoBarras({
    datos,
    nombre,
}: {
    datos: Importe[];
    nombre: string;
}) {
    const config = {
        total: { label: nombre, color: 'var(--chart-1)' },
    } satisfies ChartConfig;
    const filas = datos.map(({ nombre: etiqueta, total }) => ({
        etiqueta,
        total: Number(total),
    }));

    return (
        <ChartContainer
            config={config}
            className="aspect-auto w-full"
            style={{ height: Math.max(filas.length * 40, 80) }}
        >
            <BarChart
                data={filas}
                layout="vertical"
                margin={{ left: 0, right: 8, top: 0, bottom: 0 }}
            >
                <XAxis type="number" hide />
                <YAxis
                    type="category"
                    dataKey="etiqueta"
                    tickLine={false}
                    axisLine={false}
                    width={96}
                    tickFormatter={(texto: string) =>
                        texto.length > 13 ? `${texto.slice(0, 12)}…` : texto
                    }
                />
                <ChartTooltip
                    cursor={false}
                    content={
                        <ChartTooltipContent hideIndicator formatter={soles} />
                    }
                />
                <Bar
                    dataKey="total"
                    radius={6}
                    barSize={18}
                    animationDuration={700}
                >
                    {filas.map(({ etiqueta }) => (
                        <Cell key={etiqueta} fill={colorDe(etiqueta)} />
                    ))}
                </Bar>
            </BarChart>
        </ChartContainer>
    );
}

/** Margen de utilidad como un anillo que se llena. */
export function AnilloMargen({ margen }: { margen: number }) {
    const config = {
        margen: {
            label: 'Margen',
            color: margen > 0 ? 'var(--exito)' : 'var(--destructive)',
        },
    } satisfies ChartConfig;

    return (
        <ChartContainer config={config} className="aspect-square h-24 shrink-0">
            <RadialBarChart
                data={[
                    {
                        margen: Math.max(0, Math.min(100, margen)),
                        fill: 'var(--color-margen)',
                    },
                ]}
                startAngle={90}
                endAngle={-270}
                innerRadius="78%"
                outerRadius="100%"
            >
                <PolarAngleAxis type="number" domain={[0, 100]} tick={false} />
                <RadialBar
                    dataKey="margen"
                    background
                    cornerRadius={10}
                    animationDuration={700}
                />
            </RadialBarChart>
        </ChartContainer>
    );
}

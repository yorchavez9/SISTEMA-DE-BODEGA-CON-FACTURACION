import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { ArrowDownRight, ArrowRight, ArrowUpRight, Minus } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { formatearSoles } from '@/lib/formato';
import { cn } from '@/lib/utils';

/** Colores de la paleta de gráficos para el icono de cada bloque. */
export type Tono = 'naranja' | 'azul' | 'aqua' | 'violeta' | 'rosa' | 'verde';

const TONOS: Record<Tono, string> = {
    naranja: 'var(--chart-1)',
    azul: 'var(--chart-2)',
    aqua: 'var(--chart-3)',
    violeta: 'var(--chart-4)',
    rosa: 'var(--chart-5)',
    verde: 'var(--exito)',
};

/**
 * Bloque del panel: superficie suave, título con icono de color y, si lo hay,
 * un acceso al detalle. Sin bordes ni sombras: el espacio separa.
 */
export function Tarjeta({
    titulo,
    icono: Icono,
    tono = 'naranja',
    enlace,
    accion = 'Ver detalle',
    extra,
    className,
    children,
}: {
    titulo: string;
    icono: LucideIcon;
    tono?: Tono;
    enlace?: NonNullable<InertiaLinkProps['href']>;
    accion?: string;
    extra?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            aria-label={titulo}
            className={cn(
                'flex min-w-0 animate-in flex-col gap-4 panel p-5 duration-500 fade-in-0 slide-in-from-bottom-1 motion-reduce:animate-none',
                className,
            )}
        >
            <header className="flex items-center gap-3">
                <span
                    className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-(--tono)/18 text-(--tono)"
                    style={{ '--tono': TONOS[tono] } as CSSProperties}
                >
                    <Icono className="size-4" aria-hidden="true" />
                </span>
                <h2 className="min-w-0 flex-1 truncate text-sm font-medium">
                    {titulo}
                </h2>
                {extra}
                {enlace && (
                    <Link
                        href={enlace}
                        className="group inline-flex shrink-0 items-center gap-1 rounded-md px-1.5 py-0.5 text-xs text-muted-foreground transition-colors hover:text-foreground focus-visible:foco"
                    >
                        {accion}
                        <ArrowRight className="size-3 transition-transform group-hover:translate-x-0.5" />
                    </Link>
                )}
            </header>
            {children}
        </section>
    );
}

/**
 * Cuánto cambió frente al período anterior. Bajar no siempre es malo
 * (los gastos), así que quien lo usa puede invertir el sentido.
 */
export function Variacion({
    valor,
    comparacion,
    inverso = false,
    className,
}: {
    valor: string | null;
    comparacion?: string;
    inverso?: boolean;
    className?: string;
}) {
    if (valor === null) {
        return (
            <span className={cn('text-xs text-muted-foreground', className)}>
                Sin datos previos para comparar
            </span>
        );
    }

    const numero = Number(valor);
    const Icono =
        numero > 0 ? ArrowUpRight : numero < 0 ? ArrowDownRight : Minus;
    const bueno = inverso ? numero < 0 : numero > 0;

    return (
        <span
            className={cn(
                'inline-flex flex-wrap items-center gap-1.5 text-xs',
                className,
            )}
        >
            <span
                className={cn(
                    'inline-flex items-center gap-0.5 rounded-md px-1.5 py-0.5 font-medium tabular-nums',
                    numero === 0
                        ? 'bg-muted text-muted-foreground'
                        : bueno
                          ? 'bg-muted text-primary-texto'
                          : 'bg-destructive/10 text-destructive-foreground',
                )}
            >
                <Icono className="size-3" aria-hidden="true" />
                {numero > 0 ? '+' : ''}
                {numero.toLocaleString('es-PE', { maximumFractionDigits: 1 })}%
            </span>
            {comparacion && (
                <span className="text-muted-foreground">{comparacion}</span>
            )}
        </span>
    );
}

/** Lista con barra de proporción: el primero marca el 100 %. */
export function ListaProporcional({
    filas,
    vacio,
    tono = 'naranja',
}: {
    tono?: Tono;
    filas: {
        clave: string | number;
        nombre: string;
        total: string;
        detalle?: string;
    }[];
    vacio: string;
}) {
    if (filas.length === 0) {
        return (
            <p className="py-6 text-center text-sm text-muted-foreground">
                {vacio}
            </p>
        );
    }

    const mayor = Math.max(...filas.map(({ total }) => Number(total)), 1);

    return (
        <ol
            className="space-y-3.5"
            style={{ '--tono': TONOS[tono] } as CSSProperties}
        >
            {filas.map(({ clave, nombre, total, detalle }, posicion) => (
                <li key={clave} className="group">
                    <div className="flex items-baseline gap-3 text-sm">
                        <span className="w-4 shrink-0 text-xs text-muted-foreground tabular-nums">
                            {posicion + 1}
                        </span>
                        <span
                            className="min-w-0 flex-1 truncate"
                            title={nombre}
                        >
                            {nombre}
                        </span>
                        {detalle && (
                            <span className="shrink-0 text-xs text-muted-foreground">
                                {detalle}
                            </span>
                        )}
                        <span className="shrink-0 font-medium tabular-nums">
                            {formatearSoles(total)}
                        </span>
                    </div>
                    <div className="mt-1.5 ml-7 h-2 overflow-hidden rounded-full bg-(--tono)/12">
                        <div
                            className="h-full rounded-full bg-linear-to-r from-(--tono)/75 to-(--tono) transition-[width] duration-700 ease-out"
                            style={{
                                width: `${Math.max((Number(total) / mayor) * 100, 2)}%`,
                            }}
                        />
                    </div>
                </li>
            ))}
        </ol>
    );
}

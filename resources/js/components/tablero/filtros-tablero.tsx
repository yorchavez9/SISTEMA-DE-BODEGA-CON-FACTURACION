import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Filtro } from '@/components/shared/filtros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { FiltrosPanel } from './tipos';

const PERIODOS: { valor: FiltrosPanel['periodo']; etiqueta: string }[] = [
    { valor: 'hoy', etiqueta: 'Hoy' },
    { valor: 'ayer', etiqueta: 'Ayer' },
    { valor: 'semana', etiqueta: 'Semana' },
    { valor: 'mes', etiqueta: 'Mes' },
    { valor: 'anio', etiqueta: 'Año' },
    { valor: 'personalizado', etiqueta: 'Fechas' },
];

const TIPOS = [
    { valor: 'todos', etiqueta: 'Todos los documentos' },
    { valor: '03', etiqueta: 'Boletas' },
    { valor: '01', etiqueta: 'Facturas' },
    { valor: '00', etiqueta: 'Notas de venta' },
];

/** Con qué se compara cada período, para leer bien el porcentaje. */
export const COMPARACION: Record<FiltrosPanel['periodo'], string> = {
    hoy: 'vs. ayer',
    ayer: 'vs. el día anterior',
    semana: 'vs. la semana pasada',
    mes: 'vs. el mismo tramo del mes pasado',
    anio: 'vs. el mismo tramo del año pasado',
    personalizado: 'vs. los días previos',
};

/** Todo el panel cambia junto: una sola visita, solo con los datos del panel. */
function aplicar(filtros: FiltrosPanel) {
    router.get(
        dashboard.url({
            query: {
                periodo: filtros.periodo,
                ...(filtros.periodo === 'personalizado'
                    ? { desde: filtros.desde, hasta: filtros.hasta }
                    : {}),
                ...(filtros.sucursal ? { sucursal: filtros.sucursal } : {}),
                ...(filtros.tipo ? { tipo: filtros.tipo } : {}),
            },
        }),
        {},
        {
            only: ['panel'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

export function FiltrosTablero({
    filtros,
    sucursales,
}: {
    filtros: FiltrosPanel;
    sucursales: { valor: string; etiqueta: string }[];
}) {
    const [fechas, setFechas] = useState({
        desde: filtros.desde,
        hasta: filtros.hasta,
    });
    const [personalizando, setPersonalizando] = useState(
        filtros.periodo === 'personalizado',
    );
    const cambiar = (cambio: Partial<FiltrosPanel>) =>
        aplicar({ ...filtros, ...cambio });

    return (
        <div className="flex flex-wrap items-center gap-2">
            <div
                role="group"
                aria-label="Período"
                className="scrollbar-none flex max-w-full gap-0.5 overflow-x-auto rounded-xl bg-muted p-1"
            >
                {PERIODOS.map(({ valor, etiqueta }) => {
                    const actual = personalizando
                        ? valor === 'personalizado'
                        : filtros.periodo === valor;

                    return (
                        <button
                            key={valor}
                            type="button"
                            aria-pressed={actual}
                            onClick={() => {
                                setPersonalizando(valor === 'personalizado');

                                if (valor !== 'personalizado') {
                                    cambiar({ periodo: valor });
                                }
                            }}
                            className={cn(
                                'rounded-lg px-3 py-1.5 text-sm whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:foco-interno',
                                actual &&
                                    'bg-background font-medium text-foreground',
                            )}
                        >
                            {etiqueta}
                        </button>
                    );
                })}
            </div>
            {personalizando && (
                <form
                    className="flex animate-in flex-wrap items-center gap-2 fade-in-0 slide-in-from-left-1"
                    onSubmit={(evento) => {
                        evento.preventDefault();
                        cambiar({ periodo: 'personalizado', ...fechas });
                    }}
                >
                    <Input
                        type="date"
                        aria-label="Desde"
                        value={fechas.desde}
                        max={fechas.hasta}
                        onChange={(e) =>
                            setFechas({ ...fechas, desde: e.target.value })
                        }
                        className="w-auto"
                    />
                    <Input
                        type="date"
                        aria-label="Hasta"
                        value={fechas.hasta}
                        min={fechas.desde}
                        onChange={(e) =>
                            setFechas({ ...fechas, hasta: e.target.value })
                        }
                        className="w-auto"
                    />
                    <Button type="submit" variant="outline">
                        Aplicar
                    </Button>
                </form>
            )}
            {sucursales.length > 0 && (
                <Filtro
                    etiqueta="Sucursal"
                    valor={filtros.sucursal}
                    opciones={[
                        { valor: 'todas', etiqueta: 'Todas las sucursales' },
                        ...sucursales,
                    ]}
                    onCambiar={(sucursal) => cambiar({ sucursal })}
                />
            )}
            <Filtro
                etiqueta="Tipo de documento"
                valor={filtros.tipo || 'todos'}
                opciones={TIPOS}
                onCambiar={(tipo) =>
                    cambiar({ tipo: tipo === 'todos' ? '' : tipo })
                }
            />
        </div>
    );
}

import { Link, router } from '@inertiajs/react';
import { Download, Info } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';
import { GraficoColumnas } from '@/components/shared/grafico-columnas';
import { Indicador } from '@/components/shared/indicador';
import { Pagina } from '@/components/shared/pagina';
import type { Opcion } from '@/components/shared/seleccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    formatearCantidad,
    formatearDia,
    formatearFecha,
    formatearMes,
    formatearSoles,
} from '@/lib/formato';
import { cn } from '@/lib/utils';
import { exportar, index } from '@/routes/reportes';

type Formato =
    | 'texto'
    | 'entero'
    | 'cantidad'
    | 'dinero'
    | 'porcentaje'
    | 'dia'
    | 'mes'
    | 'fecha_hora';

type Valor = string | number | null | undefined;
type Fila = Record<string, Valor>;
type Filtros = {
    desde: string;
    hasta: string;
    agrupar: string;
    sucursal: string;
};

type Props = {
    tipo: string;
    tipos: Opcion[];
    filtros: Filtros;
    recortado: boolean;
    hoy: string;
    agrupaciones: Opcion[];
    sucursales: Opcion[];
    reporte: {
        columnas: { clave: string; titulo: string; formato: Formato }[];
        filas: Fila[];
        cantidad: number;
        totales: Fila;
        resumen: { titulo: string; valor: Valor; formato: Formato }[];
        grafico: {
            titulo: string;
            etiqueta: string;
            valor: string;
            formato: Formato;
        } | null;
        nota: string | null;
    };
};

/** Con más columnas ya no se distinguen; queda la tabla. */
const PUNTOS_MAXIMOS = 92;

const NUMERICOS: Formato[] = ['entero', 'cantidad', 'dinero', 'porcentaje'];

function mostrar(valor: Valor, formato: Formato): string {
    if (valor === null || valor === undefined) {
        return '—';
    }

    switch (formato) {
        case 'dinero':
            return formatearSoles(valor);
        case 'entero':
        case 'cantidad':
            return formatearCantidad(valor);
        case 'porcentaje':
            return `${formatearCantidad(valor)} %`;
        case 'dia':
            return formatearDia(String(valor));
        case 'mes':
            return formatearMes(String(valor));
        case 'fecha_hora':
            return formatearFecha(String(valor));
        default:
            return String(valor);
    }
}

/** Suma días a una fecha sin hora; en UTC no hay cambios de día. */
function mover(fecha: string, dias: number): string {
    const dia = new Date(`${fecha}T00:00:00Z`);
    dia.setUTCDate(dia.getUTCDate() + dias);

    return dia.toISOString().slice(0, 10);
}

function rangos(
    hoy: string,
): { nombre: string; desde: string; hasta: string }[] {
    const inicioDeMes = `${hoy.slice(0, 7)}-01`;
    const finAnterior = mover(inicioDeMes, -1);

    return [
        { nombre: 'Hoy', desde: hoy, hasta: hoy },
        { nombre: 'Ayer', desde: mover(hoy, -1), hasta: mover(hoy, -1) },
        { nombre: '7 días', desde: mover(hoy, -6), hasta: hoy },
        { nombre: 'Este mes', desde: inicioDeMes, hasta: hoy },
        {
            nombre: 'Mes anterior',
            desde: `${finAnterior.slice(0, 7)}-01`,
            hasta: finAnterior,
        },
        { nombre: 'Este año', desde: `${hoy.slice(0, 4)}-01-01`, hasta: hoy },
    ];
}

function Fechas({
    filtros,
    onAplicar,
}: {
    filtros: Filtros;
    onAplicar: (cambio: Partial<Filtros>) => void;
}) {
    const [desde, setDesde] = useState(filtros.desde);
    const [hasta, setHasta] = useState(filtros.hasta);

    const aplicar = (evento: FormEvent) => {
        evento.preventDefault();
        onAplicar({ desde, hasta });
    };

    return (
        <form onSubmit={aplicar} className="flex flex-wrap items-center gap-2">
            <Input
                type="date"
                aria-label="Desde"
                className="w-auto"
                required
                value={desde}
                onChange={(evento) => setDesde(evento.target.value)}
            />
            <Input
                type="date"
                aria-label="Hasta"
                className="w-auto"
                required
                value={hasta}
                onChange={(evento) => setHasta(evento.target.value)}
            />
            <Button type="submit" variant="outline">
                Aplicar
            </Button>
        </form>
    );
}

export default function Reportes({
    tipo,
    tipos,
    filtros,
    recortado,
    hoy,
    agrupaciones,
    sucursales,
    reporte,
}: Props) {
    const [cargando, setCargando] = useState(false);
    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(index(tipo, { query: { ...filtros, ...cambio } }), {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setCargando(true),
            onFinish: () => setCargando(false),
        });
    // Al cambiar de reporte se conservan las fechas y la sucursal.
    const { agrupar: _, ...comunes } = filtros;
    const { grafico, columnas, filas, totales } = reporte;
    const hayTotales = Object.keys(totales).length > 0 && filas.length > 0;
    const conTotal: Fila[] = hayTotales ? [...filas, totales] : filas;

    const tabla: Columna<Fila>[] = columnas.map((columna, posicion) => ({
        clave: columna.clave,
        titulo: columna.titulo,
        numerica: NUMERICOS.includes(columna.formato),
        celda: (fila) => {
            if (fila !== totales) {
                return mostrar(fila[columna.clave], columna.formato);
            }

            return (
                <span className="font-semibold">
                    {posicion === 0
                        ? 'Total'
                        : columna.clave in totales &&
                          mostrar(totales[columna.clave], columna.formato)}
                </span>
            );
        },
    }));

    return (
        <Pagina
            titulo="Reportes"
            descripcion="Resultados del negocio por fechas"
            acciones={
                <Button variant="outline" asChild>
                    <a href={exportar.url(tipo, { query: filtros })}>
                        <Download /> Excel
                    </a>
                </Button>
            }
        >
            <nav
                aria-label="Tipo de reporte"
                className="mb-6 flex gap-1 overflow-x-auto border-b"
            >
                {tipos.map(({ valor, etiqueta }) => (
                    <Link
                        key={valor}
                        href={index(valor, { query: comunes })}
                        aria-current={valor === tipo ? 'page' : undefined}
                        className={cn(
                            '-mb-px border-b-2 border-transparent px-3 py-2 text-sm whitespace-nowrap text-muted-foreground hover:text-foreground',
                            valor === tipo &&
                                'border-primary font-medium text-foreground',
                        )}
                    >
                        {etiqueta}
                    </Link>
                ))}
            </nav>

            <div className="mb-6 space-y-3">
                <div className="flex flex-wrap gap-2">
                    {rangos(hoy).map(({ nombre, desde, hasta }) => {
                        const activo =
                            desde === filtros.desde && hasta === filtros.hasta;

                        return (
                            <Button
                                key={nombre}
                                size="sm"
                                variant={activo ? 'secondary' : 'ghost'}
                                aria-pressed={activo}
                                onClick={() => filtrar({ desde, hasta })}
                            >
                                {nombre}
                            </Button>
                        );
                    })}
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Fechas
                        key={`${filtros.desde}${filtros.hasta}`}
                        filtros={filtros}
                        onAplicar={filtrar}
                    />
                    {agrupaciones.length > 1 && (
                        <Filtro
                            etiqueta="Agrupar"
                            valor={filtros.agrupar}
                            opciones={agrupaciones}
                            onCambiar={(agrupar) => filtrar({ agrupar })}
                        />
                    )}
                    {sucursales.length > 1 && (
                        <Filtro
                            etiqueta="Sucursal"
                            valor={filtros.sucursal}
                            opciones={[
                                ...sucursales,
                                {
                                    valor: 'todas',
                                    etiqueta: 'Todas las sucursales',
                                },
                            ]}
                            onCambiar={(sucursal) => filtrar({ sucursal })}
                        />
                    )}
                </div>
            </div>

            <div
                className={cn(
                    'space-y-6 transition-opacity',
                    cargando && 'opacity-60',
                )}
                aria-busy={cargando}
            >
                {recortado && (
                    <Alert>
                        <Info />
                        <AlertDescription>
                            Se muestra un año como máximo: desde el{' '}
                            {formatearDia(filtros.desde)}.
                        </AlertDescription>
                    </Alert>
                )}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {reporte.resumen.map(({ titulo, valor, formato }) => (
                        <Indicador
                            key={titulo}
                            titulo={titulo}
                            valor={mostrar(valor, formato)}
                        />
                    ))}
                </div>
                {grafico &&
                    filas.length > 1 &&
                    reporte.cantidad <= PUNTOS_MAXIMOS && (
                        <GraficoColumnas
                            titulo={grafico.titulo}
                            formatear={(valor) =>
                                mostrar(valor, grafico.formato)
                            }
                            puntos={filas.map((fila) => {
                                const fecha = String(fila[grafico.etiqueta]);
                                const esMes = fecha.length === 7;

                                return {
                                    etiqueta: mostrar(
                                        fecha,
                                        esMes ? 'mes' : 'dia',
                                    ),
                                    corta: esMes
                                        ? formatearMes(fecha)
                                        : formatearDia(fecha).slice(0, 5),
                                    valor: String(fila[grafico.valor]),
                                };
                            })}
                        />
                    )}
                <div className="space-y-2">
                    <DataTable
                        columnas={tabla}
                        filas={conTotal}
                        claveFila={(fila) => conTotal.indexOf(fila)}
                        vacio="No hay movimientos en estas fechas."
                    />
                    {reporte.cantidad > filas.length && (
                        <p className="text-sm text-muted-foreground">
                            Se muestran {filas.length} de {reporte.cantidad}{' '}
                            filas. El total las incluye todas; descarga el Excel
                            para verlas.
                        </p>
                    )}
                    {reporte.nota && (
                        <p className="text-sm text-muted-foreground">
                            {reporte.nota}
                        </p>
                    )}
                </div>
            </div>
        </Pagina>
    );
}

Reportes.layout = {
    breadcrumbs: [{ title: 'Reportes', href: index() }],
};

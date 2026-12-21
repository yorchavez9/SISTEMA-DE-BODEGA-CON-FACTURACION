import { Link, router } from '@inertiajs/react';
import {
    ArrowDownToLine,
    ArrowUpFromLine,
    CalendarClock,
    ChevronDown,
    ClipboardCheck,
    ClipboardList,
    History,
    SlidersHorizontal,
} from 'lucide-react';
import { Busqueda } from '@/components/shared/busqueda';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Paginacion } from '@/components/shared/paginacion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useModal } from '@/hooks/use-modal';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearCantidad, formatearSoles } from '@/lib/formato';
import { index as conteos } from '@/routes/conteos';
import { index, kardex } from '@/routes/inventario';
import { index as vencimientos } from '@/routes/vencimientos';
import type { Paginado } from '@/types/paginacion';
import { FormularioLimites, FormularioMovimiento } from './formularios-stock';
import type { Existencia } from './formularios-stock';

const OPERACIONES = {
    entrada: { titulo: 'Entrada', icono: ArrowDownToLine },
    salida: { titulo: 'Salida', icono: ArrowUpFromLine },
    ajuste: { titulo: 'Ajuste por conteo', icono: ClipboardCheck },
    limites: { titulo: 'Mínimo y máximo', icono: SlidersHorizontal },
};

type Operacion = keyof typeof OPERACIONES;

const operaciones = Object.keys(OPERACIONES) as Operacion[];

type Filtros = { buscar: string; stock: string };

type Props = {
    existencias: Paginado<Existencia>;
    filtros: Filtros;
    resumen: { bajos: number; agotados: number; valor: string | null };
};

function Nivel({ nivel }: { nivel: Existencia['nivel'] }) {
    if (nivel === 'agotado') {
        return <Badge variant="destructive">Agotado</Badge>;
    }

    return nivel === 'bajo' ? (
        <Badge className="bg-amber-500 text-black">Stock bajo</Badge>
    ) : (
        <Badge variant="secondary">Normal</Badge>
    );
}

export default function Existencias({ existencias, filtros, resumen }: Props) {
    const modal = useModal<{ operacion: Operacion; fila: Existencia }>();
    const puede = usePermisos();
    const mueve = puede('inventario.mover');

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(index({ query: { ...filtros, ...cambio } }), {
            preserveState: true,
        });

    const columnas: Columna<Existencia>[] = [
        {
            clave: 'producto',
            titulo: 'Producto',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.nombre}</span>
                    <span className="block text-sm text-muted-foreground">
                        {fila.codigo_interno}
                        {!fila.activo && ' · Inactivo'}
                    </span>
                </>
            ),
        },
        {
            clave: 'nivel',
            titulo: 'Estado',
            celda: (fila) => <Nivel nivel={fila.nivel} />,
            secundaria: true,
        },
        {
            clave: 'cantidad',
            titulo: 'Stock',
            celda: (fila) => (
                <>
                    {formatearCantidad(fila.cantidad)}
                    <span className="block text-sm text-muted-foreground">
                        {fila.unidad}
                    </span>
                    {fila.nivel !== 'normal' && (
                        <span className="md:hidden">
                            <Nivel nivel={fila.nivel} />
                        </span>
                    )}
                </>
            ),
            numerica: true,
        },
        {
            clave: 'minimo',
            titulo: 'Mínimo',
            celda: (fila) => formatearCantidad(fila.stock_minimo),
            numerica: true,
            secundaria: true,
        },
    ];

    if (puede('costos.ver')) {
        columnas.push(
            {
                clave: 'costo',
                titulo: 'Costo promedio',
                celda: (fila) => formatearSoles(fila.costo ?? 0),
                numerica: true,
                secundaria: true,
            },
            {
                clave: 'valor',
                titulo: 'Valor',
                celda: (fila) => formatearSoles(fila.valor ?? 0),
                numerica: true,
                secundaria: true,
            },
        );
    }

    columnas.push({
        clave: 'acciones',
        titulo: '',
        numerica: true,
        celda: (fila) => (
            <div className="flex justify-end gap-1">
                <Button variant="ghost" size="sm" asChild>
                    <Link
                        href={kardex(fila.id)}
                        aria-label={`Kardex de ${fila.nombre}`}
                    >
                        <History />
                        <span className="hidden sm:inline">Kardex</span>
                    </Link>
                </Button>
                {mueve && (
                    <DropdownMenu modal={false}>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="outline"
                                size="sm"
                                aria-label={`Mover stock de ${fila.nombre}`}
                            >
                                Mover <ChevronDown />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            {operaciones.map((operacion) => {
                                const { titulo, icono: Icono } =
                                    OPERACIONES[operacion];

                                return (
                                    <DropdownMenuItem
                                        key={operacion}
                                        onSelect={() =>
                                            modal.abrir({ operacion, fila })
                                        }
                                    >
                                        <Icono /> {titulo}
                                    </DropdownMenuItem>
                                );
                            })}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
        ),
    });

    const abierta = modal.registro;

    return (
        <Pagina
            titulo="Inventario"
            descripcion="Stock de la sucursal en la que trabajas"
            acciones={
                <>
                    <Button variant="outline" asChild>
                        <Link href={vencimientos()}>
                            <CalendarClock /> Vencimientos
                        </Link>
                    </Button>
                    {mueve && (
                        <Button variant="outline" asChild>
                            <Link href={conteos()}>
                                <ClipboardList /> Conteo físico
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            <dl className="mb-6 grid gap-3 sm:grid-cols-3">
                {[
                    ['Stock bajo', resumen.bajos],
                    ['Agotados', resumen.agotados],
                    ...(resumen.valor === null
                        ? []
                        : [
                              [
                                  'Valor del inventario',
                                  formatearSoles(resumen.valor),
                              ],
                          ]),
                ].map(([titulo, valor]) => (
                    <div key={titulo} className="rounded-xl border p-4">
                        <dt className="text-sm text-muted-foreground">
                            {titulo}
                        </dt>
                        <dd className="text-2xl font-semibold tabular-nums">
                            {valor}
                        </dd>
                    </div>
                ))}
            </dl>
            <div className="mb-4 flex flex-wrap gap-2">
                <Busqueda
                    valor={filtros.buscar}
                    etiqueta="Buscar por nombre o código"
                    onBuscar={(buscar) => filtrar({ buscar })}
                />
                <Filtro
                    etiqueta="Nivel de stock"
                    valor={filtros.stock}
                    opciones={[
                        { valor: 'todos', etiqueta: 'Todo el stock' },
                        { valor: 'bajo', etiqueta: 'Stock bajo' },
                        { valor: 'agotado', etiqueta: 'Agotados' },
                    ]}
                    onCambiar={(stock) => filtrar({ stock })}
                />
            </div>
            <DataTable
                columnas={columnas}
                filas={existencias.data}
                claveFila={(fila) => fila.id}
                vacio="No hay productos que mostrar."
            />
            <Paginacion pagina={existencias} />
            {abierta && (
                <Modal
                    abierto={modal.abierto}
                    onCerrar={modal.cerrar}
                    icono={OPERACIONES[abierta.operacion].icono}
                    titulo={OPERACIONES[abierta.operacion].titulo}
                    descripcion={abierta.fila.nombre}
                >
                    {abierta.operacion === 'limites' ? (
                        <FormularioLimites
                            existencia={abierta.fila}
                            onCerrar={modal.cerrar}
                        />
                    ) : (
                        <FormularioMovimiento
                            existencia={abierta.fila}
                            tipo={abierta.operacion}
                            onCerrar={modal.cerrar}
                        />
                    )}
                </Modal>
            )}
        </Pagina>
    );
}

Existencias.layout = {
    breadcrumbs: [{ title: 'Inventario', href: index() }],
};

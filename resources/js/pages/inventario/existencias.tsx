import { Link, router } from '@inertiajs/react';
import {
    ArrowDownToLine,
    ArrowLeftRight,
    ArrowUpFromLine,
    CalendarClock,
    ClipboardCheck,
    ClipboardList,
    History,
    SlidersHorizontal,
} from 'lucide-react';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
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
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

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
        <Badge variant="aviso">Stock bajo</Badge>
    ) : (
        <Badge variant="secondary">Normal</Badge>
    );
}

export default function Existencias({ existencias, filtros, resumen }: Props) {
    const modal = useModal<{ operacion: Operacion; fila: Existencia }>();
    const puede = usePermisos();
    const mueve = puede('inventario.mover');

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(
            index({ query: { ...filtros, ...cambio, orden: ordenElegido() } }),
            {
                preserveState: true,
            },
        );

    const columnas: Columna<Existencia>[] = [
        {
            clave: 'producto',
            ordenable: true,
            titulo: 'Producto',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.nombre}</span>
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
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
            ordenable: true,
            titulo: 'Stock',
            celda: (fila) => (
                <>
                    {formatearCantidad(fila.cantidad)}
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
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
            ordenable: true,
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
                ordenable: true,
                titulo: 'Costo promedio',
                celda: (fila) => formatearSoles(fila.costo ?? 0),
                numerica: true,
                secundaria: true,
            },
            {
                clave: 'valor',
                ordenable: true,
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
            <AccionesFila>
                <AccionFila
                    etiqueta="Kardex"
                    icono={History}
                    href={kardex(fila.id)}
                    aria-label={`Kardex de ${fila.nombre}`}
                />
                {mueve && (
                    <DropdownMenu modal={false}>
                        <DropdownMenuTrigger asChild>
                            <AccionFila
                                etiqueta="Mover stock"
                                icono={ArrowLeftRight}
                                tono="principal"
                                aria-label={`Mover stock de ${fila.nombre}`}
                            />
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
            </AccionesFila>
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
                    <div key={titulo} className="panel p-4">
                        <dt className="text-sm text-muted-foreground">
                            {titulo}
                        </dt>
                        <dd className="text-2xl font-semibold tabular-nums">
                            {valor}
                        </dd>
                    </div>
                ))}
            </dl>
            <DataTable
                columnas={columnas}
                filas={existencias.data}
                claveFila={(fila) => fila.id}
                vacio="No hay productos que mostrar."
                pagina={existencias}

                busqueda={{
                    etiqueta: 'Buscar por nombre o código',
                    valor: filtros.buscar,
                    onBuscar: (buscar) => filtrar({ buscar }),
                }}
                herramientas={
                    <>
                        {' '}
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
                    </>
                }
            />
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

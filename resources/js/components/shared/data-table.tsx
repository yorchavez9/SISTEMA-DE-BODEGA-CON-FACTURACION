'use no memo';
// TanStack Table devuelve siempre el mismo objeto `tabla`: el React Compiler
// memorizaría lo que se pinta a partir de él y la tabla no se actualizaría.

import { Link, router, usePage } from '@inertiajs/react';
import {
    flexRender,
    getCoreRowModel,
    getExpandedRowModel,
    getFilteredRowModel,
    getPaginationRowModel,
    getSortedRowModel,
    useReactTable,
} from '@tanstack/react-table';
import type {
    Cell,
    Column,
    ColumnDef,
    ExpandedState,
    FilterFn,
    SortingState,
    VisibilityState,
} from '@tanstack/react-table';
import {
    ArrowDown,
    ArrowUp,
    ChevronLeft,
    ChevronRight,
    ChevronsUpDown,
    Minus,
    Plus,
    Search,
    SearchX,
    Settings2,
    X,
} from 'lucide-react';
import {
    Fragment,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import type { ReactNode, RefObject } from 'react';
import { Vacio } from '@/components/shared/vacio';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import type { Paginado } from '@/types/paginacion';

/**
 * La tabla de datos del sistema: búsqueda, orden, columnas a elegir,
 * paginación y un ajuste al ancho real de la pantalla.
 *
 * LA REGLA: nunca hay barra de desplazamiento horizontal. Se mide cuánto
 * necesita cada columna y cuánto ancho hay (el del contenedor, no el de la
 * ventana: cambia también al plegar la barra lateral). Entran las columnas
 * más importantes que quepan; las demás pasan al detalle de la fila, detrás
 * de un botón «+». Al ensanchar vuelven solas, porque se recalcula siempre.
 *
 * Funciona en dos modos:
 * - En el navegador: con todas las filas a la mano, busca, ordena y pagina
 *   aquí mismo (las columnas con `valor`).
 * - En el servidor: con `pagina` (un paginado de Laravel), el orden va en la
 *   dirección como `?orden=clave` o `?orden=-clave`, la búsqueda la resuelve
 *   la página con `busqueda.onBuscar` y los números de página son enlaces.
 */
export type Columna<Fila> = {
    clave: string;
    titulo: string;
    celda: (fila: Fila) => ReactNode;
    /** El dato crudo: permite ordenar y buscar en el navegador. */
    valor?: (fila: Fila) => string | number | null | undefined;
    /** En tablas paginadas por el servidor: se puede ordenar por esta columna. */
    ordenable?: boolean;
    /** Importes y cantidades se alinean a la derecha. */
    numerica?: boolean;
    /** De las primeras en pasar al detalle cuando falta lugar. */
    secundaria?: boolean;
    /** Cuál aguanta más cuando falta lugar: menor aguanta más. */
    prioridad?: number;
    /** Ancho máximo del contenido: el texto se parte en vez de empujar. */
    anchoMaximo?: number;
};

type Busqueda = {
    etiqueta: string;
    /** El texto buscado, si lo guarda el servidor. */
    valor?: string;
    /** Sin esto, la tabla busca sola entre sus filas. */
    onBuscar?: (texto: string) => void;
};

type DataTableProps<Fila> = {
    columnas: Columna<Fila>[];
    filas: Fila[];
    claveFila: (fila: Fila) => string | number;
    vacio?: ReactNode;
    /** Un buscador en la barra de la tabla. */
    busqueda?: Busqueda;
    /** Filtros propios de la página, en la misma barra. */
    herramientas?: ReactNode;
    /** Botones de la página a la derecha de la barra, como «Nuevo». */
    acciones?: ReactNode;
    /** Paginación del servidor. */
    pagina?: Paginado<unknown>;
    /** Paginación en el navegador cuando no hay `pagina`. */
    porPagina?: number;
    /** La fila de totales: siempre al pie, fuera del orden y de las páginas. */
    total?: Fila;
};

/** Relleno horizontal de una celda (`px-3`: 12 + 12). */
const RELLENO = 24;
/** Lo que mide la celda del botón «+». */
const ANCHO_EXPANSOR = 52;
/** Holgura para redondeos: sin ella una tabla «justa» parte un número. */
const HOLGURA = 8;
/** El relleno del panel que envuelve la tabla (`px-2`: 8 + 8). */
const MARCO = 16;
const ACCIONES = 'acciones';

type Meta<Fila> = { columna: Columna<Fila> };

function metaDe<Fila>(columna: Column<Fila>): Columna<Fila> {
    return (columna.columnDef.meta as Meta<Fila>).columna;
}

function prioridadDe<Fila>(columna: Columna<Fila>, indice: number): number {
    if (columna.prioridad !== undefined) {
        return columna.prioridad;
    }

    // La primera columna identifica la fila; las acciones van enseguida.
    if (indice === 0) {
        return 0;
    }

    if (columna.clave === ACCIONES) {
        return 1;
    }

    if (columna.secundaria) {
        return 1000 + indice;
    }

    // El importe es lo que más se busca: se queda antes que el resto.
    return columna.numerica ? 50 + indice : 100 + indice;
}

/** Sin tildes ni mayúsculas: «Lucía» se encuentra escribiendo «lucia». */
function normalizar(texto: string): string {
    return texto
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();
}

function useAncho(ref: RefObject<HTMLDivElement | null>): number {
    const [ancho, setAncho] = useState(0);

    useLayoutEffect(() => {
        const nodo = ref.current;

        if (!nodo) {
            return;
        }

        setAncho(nodo.getBoundingClientRect().width);
        const observador = new ResizeObserver(([entrada]) => {
            if (entrada) {
                setAncho(entrada.contentRect.width);
            }
        });
        observador.observe(nodo);

        return () => observador.disconnect();
    }, [ref]);

    return ancho;
}

/** Cambia cuando termina de cargar una fuente: hay que volver a medir. */
function useFuentes(): number {
    const [cargas, setCargas] = useState(0);

    useEffect(() => {
        let vigente = true;
        const medir = () => {
            if (vigente) {
                setCargas((n) => n + 1);
            }
        };

        void document.fonts.ready.then(medir);
        document.fonts.addEventListener('loadingdone', medir);

        return () => {
            vigente = false;
            document.fonts.removeEventListener('loadingdone', medir);
        };
    }, []);

    return cargas;
}

/** El orden que trae la dirección: `nombre` o `-nombre`. */
function useOrdenServidor(): [SortingState, (orden: SortingState) => void] {
    const { url } = usePage();
    const consulta = new URLSearchParams(url.split('?')[1] ?? '');
    const orden = consulta.get('orden') ?? '';
    const actual: SortingState = orden
        ? [{ id: orden.replace(/^-/, ''), desc: orden.startsWith('-') }]
        : [];

    const ordenar = (siguiente: SortingState) => {
        const parametros = Object.fromEntries(consulta.entries());
        delete parametros.page;
        delete parametros.orden;
        const [primero] = siguiente;

        router.get(
            url.split('?')[0],
            primero
                ? {
                      ...parametros,
                      orden: `${primero.desc ? '-' : ''}${primero.id}`,
                  }
                : parametros,
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return [actual, ordenar];
}

export function DataTable<Fila>({
    columnas,
    filas,
    claveFila,
    vacio = 'No hay datos para mostrar.',
    busqueda,
    herramientas,
    acciones,
    pagina,
    porPagina = 15,
    total,
}: DataTableProps<Fila>) {
    const enServidor = pagina !== undefined;
    const buscaSola = busqueda !== undefined && !busqueda.onBuscar;
    const [ordenServidor, ordenarServidor] = useOrdenServidor();
    const [ordenLocal, setOrdenLocal] = useState<SortingState>([]);
    const [filtro, setFiltro] = useState('');
    const [visibilidad, setVisibilidad] = useState<VisibilityState>({});
    const [abiertas, setAbiertas] = useState<ExpandedState>({});

    const definiciones = useMemo<ColumnDef<Fila>[]>(
        () =>
            columnas.map((columna) => ({
                id: columna.clave,
                header: columna.titulo,
                // Siempre con valor: sin él TanStack no deja ordenar, ni
                // siquiera cuando el orden lo resuelve el servidor.
                accessorFn: (fila: Fila) => columna.valor?.(fila) ?? '',
                cell: ({ row }) => columna.celda(row.original),
                enableSorting: enServidor
                    ? Boolean(columna.ordenable)
                    : Boolean(columna.valor),
                enableHiding: columna.clave !== ACCIONES,
                sortUndefined: 'last',
                meta: { columna } satisfies Meta<Fila>,
            })),
        [columnas, enServidor],
    );

    const filtroGlobal: FilterFn<Fila> = (fila, _id, buscado: string) => {
        const texto = normalizar(buscado.trim());

        return columnas.some((columna) =>
            normalizar(String(columna.valor?.(fila.original) ?? '')).includes(
                texto,
            ),
        );
    };

    const tabla = useReactTable({
        data: filas,
        columns: definiciones,
        getRowId: (fila) => String(claveFila(fila)),
        getCoreRowModel: getCoreRowModel(),
        getSortedRowModel: enServidor ? undefined : getSortedRowModel(),
        getFilteredRowModel: buscaSola ? getFilteredRowModel() : undefined,
        getPaginationRowModel: enServidor ? undefined : getPaginationRowModel(),
        getExpandedRowModel: getExpandedRowModel(),
        getRowCanExpand: () => true,
        manualSorting: enServidor,
        manualPagination: enServidor,
        globalFilterFn: filtroGlobal,
        onSortingChange: (cambio) => {
            if (enServidor) {
                ordenarServidor(
                    typeof cambio === 'function'
                        ? cambio(ordenServidor)
                        : cambio,
                );
            } else {
                setOrdenLocal(cambio);
            }
        },
        onGlobalFilterChange: setFiltro,
        onColumnVisibilityChange: setVisibilidad,
        onExpandedChange: setAbiertas,
        autoResetPageIndex: true,
        initialState: { pagination: { pageSize: porPagina } },
        state: {
            sorting: enServidor ? ordenServidor : ordenLocal,
            globalFilter: filtro,
            columnVisibility: visibilidad,
            expanded: abiertas,
        },
    });

    const visiblesTodas = tabla.getVisibleLeafColumns();
    const filasVista = tabla.getRowModel().rows;
    const encabezados = tabla.getHeaderGroups().flatMap((g) => g.headers);

    // 1 · Medir lo que cada columna necesita, en una copia invisible.
    const contenedor = useRef<HTMLDivElement>(null);
    const ancho = useAncho(contenedor);
    const fuentes = useFuentes();
    const firma = `${visiblesTodas.map((c) => c.id).join('|')}#${filasVista.map((f) => f.id).join('|')}#${fuentes}`;
    const [medida, setMedida] = useState<{
        firma: string;
        anchos: Record<string, number>;
    } | null>(null);
    const espejo = useRef<HTMLTableElement>(null);
    // También sin filas: los encabezados solos pueden no caber.
    const hayQueMedir = medida?.firma !== firma;

    useLayoutEffect(() => {
        const nodo = espejo.current;

        if (!hayQueMedir || !nodo) {
            return;
        }

        const anchos: Record<string, number> = {};
        nodo.querySelectorAll<HTMLElement>('th[data-columna]').forEach((th) => {
            anchos[th.dataset.columna ?? ''] = Math.ceil(
                th.getBoundingClientRect().width,
            );
        });
        setMedida({ firma, anchos });
    }, [hayQueMedir, firma]);

    // 2 · Repartir: de la más a la menos importante, mientras quepan.
    const { visibles, ocultas } = useMemo(() => {
        if (!medida || ancho === 0) {
            return { visibles: visiblesTodas, ocultas: [] };
        }

        const anchoDe = (columna: Column<Fila>) => {
            const tope = metaDe(columna).anchoMaximo;

            return Math.min(
                medida.anchos[columna.id] ?? 0,
                tope === undefined
                    ? Number.POSITIVE_INFINITY
                    : Math.min(tope + RELLENO, Math.max(ancho * 0.45, 140)),
                ancho,
            );
        };

        const orden = visiblesTodas
            .map((columna, indice) => ({ columna, indice }))
            .sort(
                (a, b) =>
                    prioridadDe(metaDe(a.columna), a.indice) -
                        prioridadDe(metaDe(b.columna), b.indice) ||
                    a.indice - b.indice,
            )
            .map(({ columna }) => columna);

        const elegir = (conExpansor: boolean) => {
            const tope =
                ancho - MARCO - (conExpansor ? ANCHO_EXPANSOR : 0) - HOLGURA;
            const dentro = new Set<string>();
            let suma = 0;

            for (const columna of orden) {
                const medida = anchoDe(columna);

                if (dentro.size > 0 && suma + medida > tope) {
                    break;
                }

                dentro.add(columna.id);
                suma += medida;
            }

            return dentro;
        };

        let dentro = elegir(false);

        if (dentro.size < visiblesTodas.length) {
            dentro = elegir(true);
        }

        return {
            visibles: visiblesTodas.filter((c) => dentro.has(c.id)),
            ocultas: visiblesTodas.filter((c) => !dentro.has(c.id)),
        };
    }, [visiblesTodas, medida, ancho]);

    const hayOcultas = ocultas.length > 0;
    const idsOcultas = new Set(ocultas.map((c) => c.id));
    const totalColumnas = visibles.length + (hayOcultas ? 1 : 0);
    const ocultables = tabla
        .getAllLeafColumns()
        .filter((columna) => columna.getCanHide());
    const conHerramientas =
        busqueda !== undefined ||
        herramientas !== undefined ||
        acciones !== undefined;
    // Elegir columnas: en una barra que ya existe, o en tablas anchas. En
    // una tabla chica de tres columnas el botón pesa más que la tabla.
    const conColumnas =
        ocultables.length >= (conHerramientas ? 3 : 5) &&
        (enServidor || filas.length > 0);
    const conBarra = conHerramientas || conColumnas;
    const sinCoincidencias = buscaSola && filtro !== '' && filas.length > 0;

    return (
        <div ref={contenedor} className="min-w-0 space-y-3">
            {conBarra && (
                <div className="flex flex-wrap items-center gap-2">
                    {busqueda && (
                        <Buscador
                            busqueda={busqueda}
                            local={filtro}
                            onLocal={setFiltro}
                        />
                    )}
                    {herramientas}
                    <div className="ml-auto flex flex-wrap items-center gap-2 max-sm:order-[-1]">
                        {conColumnas && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="secondary"
                                        aria-label="Columnas"
                                        className="max-sm:size-9 max-sm:px-0"
                                    >
                                        <Settings2 />
                                        <span className="max-sm:sr-only">
                                            Columnas
                                        </span>
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="w-52"
                                >
                                    <DropdownMenuLabel>
                                        Mostrar columnas
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    {ocultables.map((columna) => (
                                        <DropdownMenuCheckboxItem
                                            key={columna.id}
                                            checked={columna.getIsVisible()}
                                            onCheckedChange={(valor) =>
                                                columna.toggleVisibility(valor)
                                            }
                                            onSelect={(evento) =>
                                                evento.preventDefault()
                                            }
                                        >
                                            {metaDe(columna).titulo}
                                        </DropdownMenuCheckboxItem>
                                    ))}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                        {acciones}
                    </div>
                </div>
            )}

            {hayQueMedir && (
                <div
                    aria-hidden="true"
                    // Solo para medir: nada adentro puede tomar el foco.
                    inert
                    className="pointer-events-none invisible absolute top-0 left-[-99999px] w-max"
                >
                    <table ref={espejo} className="w-max text-sm">
                        <thead>
                            <tr>
                                {visiblesTodas.map((columna) => (
                                    <th
                                        key={columna.id}
                                        data-columna={columna.id}
                                        className="h-10 px-3 text-left text-[11px] font-medium tracking-[0.06em] whitespace-nowrap uppercase"
                                    >
                                        {columna.getCanSort() ? (
                                            <span className="inline-flex gap-1.5 pr-5">
                                                {metaDe(columna).titulo}
                                            </span>
                                        ) : columna.id === ACCIONES ? null : (
                                            metaDe(columna).titulo
                                        )}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {filasVista.map((fila) => (
                                <tr key={fila.id}>
                                    {fila.getVisibleCells().map((celda) => (
                                        <td
                                            key={celda.id}
                                            className="px-3 py-3 whitespace-nowrap"
                                        >
                                            {flexRender(
                                                celda.column.columnDef.cell,
                                                celda.getContext(),
                                            )}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <div className="panel px-2 py-1">
                <Table>
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
                            {hayOcultas && (
                                <TableHead className="w-12">
                                    <span className="sr-only">
                                        Ver el resto de los datos
                                    </span>
                                </TableHead>
                            )}
                            {visibles.map((columna) => {
                                const encabezado = encabezados.find(
                                    (h) => h.column.id === columna.id,
                                );
                                const meta = metaDe(columna);
                                const orden = columna.getIsSorted();

                                return (
                                    <TableHead
                                        key={columna.id}
                                        aria-sort={
                                            orden === 'asc'
                                                ? 'ascending'
                                                : orden === 'desc'
                                                  ? 'descending'
                                                  : undefined
                                        }
                                        className={cn(
                                            meta.numerica && 'text-right',
                                        )}
                                    >
                                        {columna.id === ACCIONES ? (
                                            <span className="sr-only">
                                                {meta.titulo}
                                            </span>
                                        ) : columna.getCanSort() &&
                                          encabezado ? (
                                            <CabeceraOrdenable
                                                columna={columna}
                                            />
                                        ) : (
                                            meta.titulo
                                        )}
                                    </TableHead>
                                );
                            })}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {filasVista.length === 0 && (
                            <TableRow className="hover:bg-transparent">
                                <TableCell
                                    colSpan={Math.max(totalColumnas, 1)}
                                    className="p-0 whitespace-normal"
                                >
                                    {sinCoincidencias ? (
                                        <Vacio icono={SearchX}>
                                            Nada coincide con «{filtro}».{' '}
                                            <button
                                                type="button"
                                                className="text-primary-texto underline-offset-4 hover:underline"
                                                onClick={() => setFiltro('')}
                                            >
                                                Limpiar la búsqueda
                                            </button>
                                        </Vacio>
                                    ) : (
                                        <Vacio>{vacio}</Vacio>
                                    )}
                                </TableCell>
                            </TableRow>
                        )}
                        {filasVista.map((fila) => {
                            const celdas = fila.getVisibleCells();
                            const enDetalle = celdas.filter((c) =>
                                idsOcultas.has(c.column.id),
                            );
                            const abierta =
                                fila.getIsExpanded() && enDetalle.length > 0;
                            const idDetalle = `detalle-${fila.id}`;

                            return (
                                <Fragment key={fila.id}>
                                    <TableRow
                                        className={cn(
                                            abierta &&
                                                'border-b-0 bg-foreground/[0.03]',
                                        )}
                                    >
                                        {hayOcultas && (
                                            <TableCell className="w-12 pr-0">
                                                <Button
                                                    variant="secondary"
                                                    size="icon"
                                                    className="size-7 rounded-lg"
                                                    onClick={() =>
                                                        fila.toggleExpanded()
                                                    }
                                                    aria-expanded={abierta}
                                                    aria-controls={
                                                        abierta
                                                            ? idDetalle
                                                            : undefined
                                                    }
                                                    aria-label={
                                                        abierta
                                                            ? `Ocultar los otros ${enDetalle.length} datos`
                                                            : `Ver los otros ${enDetalle.length} datos`
                                                    }
                                                >
                                                    {abierta ? (
                                                        <Minus />
                                                    ) : (
                                                        <Plus />
                                                    )}
                                                </Button>
                                            </TableCell>
                                        )}
                                        {celdas
                                            .filter(
                                                (c) =>
                                                    !idsOcultas.has(
                                                        c.column.id,
                                                    ),
                                            )
                                            .map((celda) => (
                                                <CeldaDato
                                                    key={celda.id}
                                                    celda={celda}
                                                />
                                            ))}
                                    </TableRow>
                                    {abierta && (
                                        <TableRow
                                            id={idDetalle}
                                            className="bg-foreground/[0.03] hover:bg-foreground/[0.03]"
                                        >
                                            <TableCell
                                                colSpan={totalColumnas}
                                                className="pt-0 pb-3"
                                            >
                                                <Detalle celdas={enDetalle} />
                                            </TableCell>
                                        </TableRow>
                                    )}
                                </Fragment>
                            );
                        })}
                    </TableBody>
                    {total !== undefined && filasVista.length > 0 && (
                        <TableFooter className="bg-transparent">
                            <TableRow className="hover:bg-transparent">
                                {hayOcultas && <TableCell />}
                                {visibles.map((columna) => {
                                    const meta = metaDe(columna);

                                    return (
                                        <TableCell
                                            key={columna.id}
                                            className={cn(
                                                'font-semibold',
                                                meta.numerica &&
                                                    'text-right tabular-nums',
                                            )}
                                        >
                                            {meta.celda(total)}
                                        </TableCell>
                                    );
                                })}
                            </TableRow>
                            {hayOcultas && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell
                                        colSpan={totalColumnas}
                                        className="pt-0 pb-3"
                                    >
                                        <dl className="grid gap-x-8 gap-y-2.5 sm:grid-cols-2 lg:grid-cols-3">
                                            {ocultas.map((columna) => (
                                                <div
                                                    key={columna.id}
                                                    className="flex items-center justify-between gap-3"
                                                >
                                                    <dt className="text-xs text-muted-foreground">
                                                        {metaDe(columna).titulo}
                                                    </dt>
                                                    <dd className="text-right text-sm font-semibold">
                                                        {metaDe(columna).celda(
                                                            total,
                                                        )}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableFooter>
                    )}
                </Table>
            </div>

            {enServidor ? (
                <PaginasServidor pagina={pagina} />
            ) : (
                tabla.getPageCount() > 1 && (
                    <Pie
                        resumen={rango(
                            tabla.getState().pagination.pageIndex *
                                tabla.getState().pagination.pageSize,
                            filasVista.length,
                            tabla.getFilteredRowModel().rows.length,
                        )}
                    >
                        <Button
                            variant="secondary"
                            size="icon"
                            className="size-8"
                            onClick={() => tabla.previousPage()}
                            disabled={!tabla.getCanPreviousPage()}
                            aria-label="Página anterior"
                        >
                            <ChevronLeft />
                        </Button>
                        <span className="px-1 text-sm tabular-nums">
                            {tabla.getState().pagination.pageIndex + 1} de{' '}
                            {tabla.getPageCount()}
                        </span>
                        <Button
                            variant="secondary"
                            size="icon"
                            className="size-8"
                            onClick={() => tabla.nextPage()}
                            disabled={!tabla.getCanNextPage()}
                            aria-label="Página siguiente"
                        >
                            <ChevronRight />
                        </Button>
                    </Pie>
                )
            )}
        </div>
    );
}

function CeldaDato<Fila>({ celda }: { celda: Cell<Fila, unknown> }) {
    const meta = metaDe(celda.column);
    const contenido = flexRender(
        celda.column.columnDef.cell,
        celda.getContext(),
    );

    return (
        <TableCell
            className={cn(
                meta.numerica && 'text-right tabular-nums',
                meta.clave === ACCIONES && 'w-px',
            )}
        >
            {meta.anchoMaximo ? (
                <div style={{ maxWidth: meta.anchoMaximo }}>{contenido}</div>
            ) : (
                contenido
            )}
        </TableCell>
    );
}

/** Lo que no entró en la fila, cada dato con su nombre al lado. */
function Detalle<Fila>({ celdas }: { celdas: Cell<Fila, unknown>[] }) {
    return (
        <dl className="grid gap-x-8 gap-y-2.5 sm:grid-cols-2 lg:grid-cols-3">
            {celdas.map((celda) => {
                const meta = metaDe(celda.column);

                return (
                    <div
                        key={celda.id}
                        className="flex min-w-0 items-center justify-between gap-3"
                    >
                        <dt className="shrink-0 text-xs text-muted-foreground">
                            {meta.titulo}
                        </dt>
                        <dd className="min-w-0 text-right text-sm break-words">
                            {flexRender(
                                celda.column.columnDef.cell,
                                celda.getContext(),
                            )}
                        </dd>
                    </div>
                );
            })}
        </dl>
    );
}

function CabeceraOrdenable<Fila>({ columna }: { columna: Column<Fila> }) {
    const orden = columna.getIsSorted();
    const titulo = metaDe(columna).titulo;
    const Icono =
        orden === 'asc'
            ? ArrowUp
            : orden === 'desc'
              ? ArrowDown
              : ChevronsUpDown;

    return (
        <button
            type="button"
            onClick={columna.getToggleSortingHandler()}
            className={cn(
                '-mx-1 inline-flex items-center gap-1.5 rounded-md px-1 py-0.5 uppercase outline-none hover:text-foreground focus-visible:foco',
                orden && 'text-foreground',
            )}
            aria-label={
                orden === 'asc'
                    ? `${titulo}: de menor a mayor. Activar para invertir.`
                    : orden === 'desc'
                      ? `${titulo}: de mayor a menor. Activar para quitar el orden.`
                      : `Ordenar por ${titulo}`
            }
        >
            {titulo}
            <Icono
                className={cn('size-3.5', !orden && 'opacity-50')}
                aria-hidden="true"
            />
        </button>
    );
}

/** El buscador: en el navegador filtra al escribir; en el servidor, espera una pausa. */
function Buscador({
    busqueda,
    local,
    onLocal,
}: {
    busqueda: Busqueda;
    local: string;
    onLocal: (texto: string) => void;
}) {
    const { etiqueta, valor = '', onBuscar } = busqueda;
    const [texto, setTexto] = useState(onBuscar ? valor : local);
    const enviado = useRef(valor);

    useEffect(() => {
        if (!onBuscar || texto === enviado.current) {
            return;
        }

        const espera = window.setTimeout(() => {
            enviado.current = texto;
            onBuscar(texto);
        }, 400);

        return () => window.clearTimeout(espera);
    }, [texto, onBuscar]);

    const cambiar = (nuevo: string) => {
        setTexto(nuevo);

        if (!onBuscar) {
            onLocal(nuevo);
        }
    };

    return (
        <div className="relative min-w-0 flex-1 basis-48 max-sm:order-[-2] sm:w-full sm:max-w-sm sm:flex-none sm:basis-auto">
            <Search
                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                type="search"
                value={onBuscar ? texto : local}
                onChange={(evento) => cambiar(evento.target.value)}
                onKeyDown={(evento) => {
                    if (evento.key === 'Enter' && onBuscar) {
                        enviado.current = texto;
                        onBuscar(texto);
                    }
                }}
                placeholder={etiqueta}
                aria-label={etiqueta}
                className="pr-9 pl-9 [&::-webkit-search-cancel-button]:hidden"
            />
            {(onBuscar ? texto : local) !== '' && (
                <button
                    type="button"
                    onClick={() => cambiar('')}
                    className="absolute top-1/2 right-2 flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground outline-none hover:text-foreground focus-visible:foco"
                    aria-label="Limpiar la búsqueda"
                >
                    <X className="size-4" />
                </button>
            )}
        </div>
    );
}

function rango(desde: number, cuantas: number, total: number): string {
    if (total === 0) {
        return '0 registros';
    }

    return `${desde + 1}–${desde + cuantas} de ${total}`;
}

function Pie({ resumen, children }: { resumen: string; children: ReactNode }) {
    return (
        <nav
            aria-label="Paginación"
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-muted-foreground tabular-nums">
                {resumen}
            </p>
            <div className="flex items-center gap-1">{children}</div>
        </nav>
    );
}

/** Los números de página que arma Laravel, como enlaces. */
function PaginasServidor({ pagina }: { pagina: Paginado<unknown> }) {
    if (pagina.total === 0) {
        return null;
    }

    const resumen =
        pagina.from !== undefined && pagina.from !== null
            ? `${pagina.from}–${pagina.to} de ${pagina.total}`
            : `${pagina.total} en total`;

    if (pagina.last_page <= 1) {
        return (
            <p className="text-sm text-muted-foreground tabular-nums">
                {pagina.total === 1
                    ? '1 registro'
                    : `${pagina.total} registros`}
            </p>
        );
    }

    const numeros = (pagina.links ?? []).slice(1, -1);

    return (
        <Pie resumen={resumen}>
            <EnlacePagina url={pagina.prev_page_url} etiqueta="Página anterior">
                <ChevronLeft />
            </EnlacePagina>
            {numeros.length > 0 ? (
                numeros.map((enlace, indice) =>
                    enlace.url === null ? (
                        <span
                            key={`hueco-${indice}`}
                            className="hidden px-1 text-sm text-muted-foreground sm:inline"
                        >
                            …
                        </span>
                    ) : (
                        <EnlacePagina
                            key={enlace.label}
                            url={enlace.url}
                            etiqueta={`Página ${enlace.label}`}
                            activa={enlace.active}
                            className={cn(
                                !enlace.active && 'hidden sm:inline-flex',
                            )}
                        >
                            {enlace.label}
                        </EnlacePagina>
                    ),
                )
            ) : (
                <span className="px-1 text-sm tabular-nums">
                    {pagina.current_page} de {pagina.last_page}
                </span>
            )}
            <EnlacePagina
                url={pagina.next_page_url}
                etiqueta="Página siguiente"
            >
                <ChevronRight />
            </EnlacePagina>
        </Pie>
    );
}

function EnlacePagina({
    url,
    etiqueta,
    activa = false,
    className,
    children,
}: {
    url: string | null;
    etiqueta: string;
    activa?: boolean;
    className?: string;
    children: ReactNode;
}) {
    const clases = cn(
        'size-8 min-w-8 px-0 tabular-nums',
        activa && 'pointer-events-none',
        className,
    );

    if (!url) {
        return (
            <Button
                variant="secondary"
                size="icon"
                className={clases}
                disabled
                aria-label={etiqueta}
            >
                {children}
            </Button>
        );
    }

    return (
        <Button
            variant={activa ? 'default' : 'secondary'}
            size="icon"
            className={clases}
            asChild
        >
            <Link
                href={url}
                preserveScroll
                preserveState
                aria-label={etiqueta}
                aria-current={activa ? 'page' : undefined}
            >
                {children}
            </Link>
        </Button>
    );
}

/** El orden elegido en la tabla, para no perderlo al cambiar un filtro. */
export function ordenElegido(): string | undefined {
    return (
        new URLSearchParams(window.location.search).get('orden') ?? undefined
    );
}

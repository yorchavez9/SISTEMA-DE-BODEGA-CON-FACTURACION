import {
    LayoutGrid,
    List,
    PackageCheck,
    ScanBarcode,
    Search,
    SearchX,
    X,
} from 'lucide-react';
import { memo, useCallback, useEffect, useRef, useState } from 'react';
import type { KeyboardEvent, RefObject } from 'react';
import { toast } from 'sonner';
import { ImagenProducto } from '@/components/productos/imagen-producto';
import { Carrusel } from '@/components/shared/carrusel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Toggle } from '@/components/ui/toggle';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatearCantidad, formatearSoles } from '@/lib/formato';
import { ErrorHttp, pedir } from '@/lib/http';
import { cn } from '@/lib/utils';
import { productos as buscarProductos } from '@/routes/pos';
import type { ProductoPos } from './carrito';

const ESPERA_MS = 200;
/** Lo mismo que devuelve el servidor por página. */
const POR_PAGINA = 30;

type Vista = 'cuadricula' | 'lista';

type Filtros = {
    texto: string;
    categoria: number | null;
    disponibles: boolean;
};

type CatalogoProps = {
    categorias: { id: number; nombre: string }[];
    entrada: RefObject<HTMLInputElement | null>;
    /** Cambia tras cada venta para volver a leer el stock. */
    version: number;
    /** Unidades base de cada producto ya puestas en el carrito. */
    enCarrito: Map<number, number>;
    onElegir: (producto: ProductoPos, presentacion: number | null) => void;
};

const consultar = (
    { texto, categoria, disponibles }: Filtros,
    pagina: number,
    signal?: AbortSignal,
) =>
    pedir<ProductoPos[]>(
        buscarProductos({
            query: {
                texto: texto || undefined,
                categoria: categoria ?? undefined,
                disponibles: disponibles ? 1 : undefined,
                pagina: pagina > 1 ? pagina : undefined,
            },
        }),
        undefined,
        signal,
    );

const mensajeDe = (error: unknown) =>
    error instanceof ErrorHttp ? error.message : 'No se pudo buscar.';

/** Preferencia del cajero que sobrevive a la recarga. */
function usePreferencia<T extends string | boolean>(
    clave: string,
    inicial: T,
): [T, (valor: T) => void] {
    const [valor, setValor] = useState<T>(() => {
        try {
            const guardado = localStorage.getItem(clave);

            return guardado === null ? inicial : (JSON.parse(guardado) as T);
        } catch {
            return inicial;
        }
    });

    return [
        valor,
        (nuevo: T) => {
            setValor(nuevo);

            try {
                localStorage.setItem(clave, JSON.stringify(nuevo));
            } catch {
                // Sin espacio: solo se pierde la preferencia.
            }
        },
    ];
}

export function Catalogo({
    categorias,
    entrada,
    version,
    enCarrito,
    onElegir,
}: CatalogoProps) {
    const [texto, setTexto] = useState('');
    const [categoria, setCategoria] = useState<number | null>(null);
    const [disponibles, setDisponibles] = usePreferencia(
        'pos:disponibles',
        false,
    );
    const [vista, setVista] = usePreferencia<Vista>('pos:vista', 'cuadricula');
    const [productos, setProductos] = useState<ProductoPos[] | null>(null);
    const [pagina, setPagina] = useState(1);
    const [hayMas, setHayMas] = useState(false);
    const [cargandoMas, setCargandoMas] = useState(false);
    const [fallo, setFallo] = useState('');
    const [reintento, setReintento] = useState(0);
    const escaneos = useRef(Promise.resolve());
    // Un escaneo termina cuando el carrito ya cambió varias veces: debe usar
    // siempre la función del último dibujo.
    const elegir = useRef(onElegir);
    const ultimoTexto = useRef<string | null>(null);
    const final = useRef<HTMLDivElement>(null);
    const limpio = texto.trim();
    const filtros: Filtros = { texto: limpio, categoria, disponibles };

    useEffect(() => {
        elegir.current = onElegir;
    });

    // Primera página: cada vez que cambia un filtro o se vende.
    useEffect(() => {
        const control = new AbortController();
        const soloTexto = ultimoTexto.current !== limpio;
        ultimoTexto.current = limpio;

        const espera = setTimeout(
            () => {
                consultar(
                    { texto: limpio, categoria, disponibles },
                    1,
                    control.signal,
                )
                    .then((encontrados) => {
                        setProductos(encontrados);
                        setPagina(1);
                        setHayMas(encontrados.length === POR_PAGINA);
                        setFallo('');
                    })
                    .catch((error: unknown) => {
                        if (!control.signal.aborted) {
                            setFallo(mensajeDe(error));
                        }
                    });
            },
            soloTexto && limpio !== '' ? ESPERA_MS : 0,
        );

        return () => {
            clearTimeout(espera);
            control.abort();
        };
    }, [limpio, categoria, disponibles, version, reintento]);

    // Las siguientes, al acercarse al final: sirve con miles de productos.
    useEffect(() => {
        const marca = final.current;

        if (!marca || !hayMas || cargandoMas) {
            return;
        }

        const observador = new IntersectionObserver(
            ([visible]) => {
                if (!visible?.isIntersecting) {
                    return;
                }

                setCargandoMas(true);
                consultar(filtros, pagina + 1)
                    .then((mas) => {
                        setProductos((actuales) => {
                            const vistos = new Set(
                                actuales?.map(({ id }) => id),
                            );

                            return [
                                ...(actuales ?? []),
                                ...mas.filter(({ id }) => !vistos.has(id)),
                            ];
                        });
                        setPagina((actual) => actual + 1);
                        setHayMas(mas.length === POR_PAGINA);
                    })
                    .catch(() => setHayMas(false))
                    .finally(() => setCargandoMas(false));
            },
            { rootMargin: '400px' },
        );
        observador.observe(marca);

        return () => observador.disconnect();
    });

    const procesar = async (codigo: string) => {
        try {
            const encontrados = await consultar(
                { texto: codigo, categoria: null, disponibles: false },
                1,
            );
            const exacto = encontrados.find((producto) => producto.exacto);
            const unico = encontrados.length === 1 ? encontrados[0] : null;
            const producto = exacto ?? unico;

            if (producto) {
                elegir.current(producto, producto.presentacion_id);
            } else if (encontrados.length === 0) {
                toast.error(`No se encontró «${codigo}».`);
            } else {
                // Es un nombre con varios resultados: se muestran para elegir,
                // salvo que ya se esté escaneando otro.
                setTexto((actual) => (actual === '' ? codigo : actual));
            }
        } catch (error) {
            toast.error(`${mensajeDe(error)} No se agregó «${codigo}».`);
        }
    };

    const alPulsar = (evento: KeyboardEvent) => {
        if (evento.key === 'Escape' && texto !== '') {
            evento.preventDefault();
            setTexto('');

            return;
        }

        if (evento.key !== 'Enter') {
            return;
        }

        evento.preventDefault();

        if (limpio !== '') {
            // El campo queda libre al instante para el siguiente escaneo, y los
            // productos se agregan en el orden en que se leyeron.
            setTexto('');
            escaneos.current = escaneos.current.then(() => procesar(limpio));
        }
    };

    // Estable: así las tarjetas no se vuelven a dibujar en cada cambio del carrito.
    const agregar = useCallback(
        (producto: ProductoPos, presentacion: number | null) => {
            elegir.current(producto, presentacion);
            setTexto('');
        },
        [],
    );

    const limpiar = () => {
        setTexto('');
        setCategoria(null);
        setDisponibles(false);
        entrada.current?.focus();
    };

    const filtrado = limpio !== '' || categoria !== null || disponibles;

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <div className="shrink-0 space-y-3 pb-3">
                <div className="relative">
                    <Search
                        className="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        ref={entrada}
                        type="search"
                        className="h-12 rounded-xl pr-24 pl-12 text-base [&::-webkit-search-cancel-button]:hidden"
                        aria-label="Buscar producto"
                        placeholder="Escanea o busca por nombre o código"
                        autoComplete="off"
                        enterKeyHint="search"
                        value={texto}
                        onChange={(e) => setTexto(e.target.value)}
                        onKeyDown={alPulsar}
                    />
                    <div className="absolute top-1/2 right-2 flex -translate-y-1/2 items-center gap-1">
                        {texto ? (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-8 rounded-lg"
                                aria-label="Borrar búsqueda"
                                onClick={() => {
                                    setTexto('');
                                    entrada.current?.focus();
                                }}
                            >
                                <X />
                            </Button>
                        ) : (
                            <ScanBarcode
                                className="mr-1 size-5 text-muted-foreground/70"
                                aria-hidden="true"
                            />
                        )}
                        <kbd className="hidden rounded-md bg-background px-1.5 py-0.5 font-sans text-xs text-muted-foreground lg:inline">
                            F2
                        </kbd>
                    </div>
                </div>
                <div className="flex items-center gap-2">
                    {categorias.length > 0 && (
                        <Carrusel
                            etiqueta="Categorías"
                            elegido={categoria}
                            className="flex-1"
                        >
                            <ToggleGroup
                                type="single"
                                aria-label="Categorías"
                                value={String(categoria ?? 0)}
                                onValueChange={(valor) =>
                                    valor &&
                                    setCategoria(
                                        valor === '0' ? null : Number(valor),
                                    )
                                }
                                className="justify-start gap-1.5"
                            >
                                {[{ id: 0, nombre: 'Todo' }, ...categorias].map(
                                    ({ id, nombre }) => (
                                        <ToggleGroupItem
                                            key={id}
                                            value={String(id)}
                                            className="h-9 shrink-0 rounded-full bg-muted px-4 font-normal text-muted-foreground first:rounded-full last:rounded-full hover:bg-accent hover:text-foreground data-[state=on]:bg-primary data-[state=on]:font-medium data-[state=on]:text-primary-foreground"
                                        >
                                            {nombre}
                                        </ToggleGroupItem>
                                    ),
                                )}
                            </ToggleGroup>
                        </Carrusel>
                    )}
                    <div className="ml-auto flex shrink-0 items-center gap-1">
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Toggle
                                    aria-label="Solo con stock"
                                    pressed={disponibles}
                                    onPressedChange={setDisponibles}
                                    className="size-9 rounded-lg data-[state=on]:bg-foreground/8 data-[state=on]:text-primary-texto"
                                >
                                    <PackageCheck />
                                </Toggle>
                            </TooltipTrigger>
                            <TooltipContent>Solo con stock</TooltipContent>
                        </Tooltip>
                        <ToggleGroup
                            type="single"
                            aria-label="Vista"
                            value={vista}
                            onValueChange={(valor) =>
                                valor && setVista(valor as Vista)
                            }
                            className="rounded-lg bg-muted p-0.5"
                        >
                            <ToggleGroupItem
                                value="cuadricula"
                                aria-label="Cuadrícula"
                                className="size-8 rounded-md first:rounded-md data-[state=on]:bg-background"
                            >
                                <LayoutGrid />
                            </ToggleGroupItem>
                            <ToggleGroupItem
                                value="lista"
                                aria-label="Lista"
                                className="size-8 rounded-md last:rounded-md data-[state=on]:bg-background"
                            >
                                <List />
                            </ToggleGroupItem>
                        </ToggleGroup>
                    </div>
                </div>
            </div>

            <div className="-mx-1 min-h-0 flex-1 overflow-y-auto px-1 pb-4">
                {fallo && (
                    <div
                        role="alert"
                        className="flex flex-col items-center gap-3 py-16 text-center"
                    >
                        <p className="text-sm text-destructive-foreground">
                            {fallo}
                        </p>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setReintento((veces) => veces + 1)}
                        >
                            Reintentar
                        </Button>
                    </div>
                )}
                {!fallo && productos?.length === 0 && (
                    <div className="flex flex-col items-center gap-3 py-20 text-center">
                        <span className="flex size-14 items-center justify-center rounded-2xl bg-muted">
                            <SearchX
                                className="size-6 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </span>
                        <p className="font-medium">
                            {limpio
                                ? `Nada coincide con «${limpio}»`
                                : disponibles
                                  ? 'No hay productos con stock aquí'
                                  : 'No hay productos para mostrar'}
                        </p>
                        {filtrado && (
                            <Button variant="ghost" size="sm" onClick={limpiar}>
                                Quitar filtros
                            </Button>
                        )}
                    </div>
                )}
                {!fallo && productos?.length !== 0 && (
                    <ul
                        aria-label="Productos"
                        aria-busy={productos === null}
                        className={cn(
                            vista === 'cuadricula'
                                ? 'grid grid-cols-[repeat(auto-fill,minmax(9.5rem,1fr))] gap-3 sm:grid-cols-[repeat(auto-fill,minmax(10.5rem,1fr))]'
                                : 'space-y-1.5',
                        )}
                    >
                        {productos === null &&
                            Array.from({ length: 12 }, (_, indice) => (
                                <li key={indice}>
                                    {vista === 'cuadricula' ? (
                                        <Skeleton className="aspect-[4/5] rounded-2xl" />
                                    ) : (
                                        <Skeleton className="h-16 rounded-xl" />
                                    )}
                                </li>
                            ))}
                        {productos?.map((producto) =>
                            vista === 'cuadricula' ? (
                                <Tarjeta
                                    key={producto.id}
                                    producto={producto}
                                    enCarrito={enCarrito.get(producto.id) ?? 0}
                                    onElegir={agregar}
                                />
                            ) : (
                                <Fila
                                    key={producto.id}
                                    producto={producto}
                                    enCarrito={enCarrito.get(producto.id) ?? 0}
                                    onElegir={agregar}
                                />
                            ),
                        )}
                        {cargandoMas &&
                            Array.from({ length: 4 }, (_, indice) => (
                                <li key={`mas-${indice}`}>
                                    <Skeleton
                                        className={
                                            vista === 'cuadricula'
                                                ? 'aspect-[4/5] rounded-2xl'
                                                : 'h-16 rounded-xl'
                                        }
                                    />
                                </li>
                            ))}
                    </ul>
                )}
                <div ref={final} aria-hidden="true" className="h-px" />
            </div>
        </div>
    );
}

type ProductoProps = {
    producto: ProductoPos;
    enCarrito: number;
    onElegir: CatalogoProps['onElegir'];
};

/** Lo que queda para vender, ya descontado lo que está en el carrito. */
function existencia(producto: ProductoPos, enCarrito: number) {
    const disponible = Number(producto.disponible);
    const queda = Math.max(0, disponible - enCarrito);

    if (producto.es_servicio) {
        return { agotado: false, tono: 'normal', texto: 'Servicio' } as const;
    }

    if (disponible <= 0) {
        return { agotado: true, tono: 'agotado', texto: 'Agotado' } as const;
    }

    if (queda <= 0) {
        return {
            agotado: true,
            tono: 'aviso',
            texto: 'Todo en el carrito',
        } as const;
    }

    const minimo = Number(producto.minimo);

    return {
        agotado: false,
        tono: minimo > 0 && queda <= minimo ? 'aviso' : 'normal',
        texto: `${formatearCantidad(String(queda))} ${queda === 1 ? 'disponible' : 'disponibles'}`,
    } as const;
}

function Existencia({
    producto,
    enCarrito,
}: {
    producto: ProductoPos;
    enCarrito: number;
}) {
    const { tono, texto } = existencia(producto, enCarrito);

    return (
        <span
            className={cn(
                'flex min-w-0 items-center gap-1.5 text-xs',
                tono === 'normal' && 'text-muted-foreground',
                tono === 'aviso' && 'text-aviso-foreground',
                tono === 'agotado' && 'font-medium text-destructive-foreground',
            )}
        >
            <span
                aria-hidden="true"
                className={cn(
                    'size-1.5 shrink-0 rounded-full',
                    tono === 'normal' && 'bg-exito',
                    tono === 'aviso' && 'bg-aviso',
                    tono === 'agotado' && 'bg-destructive',
                    producto.es_servicio && 'bg-muted-foreground/50',
                )}
            />
            <span className="truncate">{texto}</span>
        </span>
    );
}

/** Cuántos lleva ya: se ve sobre la tarjeta sin mirar el carrito. */
function EnCarrito({ cantidad }: { cantidad: number }) {
    return (
        cantidad > 0 && (
            <span
                key={cantidad}
                className="flex h-6 min-w-6 animate-in items-center justify-center rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground tabular-nums duration-200 zoom-in-50"
            >
                <span className="sr-only">En el carrito: </span>
                {formatearCantidad(String(cantidad))}
            </span>
        )
    );
}

function Promocion({ producto }: { producto: ProductoPos }) {
    const escala = producto.escalas[0];

    return (
        escala && (
            <span className="rounded-md bg-muted px-1.5 py-0.5 text-[0.7rem] font-medium text-primary-texto">
                {formatearCantidad(escala.desde)}+ a{' '}
                {formatearSoles(escala.precio)}
            </span>
        )
    );
}

function Presentaciones({
    producto,
    onElegir,
}: Pick<ProductoProps, 'producto' | 'onElegir'>) {
    return (
        producto.presentaciones.length > 0 && (
            <div className="flex flex-wrap gap-1">
                {producto.presentaciones.map(({ id, nombre, precio }) => (
                    <button
                        key={id}
                        type="button"
                        className="rounded-md bg-background px-2 py-1 text-xs transition-colors hover:bg-foreground/8 hover:text-primary-texto focus-visible:foco active:scale-95"
                        aria-label={`Agregar ${producto.nombre}, ${nombre}`}
                        onClick={() => onElegir(producto, id)}
                    >
                        {nombre}{' '}
                        <span className="font-medium tabular-nums">
                            {formatearSoles(precio)}
                        </span>
                    </button>
                ))}
            </div>
        )
    );
}

const Tarjeta = memo(function Tarjeta({
    producto,
    enCarrito,
    onElegir,
}: ProductoProps) {
    const { agotado } = existencia(producto, enCarrito);
    const otra = producto.otras[0];

    return (
        <li
            className={cn(
                'group/tarjeta relative flex flex-col overflow-hidden rounded-2xl bg-card transition-colors',
                !agotado && 'hover:bg-accent',
                enCarrito > 0 && 'bg-foreground/8 hover:bg-foreground/10',
            )}
        >
            <button
                type="button"
                disabled={agotado}
                className="flex flex-1 flex-col rounded-2xl text-left transition-transform duration-150 outline-none focus-visible:foco-interno enabled:active:scale-[0.97]"
                aria-label={`Agregar ${producto.nombre}, ${formatearSoles(producto.precio)}`}
                onClick={() => onElegir(producto, null)}
            >
                <ImagenProducto
                    src={producto.imagen}
                    nombre=""
                    className={cn(
                        'm-2 mb-0 aspect-[4/3] rounded-xl bg-background/70 transition-[filter,opacity]',
                        agotado && 'opacity-50 grayscale',
                    )}
                    icono="size-10"
                />
                <span className="flex flex-col gap-1.5 p-3 pt-2.5">
                    <span
                        className={cn(
                            'line-clamp-2 min-h-10 text-sm leading-5 font-medium',
                            agotado && 'text-muted-foreground',
                        )}
                    >
                        {producto.nombre}
                    </span>
                    <span className="flex items-baseline gap-1">
                        <span className="text-base font-semibold tabular-nums">
                            {formatearSoles(producto.precio)}
                        </span>
                        <span className="truncate text-xs text-muted-foreground">
                            / {producto.unidad.toLowerCase()}
                        </span>
                    </span>
                    <Existencia producto={producto} enCarrito={enCarrito} />
                    {agotado && otra && (
                        <span className="text-xs text-muted-foreground">
                            En {otra.sucursal} hay{' '}
                            {formatearCantidad(otra.cantidad)}
                        </span>
                    )}
                </span>
            </button>
            <span className="pointer-events-none absolute top-3.5 left-3.5 flex flex-col items-start gap-1">
                <Promocion producto={producto} />
            </span>
            <span className="pointer-events-none absolute top-3.5 right-3.5">
                <EnCarrito cantidad={enCarrito} />
            </span>
            {!agotado && producto.presentaciones.length > 0 && (
                <div className="px-3 pb-3">
                    <Presentaciones producto={producto} onElegir={onElegir} />
                </div>
            )}
        </li>
    );
});

const Fila = memo(function Fila({
    producto,
    enCarrito,
    onElegir,
}: ProductoProps) {
    const { agotado } = existencia(producto, enCarrito);

    return (
        <li
            className={cn(
                'flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl bg-card p-2 pr-3 transition-colors',
                !agotado && 'hover:bg-accent',
                enCarrito > 0 && 'bg-foreground/8 hover:bg-foreground/10',
            )}
        >
            <button
                type="button"
                disabled={agotado}
                className="flex min-w-0 flex-1 items-center gap-3 rounded-lg text-left transition-transform outline-none focus-visible:foco enabled:active:scale-[0.99]"
                aria-label={`Agregar ${producto.nombre}, ${formatearSoles(producto.precio)}`}
                onClick={() => onElegir(producto, null)}
            >
                <ImagenProducto
                    src={producto.imagen}
                    nombre=""
                    className={cn(
                        'size-12 rounded-lg bg-background/70',
                        agotado && 'opacity-50 grayscale',
                    )}
                    icono="size-5"
                />
                <span className="min-w-0 flex-1">
                    <span
                        className={cn(
                            'block truncate text-sm font-medium',
                            agotado && 'text-muted-foreground',
                        )}
                    >
                        {producto.nombre}
                    </span>
                    <span className="flex items-center gap-2">
                        <span className="truncate text-xs text-muted-foreground">
                            {producto.codigo_interno}
                        </span>
                        <Existencia producto={producto} enCarrito={enCarrito} />
                    </span>
                </span>
                <span className="flex shrink-0 flex-col items-end gap-0.5">
                    <span className="text-sm font-semibold tabular-nums">
                        {formatearSoles(producto.precio)}
                    </span>
                    <Promocion producto={producto} />
                </span>
                <EnCarrito cantidad={enCarrito} />
            </button>
            {!agotado && producto.presentaciones.length > 0 && (
                <div className="w-full pl-15">
                    <Presentaciones producto={producto} onElegir={onElegir} />
                </div>
            )}
        </li>
    );
});

import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent, RefObject } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { formatearCantidad, formatearSoles } from '@/lib/formato';
import { ErrorHttp, pedir } from '@/lib/http';
import { cn } from '@/lib/utils';
import { productos as buscarProductos } from '@/routes/pos';
import type { ProductoPos } from './carrito';

const ESPERA_MS = 200;

type Consulta = { texto: string; categoria: number | null; version: number };

type CatalogoProps = {
    categorias: { id: number; nombre: string }[];
    entrada: RefObject<HTMLInputElement | null>;
    /** Cambia tras cada venta para volver a leer el stock. */
    version: number;
    onElegir: (producto: ProductoPos, presentacion: number | null) => void;
};

const consultar = (
    texto: string,
    categoria: number | null,
    signal?: AbortSignal,
) =>
    pedir<ProductoPos[]>(
        buscarProductos({
            query: {
                texto: texto || undefined,
                categoria: categoria ?? undefined,
            },
        }),
        undefined,
        signal,
    );

const mensajeDe = (error: unknown) =>
    error instanceof ErrorHttp ? error.message : 'No se pudo buscar.';

export function Catalogo({
    categorias,
    entrada,
    version,
    onElegir,
}: CatalogoProps) {
    const [texto, setTexto] = useState('');
    const [categoria, setCategoria] = useState<number | null>(null);
    const [productos, setProductos] = useState<ProductoPos[] | null>(null);
    const [fallo, setFallo] = useState('');
    const [reintento, setReintento] = useState(0);
    const escaneos = useRef(Promise.resolve());
    // Un escaneo termina cuando el carrito ya cambió varias veces: debe usar
    // siempre la función del último dibujo.
    const elegir = useRef(onElegir);
    const consulta = useRef<Consulta | null>(null);
    const limpio = texto.trim();

    useEffect(() => {
        elegir.current = onElegir;
    });

    useEffect(() => {
        const control = new AbortController();
        const soloTexto = consulta.current?.texto !== limpio;
        consulta.current = { texto: limpio, categoria, version };

        const espera = setTimeout(
            () => {
                consultar(limpio, categoria, control.signal)
                    .then((encontrados) => {
                        setProductos(encontrados);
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
    }, [limpio, categoria, version, reintento]);

    const procesar = async (codigo: string) => {
        try {
            const encontrados = await consultar(codigo, null);
            const exacto = encontrados.find((producto) => producto.exacto);
            const unico = encontrados.length === 1 ? encontrados[0] : null;
            const producto = exacto ?? unico;

            if (producto) {
                elegir.current(producto, producto.presentacion_id);
            } else if (encontrados.length === 0) {
                toast.error(`No se encontró "${codigo}".`);
            } else {
                // Es un nombre con varios resultados: se muestran para elegir,
                // salvo que ya se esté escaneando otro.
                setTexto((actual) => (actual === '' ? codigo : actual));
            }
        } catch (error) {
            toast.error(`${mensajeDe(error)} No se agregó "${codigo}".`);
        }
    };

    const alPulsar = (evento: KeyboardEvent) => {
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

    const agregar = (producto: ProductoPos, presentacion: number | null) => {
        onElegir(producto, presentacion);
        setTexto('');
    };

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-3 p-4">
            <div className="relative">
                <Search
                    className="absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    ref={entrada}
                    type="search"
                    className="h-12 pl-10 text-base"
                    aria-label="Buscar producto"
                    placeholder="Escanea o escribe el nombre (F2)"
                    autoComplete="off"
                    value={texto}
                    onChange={(e) => setTexto(e.target.value)}
                    onKeyDown={alPulsar}
                />
            </div>
            {categorias.length > 0 && (
                <div
                    role="group"
                    aria-label="Categorías"
                    className="flex shrink-0 gap-2 overflow-x-auto pb-1"
                >
                    {[{ id: null, nombre: 'Todo' }, ...categorias].map(
                        ({ id, nombre }) => (
                            <Button
                                key={id ?? 0}
                                type="button"
                                size="sm"
                                className="shrink-0 rounded-full"
                                variant={
                                    categoria === id ? 'default' : 'outline'
                                }
                                aria-pressed={categoria === id}
                                onClick={() => setCategoria(id)}
                            >
                                {nombre}
                            </Button>
                        ),
                    )}
                </div>
            )}
            {fallo && (
                <div role="alert" className="flex items-center gap-3 text-sm">
                    <p className="text-destructive">{fallo}</p>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setReintento((veces) => veces + 1)}
                    >
                        Reintentar
                    </Button>
                </div>
            )}
            <div className="min-h-0 flex-1 overflow-y-auto">
                <ul className="grid grid-cols-2 gap-3 pb-2 sm:grid-cols-3 xl:grid-cols-4">
                    {productos === null &&
                        !fallo &&
                        Array.from({ length: 8 }, (_, indice) => (
                            <li key={indice}>
                                <Skeleton className="h-28 rounded-xl" />
                            </li>
                        ))}
                    {productos?.map((producto) => (
                        <Tarjeta
                            key={producto.id}
                            producto={producto}
                            onElegir={agregar}
                        />
                    ))}
                </ul>
                {productos?.length === 0 && (
                    <p className="py-16 text-center text-muted-foreground">
                        {limpio
                            ? 'Ningún producto coincide.'
                            : 'No hay productos para mostrar.'}
                    </p>
                )}
            </div>
        </div>
    );
}

function Tarjeta({
    producto,
    onElegir,
}: {
    producto: ProductoPos;
    onElegir: CatalogoProps['onElegir'];
}) {
    const agotado = !producto.es_servicio && Number(producto.disponible) === 0;
    const otra = producto.otras[0];

    return (
        <li
            className={cn(
                'flex flex-col overflow-hidden rounded-xl border bg-card',
                agotado && 'bg-muted/50',
            )}
        >
            <button
                type="button"
                disabled={agotado}
                className="flex flex-1 flex-col justify-between gap-2 p-3 text-left transition-colors enabled:hover:bg-accent enabled:focus-visible:bg-accent"
                onClick={() => onElegir(producto, null)}
            >
                <span
                    className={cn(
                        'line-clamp-2 font-medium',
                        agotado && 'text-muted-foreground',
                    )}
                >
                    {producto.nombre}
                </span>
                <span className="flex w-full flex-wrap items-end justify-between gap-x-2">
                    <span className="flex flex-col">
                        <span className="text-lg font-semibold tabular-nums">
                            {formatearSoles(producto.precio)}
                        </span>
                        {producto.escalas[0] && (
                            <span className="text-xs font-medium text-primary-texto">
                                {formatearCantidad(producto.escalas[0].desde)}+
                                a {formatearSoles(producto.escalas[0].precio)}
                            </span>
                        )}
                    </span>
                    <span
                        className={cn(
                            'text-xs text-muted-foreground',
                            agotado && 'font-medium text-destructive',
                        )}
                    >
                        {producto.es_servicio
                            ? 'Servicio'
                            : agotado
                              ? 'Agotado'
                              : `Hay ${formatearCantidad(producto.disponible)}`}
                    </span>
                </span>
                {agotado && otra && (
                    <span className="text-xs text-muted-foreground">
                        En {otra.sucursal} hay{' '}
                        {formatearCantidad(otra.cantidad)}
                    </span>
                )}
            </button>
            {!agotado && producto.presentaciones.length > 0 && (
                <div className="flex flex-wrap gap-1 p-2 pt-0">
                    {producto.presentaciones.map(({ id, nombre, precio }) => (
                        <button
                            key={id}
                            type="button"
                            className="rounded-md bg-secondary px-2 py-1 text-xs hover:bg-accent focus-visible:bg-accent"
                            onClick={() => onElegir(producto, id)}
                        >
                            {nombre} · {formatearSoles(precio)}
                        </button>
                    ))}
                </div>
            )}
        </li>
    );
}

import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Input } from '@/components/ui/input';
import { formatearCantidad } from '@/lib/formato';
import { buscar } from '@/routes/productos';

export type ProductoEncontrado = {
    id: number;
    codigo_interno: string;
    nombre: string;
    unidad: string;
    decimales: boolean;
    disponible: string;
    /** Paga IGV. */
    gravado: boolean;
    controla_vencimiento: boolean;
    presentaciones: { id: number; nombre: string; factor: string }[];
    /** Presentación del código escaneado, si no es la unidad. */
    presentacion_id: number | null;
};

type Resultado = { texto: string; productos: ProductoEncontrado[] };

type Consulta = {
    texto: string;
    control: AbortController;
    productos: Promise<ProductoEncontrado[]>;
};

const ESPERA_MS = 250;

async function consultar(
    texto: string,
    signal: AbortSignal,
): Promise<ProductoEncontrado[]> {
    const respuesta = await fetch(buscar.url({ query: { texto } }), {
        headers: { Accept: 'application/json' },
        signal,
    });

    if (!respuesta.ok) {
        throw new Error(`Búsqueda fallida: ${respuesta.status}`);
    }

    return (await respuesta.json()) as ProductoEncontrado[];
}

/** Busca por nombre o código. Enter elige el primero, así sirve el lector. */
export function BuscadorProducto({
    id,
    onElegir,
}: {
    id: string;
    onElegir: (producto: ProductoEncontrado) => void;
}) {
    const [texto, setTexto] = useState('');
    const [resultado, setResultado] = useState<Resultado | null>(null);
    const [fallo, setFallo] = useState(false);
    const consulta = useRef<Consulta | null>(null);
    const limpio = texto.trim();

    const pedir = async (termino: string, signal: AbortSignal) => {
        try {
            const productos = await consultar(termino, signal);
            setFallo(false);
            setResultado({ texto: termino, productos });

            return productos;
        } catch {
            if (!signal.aborted) {
                consulta.current = null;
                setFallo(true);
            }

            return [];
        }
    };

    // Enter y la búsqueda automática comparten la consulta del mismo texto:
    // si una cancelara a la otra, el producto escaneado no se agregaría.
    const ejecutar = (termino: string) => {
        if (consulta.current?.texto === termino) {
            return consulta.current.productos;
        }

        consulta.current?.control.abort();
        const control = new AbortController();
        const productos = pedir(termino, control.signal);
        consulta.current = { texto: termino, control, productos };

        return productos;
    };

    useEffect(() => {
        if (limpio === '') {
            return;
        }

        const espera = setTimeout(() => void ejecutar(limpio), ESPERA_MS);

        return () => clearTimeout(espera);
    }, [limpio]);

    useEffect(() => () => consulta.current?.control.abort(), []);

    const elegir = (producto: ProductoEncontrado) => {
        consulta.current?.control.abort();
        consulta.current = null;
        onElegir(producto);
        setTexto('');
        setResultado(null);
    };

    const alPulsar = async (evento: KeyboardEvent) => {
        if (evento.key !== 'Enter') {
            return;
        }

        evento.preventDefault();

        if (limpio === '') {
            return;
        }

        // El lector pulsa Enter antes de que llegue la búsqueda automática.
        const productos = await ejecutar(limpio);

        if (productos.length > 0) {
            elegir(productos[0]);
        }
    };

    const vigente = limpio !== '' && resultado?.texto === limpio;

    return (
        <div className="space-y-2">
            <Input
                id={id}
                type="search"
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                onKeyDown={(e) => void alPulsar(e)}
                placeholder="Escanea o escribe el nombre"
                autoComplete="off"
            />
            {fallo && (
                <p role="alert" className="text-sm text-destructive">
                    No se pudo buscar. Vuelve a intentarlo.
                </p>
            )}
            {vigente && !fallo && (
                <ul className="max-h-56 overflow-y-auto rounded-lg bg-muted/60">
                    {resultado.productos.length === 0 && (
                        <li className="p-3 text-sm text-muted-foreground">
                            Ningún producto coincide.
                        </li>
                    )}
                    {resultado.productos.map((producto) => (
                        <li key={producto.id}>
                            <button
                                type="button"
                                className="flex w-full items-center justify-between gap-4 px-3 py-2 text-left text-sm hover:bg-accent focus-visible:bg-accent"
                                onClick={() => elegir(producto)}
                            >
                                <span>
                                    {producto.nombre}
                                    <span className="block text-muted-foreground">
                                        {producto.codigo_interno}
                                    </span>
                                </span>
                                <span className="shrink-0 text-muted-foreground tabular-nums">
                                    Hay {formatearCantidad(producto.disponible)}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

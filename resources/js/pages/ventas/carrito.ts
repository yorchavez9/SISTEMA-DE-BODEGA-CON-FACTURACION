import { useEffect, useState } from 'react';
import { formatearCantidad } from '@/lib/formato';

export type PresentacionPos = {
    id: number;
    nombre: string;
    factor: string;
    precio: string;
};

export type Escala = { desde: string; precio: string };

export type ProductoPos = {
    id: number;
    codigo_interno: string;
    nombre: string;
    /** Foto reducida, o nulo. */
    imagen: string | null;
    es_servicio: boolean;
    unidad: string;
    decimales: boolean;
    precio: string;
    /** Precios por cantidad en la unidad base, de menor a mayor cantidad. */
    escalas: Escala[];
    disponible: string;
    /** Stock mínimo de la sucursal: desde ahí quedan pocos. */
    minimo: string;
    otras: { sucursal: string; cantidad: string }[];
    presentaciones: PresentacionPos[];
    /** El texto buscado es uno de sus códigos. */
    exacto: boolean;
    presentacion_id: number | null;
    /** Kilos que trae la etiqueta de la balanza escaneada; nulo si no vino de una. */
    peso?: string | null;
};

export type ClientePos = {
    id: number;
    nombre: string;
    num_doc: string | null;
    tipo_doc: string | null;
    tipo_nombre: string | null;
    /** Cuánto más se le puede fiar. */
    credito: string;
};

export type LineaGuardada = {
    producto_id: number;
    presentacion_id: number | null;
    cantidad: string;
    descuento: string;
};

export type Linea = Omit<LineaGuardada, 'producto_id'> & {
    clave: number;
    producto: ProductoPos;
};

export type Carrito = {
    /** Identifica este cobro: enviarlo dos veces no vende dos veces. */
    uuid: string;
    cliente: ClientePos | null;
    lineas: Linea[];
    /** La cotización que se está cobrando: al vender queda como vendida. */
    cotizacion?: CotizacionEnCarrito | null;
};

export type CotizacionEnCarrito = { id: number; numero: string; total: string };

/** `crypto.randomUUID` solo existe con HTTPS, y una tienda puede usar su red local. */
function nuevoUuid(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('');

    return hex.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
}

export const carritoVacio = (): Carrito => ({
    uuid: nuevoUuid(),
    cliente: null,
    lineas: [],
});

/** Todo se calcula en céntimos enteros. El servidor repite la cuenta. */
export const aCentimos = (soles: string) => Math.round(Number(soles) * 100);

const aMilesimas = (cantidad: string) => Math.round(Number(cantidad) * 1000);

export const presentacionDe = ({ producto, presentacion_id }: Linea) =>
    producto.presentaciones.find(({ id }) => id === presentacion_id) ?? null;

/**
 * Tramo que alcanza la línea: el de mayor cantidad que no la supera. Solo en
 * la unidad base. Es la misma regla que aplica el servidor.
 */
export function escalaDe(linea: Linea): Escala | null {
    if (linea.presentacion_id !== null) {
        return null;
    }

    const cantidad = aMilesimas(linea.cantidad);

    return (
        linea.producto.escalas
            .filter(({ desde }) => aMilesimas(desde) <= cantidad)
            .at(-1) ?? null
    );
}

/** El próximo tramo que se alcanzaría llevando más, para sugerirlo. */
export function siguienteEscala(linea: Linea): Escala | null {
    if (linea.presentacion_id !== null) {
        return null;
    }

    const cantidad = aMilesimas(linea.cantidad);

    return (
        linea.producto.escalas.find(
            ({ desde }) => aMilesimas(desde) > cantidad,
        ) ?? null
    );
}

export const precioDe = (linea: Linea) =>
    presentacionDe(linea)?.precio ??
    escalaDe(linea)?.precio ??
    linea.producto.precio;

export const brutoDe = (linea: Linea) =>
    Math.round(
        (aCentimos(precioDe(linea)) * aMilesimas(linea.cantidad)) / 1000,
    );

export const totalDe = (linea: Linea) =>
    brutoDe(linea) - aCentimos(linea.descuento);

export const totalCarrito = (lineas: Linea[]) =>
    lineas.reduce((suma, linea) => suma + totalDe(linea), 0);

/** En unidades base, sumando todas las líneas del producto. */
function unidadesDe(lineas: Linea[], producto: number): number {
    return (
        lineas
            .filter((linea) => linea.producto.id === producto)
            .reduce(
                (suma, linea) =>
                    suma +
                    aMilesimas(linea.cantidad) *
                        Number(presentacionDe(linea)?.factor ?? 1),
                0,
            ) / 1000
    );
}

/** Unidades base de cada producto ya puestas en el carrito. */
export function unidadesEnCarrito(lineas: Linea[]): Map<number, number> {
    const unidades = new Map<number, number>();

    for (const { producto } of lineas) {
        unidades.set(producto.id, unidadesDe(lineas, producto.id));
    }

    return unidades;
}

/** Por qué no se puede vender lo que hay en el carrito, o `null`. */
export function faltaStock(lineas: Linea[]): string | null {
    for (const { producto } of lineas) {
        if (
            !producto.es_servicio &&
            unidadesDe(lineas, producto.id) > Number(producto.disponible)
        ) {
            return Number(producto.disponible) === 0
                ? `${producto.nombre} está agotado en esta sucursal.`
                : `Solo quedan ${formatearCantidad(producto.disponible)} de ${producto.nombre}.`;
        }
    }

    return null;
}

/** Suma una unidad a la línea igual, o crea una nueva al final. */
export function agregarProducto(
    lineas: Linea[],
    producto: ProductoPos,
    presentacion_id: number | null,
    /** Lo que suma: 1, o lo que pesó la balanza. */
    cantidad = '1',
): Linea[] {
    const igual = lineas.find(
        (linea) =>
            linea.producto.id === producto.id &&
            linea.presentacion_id === presentacion_id,
    );

    if (igual) {
        return lineas.map((linea) =>
            linea === igual
                ? {
                      ...linea,
                      producto,
                      cantidad: String(
                          (aMilesimas(linea.cantidad) + aMilesimas(cantidad)) /
                              1000,
                      ),
                  }
                : linea,
        );
    }

    return [
        ...lineas,
        {
            clave: Math.max(0, ...lineas.map(({ clave }) => clave)) + 1,
            producto,
            presentacion_id,
            cantidad,
            descuento: '0',
        },
    ];
}

export const paraEnviar = (lineas: Linea[]): LineaGuardada[] =>
    lineas.map(({ producto, presentacion_id, cantidad, descuento }) => ({
        producto_id: producto.id,
        presentacion_id,
        cantidad,
        descuento: descuento || '0',
    }));

/** Une las líneas guardadas con los datos vigentes; omite lo que ya no se vende. */
export function reconstruir(
    guardadas: LineaGuardada[],
    productos: ProductoPos[],
): Linea[] {
    return guardadas.flatMap(({ producto_id, ...linea }, indice) => {
        const producto = productos.find(({ id }) => id === producto_id);
        const existe =
            producto &&
            (linea.presentacion_id === null ||
                producto.presentaciones.some(
                    ({ id }) => id === linea.presentacion_id,
                ));

        return existe ? [{ ...linea, clave: indice + 1, producto }] : [];
    });
}

function leer(clave: string): Carrito {
    try {
        const guardado = localStorage.getItem(clave);

        return guardado ? (JSON.parse(guardado) as Carrito) : carritoVacio();
    } catch {
        return carritoVacio();
    }
}

/** Carrito que sobrevive a una recarga. Solo para componentes ya en el navegador. */
export function useCarrito(clave: string) {
    const [carrito, setCarrito] = useState(() => leer(clave));

    useEffect(() => {
        try {
            localStorage.setItem(clave, JSON.stringify(carrito));
        } catch {
            // Sin espacio o en modo privado se pierde solo la copia ante recargas.
        }
    }, [clave, carrito]);

    // Otra pestaña del mismo cajero comparte el carrito: con copias distintas,
    // cobrar en una dejaría en la otra un cobro ya usado.
    useEffect(() => {
        const alCambiar = (evento: StorageEvent) => {
            if (evento.key === clave) {
                setCarrito(leer(clave));
            }
        };

        window.addEventListener('storage', alCambiar);

        return () => window.removeEventListener('storage', alCambiar);
    }, [clave]);

    return [carrito, setCarrito] as const;
}

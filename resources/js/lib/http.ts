type Ruta = { url: string; method: string };

/** Fallo de una consulta, con un mensaje que se puede mostrar. */
export class ErrorHttp extends Error {
    /** `null` si no hubo respuesta: no se sabe si el servidor la recibió. */
    constructor(
        mensaje: string,
        readonly estado: number | null,
    ) {
        super(mensaje);
    }
}

function csrf(): string {
    const cookie = document.cookie
        .split('; ')
        .find((parte) => parte.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

async function mensajeDe(respuesta: Response): Promise<string> {
    if (respuesta.status === 422) {
        const { message, errors } = (await respuesta.json()) as {
            message: string;
            errors?: Record<string, string[]>;
        };

        return Object.values(errors ?? {})[0]?.[0] ?? message;
    }

    if (respuesta.status === 401 || respuesta.status === 419) {
        return 'La sesión expiró. Recarga la página para continuar.';
    }

    return respuesta.status === 403
        ? 'No tienes permiso para esta operación.'
        : 'El sistema no pudo responder. Vuelve a intentarlo.';
}

/** Consulta JSON que no cambia de página. */
export async function pedir<Respuesta>(
    { url, method }: Ruta,
    datos?: unknown,
    signal?: AbortSignal,
): Promise<Respuesta> {
    let respuesta: Response;

    try {
        respuesta = await fetch(url, {
            method: method.toUpperCase(),
            headers: {
                Accept: 'application/json',
                // Con un archivo, el navegador pone el tipo y su separador.
                ...(datos instanceof FormData
                    ? {}
                    : { 'Content-Type': 'application/json' }),
                'X-XSRF-TOKEN': csrf(),
            },
            body:
                datos === undefined || datos instanceof FormData
                    ? datos
                    : JSON.stringify(datos),
            signal,
        });
    } catch (error) {
        if (signal?.aborted) {
            throw error;
        }

        throw new ErrorHttp('No hay conexión con el sistema.', null);
    }

    if (!respuesta.ok) {
        throw new ErrorHttp(await mensajeDe(respuesta), respuesta.status);
    }

    return (await respuesta.json()) as Respuesta;
}

/** Trae un archivo sin salir de la página. Un fallo del servidor llega con su mensaje. */
export async function pedirArchivo(
    url: string,
    signal?: AbortSignal,
): Promise<{ archivo: Blob; nombre: string | null }> {
    let respuesta: Response;

    try {
        respuesta = await fetch(url, {
            headers: { Accept: 'application/json' },
            signal,
        });
    } catch (error) {
        if (signal?.aborted) {
            throw error;
        }

        throw new ErrorHttp('No hay conexión con el sistema.', null);
    }

    if (!respuesta.ok) {
        throw new ErrorHttp(await mensajeDe(respuesta), respuesta.status);
    }

    const nombre = /filename="?([^";]+)"?/i.exec(
        respuesta.headers.get('Content-Disposition') ?? '',
    )?.[1];

    return { archivo: await respuesta.blob(), nombre: nombre ?? null };
}

/** Guarda en el equipo un archivo ya descargado. */
export function guardarArchivo(archivo: Blob, nombre: string): void {
    const url = URL.createObjectURL(archivo);
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.download = nombre;
    document.body.append(enlace);
    enlace.click();
    enlace.remove();
    setTimeout(() => URL.revokeObjectURL(url), 10_000);
}

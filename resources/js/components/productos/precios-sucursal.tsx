import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Formulario } from '@/components/shared/modal';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatearSoles } from '@/lib/formato';
import { ErrorHttp, pedir } from '@/lib/http';
import { precios as rutaPrecios } from '@/routes/productos';
import { guardar as rutaGuardar } from '@/routes/productos/precios';

type Datos = {
    sucursales: { id: number; nombre: string }[];
    filas: {
        presentacion_id: number | null;
        nombre: string;
        general: string;
    }[];
    precios: {
        sucursal_id: number;
        presentacion_id: number | null;
        precio: string;
    }[];
};

const clave = (sucursal: number, presentacion: number | null) =>
    `${sucursal}-${presentacion ?? 0}`;

const mensajeDe = (fallo: unknown) =>
    fallo instanceof ErrorHttp
        ? fallo.message
        : 'El sistema no pudo responder. Vuelve a intentarlo.';

/** Precios propios de cada sucursal; vacío sigue el precio del catálogo. */
export function PreciosSucursal({
    producto,
    onCerrar,
}: {
    producto: number;
    onCerrar: () => void;
}) {
    const [datos, setDatos] = useState<Datos | null>(null);
    const [valores, setValores] = useState<Record<string, string>>({});
    const [error, setError] = useState<string | null>(null);
    const [guardando, setGuardando] = useState(false);

    useEffect(() => {
        const control = new AbortController();

        pedir<Datos>(rutaPrecios(producto), undefined, control.signal)
            .then((respuesta) => {
                setDatos(respuesta);
                setValores(
                    Object.fromEntries(
                        respuesta.precios.map((fila) => [
                            clave(fila.sucursal_id, fila.presentacion_id),
                            fila.precio,
                        ]),
                    ),
                );
            })
            .catch((fallo) => {
                if (!control.signal.aborted) {
                    setError(mensajeDe(fallo));
                }
            });

        return () => control.abort();
    }, [producto]);

    if (datos === null) {
        return (
            <div className="flex min-h-40 items-center justify-center px-6 py-5 text-sm text-muted-foreground">
                {error ?? <Spinner />}
            </div>
        );
    }

    const guardar = async () => {
        setGuardando(true);
        setError(null);

        try {
            const { mensaje } = await pedir<{ mensaje: string }>(
                rutaGuardar(producto),
                {
                    precios: datos.sucursales.flatMap((sucursal) =>
                        datos.filas
                            .map((fila) => ({
                                sucursal_id: sucursal.id,
                                presentacion_id: fila.presentacion_id,
                                precio: (
                                    valores[
                                        clave(sucursal.id, fila.presentacion_id)
                                    ] ?? ''
                                ).trim(),
                            }))
                            .filter(({ precio }) => precio !== ''),
                    ),
                },
            );
            toast.success(mensaje);
            router.reload({ only: ['productos'] });
            onCerrar();
        } catch (fallo) {
            setError(mensajeDe(fallo));
        } finally {
            setGuardando(false);
        }
    };

    return (
        <Formulario
            onGuardar={() => void guardar()}
            procesando={guardando}
            accion="Guardar precios"
        >
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="text-left text-muted-foreground">
                            <th className="min-w-28 pr-3 pb-2 font-semibold">
                                Se vende por
                            </th>
                            {datos.sucursales.map((sucursal) => (
                                <th
                                    key={sucursal.id}
                                    scope="col"
                                    className="min-w-24 px-1 pb-2 font-semibold"
                                >
                                    {sucursal.nombre}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {datos.filas.map((fila) => (
                            <tr key={fila.presentacion_id ?? 0}>
                                <th
                                    scope="row"
                                    className="py-1.5 pr-3 text-left align-middle font-medium"
                                >
                                    {fila.nombre}
                                    <span className="block text-xs font-semibold text-muted-foreground">
                                        Catálogo: {formatearSoles(fila.general)}
                                    </span>
                                </th>
                                {datos.sucursales.map((sucursal) => {
                                    const id = clave(
                                        sucursal.id,
                                        fila.presentacion_id,
                                    );

                                    return (
                                        <td key={id} className="px-1 py-1.5">
                                            <Input
                                                aria-label={`Precio de ${fila.nombre} en ${sucursal.nombre}`}
                                                inputMode="decimal"
                                                autoComplete="off"
                                                className="text-right tabular-nums"
                                                placeholder={fila.general}
                                                value={valores[id] ?? ''}
                                                onChange={(evento) =>
                                                    setValores((actuales) => ({
                                                        ...actuales,
                                                        [id]: evento.target
                                                            .value,
                                                    }))
                                                }
                                            />
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="text-sm text-muted-foreground">
                Deja vacío para vender al precio del catálogo: seguirá sus
                cambios. Los precios por cantidad solo se aplican si son más
                baratos que el de la sucursal.
            </p>
            {error && (
                <p
                    role="alert"
                    className="text-sm font-semibold text-destructive"
                >
                    {error}
                </p>
            )}
        </Formulario>
    );
}

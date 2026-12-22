import { useForm, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import type { EstadoGuia } from '@/components/inventario/guia-remision';
import { BuscadorProducto } from '@/components/buscador-producto';
import type { ProductoEncontrado } from '@/components/buscador-producto';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatearCantidad } from '@/lib/formato';
import { recibir, store } from '@/routes/transferencias';

export type Detalle = {
    id: number;
    producto: string;
    unidad: string;
    decimales: boolean;
    cantidad_enviada: string;
    cantidad_recibida: string | null;
    motivo_diferencia: string | null;
};

export type Transferencia = {
    id: number;
    nota: string | null;
    fecha: string;
    cerrada: string | null;
    origen: string;
    destino: string;
    estado: 'enviada' | 'recibida' | 'anulada';
    estado_nombre: string;
    envia: string;
    saliente: boolean;
    /** La última guía de remisión del traslado. */
    guia: { nombre: string; estado: EstadoGuia; estado_nombre: string } | null;
    detalles: Detalle[];
};

const paso = (decimales: boolean) => (decimales ? '0.001' : '1');

type Linea = { producto: ProductoEncontrado; cantidad: string };

export function FormularioEnvio({
    destinos,
    onCerrar,
}: {
    destinos: Opcion[];
    onCerrar: () => void;
}) {
    const sucursal = usePage().props.acceso_sucursales?.activa ?? 0;
    const form = useForm({
        destino_id: destinos.length === 1 ? destinos[0].valor : '',
        nota: '',
        lineas: [] as Linea[],
    });
    const { data, setData } = form;
    const errores = form.errors as Record<string, string | undefined>;

    const agregar = (producto: ProductoEncontrado) => {
        if (data.lineas.some((linea) => linea.producto.id === producto.id)) {
            return;
        }

        setData('lineas', [...data.lineas, { producto, cantidad: '' }]);
    };

    const guardar = () => {
        form.transform(({ destino_id, nota, lineas }) => ({
            sucursal_id: sucursal,
            destino_id,
            nota,
            lineas: lineas.map(({ producto, cantidad }) => ({
                producto_id: producto.id,
                cantidad,
            })),
        }));
        form.submit(store(), {
            preserveScroll: true,
            onSuccess: alGuardar(onCerrar),
        });
    };

    return (
        <Formulario
            procesando={form.processing}
            accion="Enviar"
            onGuardar={guardar}
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Seleccion
                    id="destino_id"
                    etiqueta="Sucursal de destino"
                    valor={data.destino_id}
                    opciones={destinos}
                    onCambiar={(valor) => setData('destino_id', valor)}
                    error={errores.destino_id}
                />
                <Campo
                    id="nota"
                    etiqueta="Nota (opcional)"
                    error={errores.nota}
                >
                    <Input
                        id="nota"
                        value={data.nota}
                        onChange={(e) => setData('nota', e.target.value)}
                        maxLength={255}
                    />
                </Campo>
            </div>
            <Campo id="buscar-producto" etiqueta="Agregar productos">
                <BuscadorProducto id="buscar-producto" onElegir={agregar} />
            </Campo>
            <InputError message={errores.lineas} />
            {data.lineas.length > 0 && (
                <ul className="divide-y divide-background panel">
                    {data.lineas.map(({ producto, cantidad }, indice) => (
                        <li key={producto.id} className="p-3">
                            <div className="flex items-center gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-medium">
                                        {producto.nombre}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        Hay{' '}
                                        {formatearCantidad(producto.disponible)}{' '}
                                        · {producto.unidad}
                                    </p>
                                </div>
                                <Input
                                    type="number"
                                    className="w-28 text-right"
                                    aria-label={`Cantidad de ${producto.nombre}`}
                                    min={paso(producto.decimales)}
                                    max={Number(producto.disponible)}
                                    step={paso(producto.decimales)}
                                    value={cantidad}
                                    onChange={(e) =>
                                        setData(
                                            'lineas',
                                            data.lineas.map((linea) =>
                                                linea.producto.id ===
                                                producto.id
                                                    ? {
                                                          ...linea,
                                                          cantidad:
                                                              e.target.value,
                                                      }
                                                    : linea,
                                            ),
                                        )
                                    }
                                    required
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Quitar ${producto.nombre}`}
                                    onClick={() =>
                                        setData(
                                            'lineas',
                                            data.lineas.filter(
                                                (linea) =>
                                                    linea.producto.id !==
                                                    producto.id,
                                            ),
                                        )
                                    }
                                >
                                    <X />
                                </Button>
                            </div>
                            <InputError
                                message={
                                    errores[`lineas.${indice}.cantidad`] ??
                                    errores[`lineas.${indice}.producto_id`]
                                }
                            />
                        </li>
                    ))}
                </ul>
            )}
        </Formulario>
    );
}

export function FormularioRecepcion({
    transferencia,
    onCerrar,
}: {
    transferencia: Transferencia;
    onCerrar: () => void;
}) {
    const form = useForm({
        detalles: transferencia.detalles.map((detalle) => ({
            id: detalle.id,
            cantidad: String(Number(detalle.cantidad_enviada)),
            motivo: '',
        })),
    });
    const errores = form.errors as Record<string, string | undefined>;

    const cambiar = (
        id: number,
        cambio: { cantidad?: string; motivo?: string },
    ) =>
        form.setData(
            'detalles',
            form.data.detalles.map((fila) =>
                fila.id === id ? { ...fila, ...cambio } : fila,
            ),
        );

    return (
        <Formulario
            procesando={form.processing}
            accion="Confirmar recepción"
            onGuardar={() =>
                form.submit(recibir(transferencia.id), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <p className="text-sm text-muted-foreground">
                Cuenta lo que llegó. Si falta algo, corrige la cantidad y
                explica por qué.
            </p>
            <ul className="divide-y divide-background panel">
                {transferencia.detalles.map((detalle, indice) => {
                    const fila = form.data.detalles[indice];
                    const enviada = Number(detalle.cantidad_enviada);

                    return (
                        <li key={detalle.id} className="space-y-3 p-3">
                            <div className="flex items-center gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-medium">
                                        {detalle.producto}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        Enviado: {formatearCantidad(enviada)} ·{' '}
                                        {detalle.unidad}
                                    </p>
                                </div>
                                <Input
                                    type="number"
                                    className="w-28 text-right"
                                    aria-label={`Recibido de ${detalle.producto}`}
                                    min="0"
                                    max={enviada}
                                    step={paso(detalle.decimales)}
                                    value={fila.cantidad}
                                    onChange={(e) =>
                                        cambiar(detalle.id, {
                                            cantidad: e.target.value,
                                        })
                                    }
                                    required
                                />
                            </div>
                            {fila.cantidad !== '' &&
                                Number(fila.cantidad) < enviada && (
                                    <Input
                                        aria-label={`Motivo de la diferencia de ${detalle.producto}`}
                                        placeholder="¿Por qué llegó menos?"
                                        value={fila.motivo}
                                        onChange={(e) =>
                                            cambiar(detalle.id, {
                                                motivo: e.target.value,
                                            })
                                        }
                                        maxLength={255}
                                        required
                                    />
                                )}
                            <InputError
                                message={errores[`detalles.${indice}.cantidad`]}
                            />
                        </li>
                    );
                })}
            </ul>
        </Formulario>
    );
}

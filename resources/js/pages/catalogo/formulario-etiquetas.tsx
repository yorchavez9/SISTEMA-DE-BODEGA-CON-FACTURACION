import { Minus, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { BuscadorProducto } from '@/components/buscador-producto';
import { Formulario } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ErrorHttp, pedir } from '@/lib/http';
import { imprimir } from '@/lib/imprimir';
import { etiquetas } from '@/routes/productos';

/** Lo mínimo de un producto para etiquetarlo. */
export type ProductoEtiqueta = {
    id: number;
    nombre: string;
    codigo_interno: string;
    presentaciones: { id?: number; nombre: string }[];
};

type Linea = ProductoEtiqueta & { presentacion: string; cantidad: string };

const BASE = '0';
const GUARDADO = 'etiquetas.preferencias';

const FORMATOS = [
    { valor: 'rollo-50x25', etiqueta: 'Rollo de 50 × 25 mm' },
    { valor: 'rollo-40x30', etiqueta: 'Rollo de 40 × 30 mm' },
    { valor: 'rollo-60x40', etiqueta: 'Rollo de 60 × 40 mm' },
    { valor: 'a4-3x8', etiqueta: 'Hoja A4 de 24 (70 × 37 mm)' },
];

function preferencias(): { formato: string; precio: boolean } {
    try {
        const guardadas = JSON.parse(localStorage.getItem(GUARDADO) ?? '{}');

        return {
            formato: FORMATOS.some(({ valor }) => valor === guardadas.formato)
                ? guardadas.formato
                : FORMATOS[0].valor,
            precio: guardadas.precio !== false,
        };
    } catch {
        return { formato: FORMATOS[0].valor, precio: true };
    }
}

export function FormularioEtiquetas({
    iniciales,
    onCerrar,
}: {
    iniciales: ProductoEtiqueta[];
    onCerrar: () => void;
}) {
    const [lineas, setLineas] = useState<Linea[]>(() =>
        iniciales.map((producto) => ({
            ...producto,
            presentacion: BASE,
            cantidad: '1',
        })),
    );
    const [opciones, setOpciones] = useState(preferencias);
    const [error, setError] = useState<string | null>(null);
    const [procesando, setProcesando] = useState(false);

    const cambiar = (indice: number, cambio: Partial<Linea>) =>
        setLineas(
            lineas.map((linea, i) =>
                i === indice ? { ...linea, ...cambio } : linea,
            ),
        );

    const agregar = (
        producto: ProductoEtiqueta & { presentacion_id?: number | null },
    ) => {
        const presentacion = String(producto.presentacion_id ?? BASE);
        const existente = lineas.findIndex(
            (linea) =>
                linea.id === producto.id && linea.presentacion === presentacion,
        );

        // Escanear de nuevo el mismo producto suma una etiqueta más.
        if (existente >= 0) {
            cambiar(existente, {
                cantidad: String(Number(lineas[existente].cantidad || 0) + 1),
            });

            return;
        }

        setLineas([...lineas, { ...producto, presentacion, cantidad: '1' }]);
    };

    const total = lineas.reduce(
        (suma, { cantidad }) => suma + (Number(cantidad) || 0),
        0,
    );

    const ruta = () =>
        etiquetas({
            query: {
                lineas: lineas
                    .filter(({ cantidad }) => Number(cantidad) > 0)
                    .map(
                        ({ id, presentacion, cantidad }) =>
                            `${id}${presentacion === BASE ? '' : `-${presentacion}`}x${Math.trunc(Number(cantidad))}`,
                    )
                    .join(','),
                formato: opciones.formato,
                precio: opciones.precio ? 1 : 0,
            },
        });

    const imprimirEtiquetas = async () => {
        setProcesando(true);
        setError(null);

        try {
            // Primero se revisa: un error se ve aquí y no en el papel.
            const { etiquetas: cantidad } = await pedir<{ etiquetas: number }>(
                ruta(),
            );
            localStorage.setItem(GUARDADO, JSON.stringify(opciones));
            imprimir(ruta().url);
            toast.success(
                cantidad === 1
                    ? 'Se envía 1 etiqueta a imprimir.'
                    : `Se envían ${cantidad} etiquetas a imprimir.`,
            );
            onCerrar();
        } catch (fallo) {
            setError(
                fallo instanceof ErrorHttp
                    ? fallo.message
                    : 'No se pudieron preparar las etiquetas.',
            );
        } finally {
            setProcesando(false);
        }
    };

    return (
        <Formulario
            procesando={procesando}
            incompleto={total < 1}
            accion={total > 1 ? `Imprimir ${total} etiquetas` : 'Imprimir'}
            onGuardar={() => void imprimirEtiquetas()}
        >
            <div className="space-y-2">
                <Label htmlFor="producto-etiqueta">Agregar producto</Label>
                <BuscadorProducto
                    id="producto-etiqueta"
                    onElegir={(producto) => agregar(producto)}
                />
            </div>
            {lineas.length === 0 ? (
                <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                    Escanea o busca los productos que vas a etiquetar.
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {lineas.map((linea, indice) => (
                        <li
                            key={`${linea.id}-${indice}`}
                            className="flex flex-wrap items-center gap-3 p-3"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-medium">
                                    {linea.nombre}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {linea.codigo_interno}
                                </p>
                            </div>
                            {linea.presentaciones.some(({ id }) => id) && (
                                <div className="w-40">
                                    <Seleccion
                                        id={`presentacion-${indice}`}
                                        etiqueta="Presentación"
                                        valor={linea.presentacion}
                                        opciones={[
                                            { valor: BASE, etiqueta: 'Unidad' },
                                            ...linea.presentaciones.flatMap(
                                                ({ id, nombre }) =>
                                                    id
                                                        ? [
                                                              {
                                                                  valor: String(
                                                                      id,
                                                                  ),
                                                                  etiqueta:
                                                                      nombre,
                                                              },
                                                          ]
                                                        : [],
                                            ),
                                        ]}
                                        onCambiar={(presentacion) =>
                                            cambiar(indice, { presentacion })
                                        }
                                    />
                                </div>
                            )}
                            <div className="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={`Una etiqueta menos de ${linea.nombre}`}
                                    disabled={Number(linea.cantidad) <= 1}
                                    onClick={() =>
                                        cambiar(indice, {
                                            cantidad: String(
                                                Number(linea.cantidad) - 1,
                                            ),
                                        })
                                    }
                                >
                                    <Minus />
                                </Button>
                                <Input
                                    type="number"
                                    inputMode="numeric"
                                    min="1"
                                    step="1"
                                    className="w-16 text-center"
                                    aria-label={`Etiquetas de ${linea.nombre}`}
                                    value={linea.cantidad}
                                    onChange={(e) =>
                                        cambiar(indice, {
                                            cantidad: e.target.value,
                                        })
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={`Una etiqueta más de ${linea.nombre}`}
                                    onClick={() =>
                                        cambiar(indice, {
                                            cantidad: String(
                                                Number(linea.cantidad || 0) + 1,
                                            ),
                                        })
                                    }
                                >
                                    <Plus />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Quitar ${linea.nombre}`}
                                    onClick={() =>
                                        setLineas(
                                            lineas.filter(
                                                (_, i) => i !== indice,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <div className="grid gap-4 sm:grid-cols-2 sm:items-end">
                <Seleccion
                    id="formato"
                    etiqueta="Tamaño de etiqueta"
                    valor={opciones.formato}
                    opciones={FORMATOS}
                    onCambiar={(formato) =>
                        setOpciones({ ...opciones, formato })
                    }
                />
                <Label
                    htmlFor="precio"
                    className="flex h-9 cursor-pointer items-center gap-3 font-normal"
                >
                    <Checkbox
                        id="precio"
                        checked={opciones.precio}
                        onCheckedChange={(valor) =>
                            setOpciones({ ...opciones, precio: valor === true })
                        }
                    />
                    Mostrar el precio
                </Label>
            </div>
            {error && (
                <p
                    role="alert"
                    className="rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm text-destructive"
                >
                    {error}
                </p>
            )}
            <p className="text-sm text-muted-foreground">
                Sin código de fábrica se usa el código interno, que el punto de
                venta también reconoce al escanear. En la ventana de impresión
                elige la impresora de etiquetas y escala al 100 %.
            </p>
        </Formulario>
    );
}

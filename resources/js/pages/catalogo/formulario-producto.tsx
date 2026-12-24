import { useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/productos';

export type Presentacion = {
    id: number;
    nombre: string;
    unidad_id: number;
    factor: string;
    precio_venta: string;
    codigo: string | null;
};

export type Producto = {
    id: number;
    codigo_interno: string;
    nombre: string;
    /** Dirección de la foto reducida, o nulo. */
    imagen: string | null;
    categoria_id: number | null;
    categoria: string | null;
    marca: string | null;
    unidad_id: number;
    unidad: string;
    tip_afe_igv: string;
    afecto_icbper: boolean;
    detraccion_codigo: string | null;
    detraccion_porcentaje: string | null;
    precio_venta: string;
    es_servicio: boolean;
    controla_vencimiento: boolean;
    activo: boolean;
    codigos: string[];
    escalas: { desde: string; precio: string }[];
    /** Cuántos precios propios tiene en las sucursales. */
    precios_sucursal: number;
    presentaciones: Presentacion[];
};

export type OpcionesProducto = {
    categorias: Opcion[];
    marcas: string[];
    unidades: Opcion[];
    afectaciones: Opcion[];
    /** Catálogo 54 de SUNAT, con el porcentaje de su tabla si está confirmado. */
    detracciones: (Opcion & { porcentaje: string | null })[];
    /** Hay más de una sucursal activa: se pueden poner precios por sucursal. */
    variasSucursales: boolean;
};

type FormularioProductoProps = {
    producto: Producto | null;
    opciones: OpcionesProducto;
    onCerrar: () => void;
};

const SIN_CATEGORIA = '0';

const SIN_DETRACCION = 'no';

function Titulo({ texto, ayuda }: { texto: string; ayuda: string }) {
    return (
        <div className="pt-3">
            <h3 className="font-medium">{texto}</h3>
            <p className="text-sm text-muted-foreground">{ayuda}</p>
        </div>
    );
}

export function FormularioProducto({
    producto,
    opciones,
    onCerrar,
}: FormularioProductoProps) {
    const form = useForm({
        codigo_interno: producto?.codigo_interno ?? '',
        nombre: producto?.nombre ?? '',
        categoria_id: String(producto?.categoria_id ?? ''),
        marca: producto?.marca ?? '',
        unidad_id: String(producto?.unidad_id ?? opciones.unidades[0].valor),
        tip_afe_igv: producto?.tip_afe_igv ?? '',
        afecto_icbper: producto?.afecto_icbper ?? false,
        detraccion_codigo: producto?.detraccion_codigo ?? '',
        detraccion_porcentaje: producto?.detraccion_porcentaje
            ? String(Number(producto.detraccion_porcentaje))
            : '',
        precio_venta: producto?.precio_venta ?? '',
        es_servicio: producto?.es_servicio ?? false,
        controla_vencimiento: producto?.controla_vencimiento ?? false,
        activo: producto?.activo ?? true,
        codigos: producto?.codigos ?? [],
        escalas: (producto?.escalas ?? []).map(({ desde, precio }) => ({
            desde: String(Number(desde)),
            precio,
        })),
        presentaciones: (producto?.presentaciones ?? []).map((fila) => ({
            id: fila.id as number | null,
            nombre: fila.nombre,
            unidad_id: String(fila.unidad_id),
            factor: String(Number(fila.factor)),
            precio_venta: fila.precio_venta,
            codigo: fila.codigo ?? '',
        })),
    });
    const { data, setData, processing } = form;
    // Los errores de las listas llegan con la posición: "codigos.0".
    const errores = form.errors as Record<string, string | undefined>;

    const cambiarPresentacion = (
        posicion: number,
        cambio: Partial<(typeof data.presentaciones)[number]>,
    ) => {
        setData(
            'presentaciones',
            data.presentaciones.map((fila, indice) =>
                indice === posicion ? { ...fila, ...cambio } : fila,
            ),
        );
        form.clearErrors();
    };

    const cambiarEscala = (
        posicion: number,
        cambio: Partial<(typeof data.escalas)[number]>,
    ) => {
        setData(
            'escalas',
            data.escalas.map((fila, indice) =>
                indice === posicion ? { ...fila, ...cambio } : fila,
            ),
        );
        form.clearErrors();
    };

    return (
        <Formulario
            procesando={processing}
            accion={producto ? 'Guardar cambios' : 'Crear producto'}
            onGuardar={() =>
                form.submit(producto ? update(producto.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo id="nombre" etiqueta="Nombre" error={errores.nombre}>
                <Input
                    id="nombre"
                    value={data.nombre}
                    onChange={(e) => setData('nombre', e.target.value)}
                    maxLength={200}
                    placeholder="Leche evaporada Gloria 400 g"
                    autoFocus
                    required
                />
            </Campo>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="precio_venta"
                    etiqueta="Precio de venta (S/)"
                    error={errores.precio_venta}
                    ayuda="Por unidad, con impuestos incluidos."
                >
                    <Input
                        id="precio_venta"
                        type="number"
                        min="0.01"
                        step="0.01"
                        value={data.precio_venta}
                        onChange={(e) =>
                            setData('precio_venta', e.target.value)
                        }
                        required
                    />
                </Campo>
                <Seleccion
                    id="unidad_id"
                    etiqueta="Unidad de medida"
                    valor={data.unidad_id}
                    opciones={opciones.unidades}
                    onCambiar={(valor) => setData('unidad_id', valor)}
                    error={errores.unidad_id}
                    ayuda="En ella se cuenta el stock. Kilogramo para la venta a granel."
                />
                <Seleccion
                    id="tip_afe_igv"
                    etiqueta="Tratamiento del IGV"
                    valor={data.tip_afe_igv}
                    opciones={opciones.afectaciones}
                    onCambiar={(valor) => setData('tip_afe_igv', valor)}
                    error={errores.tip_afe_igv}
                    ayuda="Si tienes dudas, consúltalo con tu contador."
                />
                <Campo
                    id="codigo_interno"
                    etiqueta="Código interno"
                    error={errores.codigo_interno}
                    ayuda="Vacío: se genera solo."
                >
                    <Input
                        id="codigo_interno"
                        value={data.codigo_interno}
                        onChange={(e) =>
                            setData(
                                'codigo_interno',
                                e.target.value.toUpperCase(),
                            )
                        }
                        maxLength={30}
                        autoComplete="off"
                    />
                </Campo>
                <Seleccion
                    id="categoria_id"
                    etiqueta="Categoría"
                    valor={data.categoria_id || SIN_CATEGORIA}
                    opciones={[
                        { valor: SIN_CATEGORIA, etiqueta: 'Sin categoría' },
                        ...opciones.categorias,
                    ]}
                    onCambiar={(valor) =>
                        setData(
                            'categoria_id',
                            valor === SIN_CATEGORIA ? '' : valor,
                        )
                    }
                    error={errores.categoria_id}
                />
                <Campo
                    id="marca"
                    etiqueta="Marca"
                    error={errores.marca}
                    ayuda="Si no existe, se crea."
                >
                    <Input
                        id="marca"
                        list="marcas"
                        value={data.marca}
                        onChange={(e) => setData('marca', e.target.value)}
                        maxLength={100}
                        autoComplete="off"
                    />
                    <datalist id="marcas">
                        {opciones.marcas.map((marca) => (
                            <option key={marca} value={marca} />
                        ))}
                    </datalist>
                </Campo>
            </div>

            <Titulo
                texto="Códigos de barras"
                ayuda="Escanéalos o escríbelos. Un producto puede tener varios."
            />
            {data.codigos.map((codigo, indice) => (
                <div key={indice}>
                    <div className="flex gap-2">
                        <Input
                            value={codigo}
                            onChange={(e) => {
                                setData(
                                    'codigos',
                                    data.codigos.map((otro, posicion) =>
                                        posicion === indice
                                            ? e.target.value
                                            : otro,
                                    ),
                                );
                                form.clearErrors();
                            }}
                            // El lector envía Enter: no debe guardar el formulario.
                            onKeyDown={(e) =>
                                e.key === 'Enter' && e.preventDefault()
                            }
                            aria-label={`Código de barras ${indice + 1}`}
                            maxLength={50}
                            autoComplete="off"
                            autoFocus={codigo === ''}
                            required
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={`Quitar código ${indice + 1}`}
                            onClick={() =>
                                setData(
                                    'codigos',
                                    data.codigos.filter(
                                        (_, posicion) => posicion !== indice,
                                    ),
                                )
                            }
                        >
                            <X />
                        </Button>
                    </div>
                    <InputError message={errores[`codigos.${indice}`]} />
                </div>
            ))}
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => setData('codigos', [...data.codigos, ''])}
            >
                <Plus /> Agregar código
            </Button>

            <Titulo
                texto="Precios por cantidad"
                ayuda="Al vender por unidad: desde esa cantidad, cada una cuesta menos. Por ejemplo, desde 6, a S/ 2.30 cada una."
            />
            {data.escalas.map((fila, indice) => (
                <div
                    key={indice}
                    className="grid grid-cols-[1fr_1fr_auto] items-start gap-3"
                >
                    <Campo
                        id={`escala-${indice}-desde`}
                        etiqueta="Desde (cantidad)"
                        error={errores[`escalas.${indice}.desde`]}
                    >
                        <Input
                            id={`escala-${indice}-desde`}
                            type="number"
                            min="2"
                            step="any"
                            value={fila.desde}
                            onChange={(e) =>
                                cambiarEscala(indice, { desde: e.target.value })
                            }
                            placeholder="6"
                            required
                        />
                    </Campo>
                    <Campo
                        id={`escala-${indice}-precio`}
                        etiqueta="Precio c/u (S/)"
                        error={errores[`escalas.${indice}.precio`]}
                    >
                        <Input
                            id={`escala-${indice}-precio`}
                            type="number"
                            min="0.01"
                            step="0.01"
                            value={fila.precio}
                            onChange={(e) =>
                                cambiarEscala(indice, {
                                    precio: e.target.value,
                                })
                            }
                            required
                        />
                    </Campo>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="mt-6"
                        aria-label={`Quitar el precio por cantidad ${indice + 1}`}
                        onClick={() =>
                            setData(
                                'escalas',
                                data.escalas.filter(
                                    (_, posicion) => posicion !== indice,
                                ),
                            )
                        }
                    >
                        <X />
                    </Button>
                </div>
            ))}
            <InputError message={errores.escalas} />
            {data.escalas.length < 4 && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        setData('escalas', [
                            ...data.escalas,
                            { desde: '', precio: '' },
                        ])
                    }
                >
                    <Plus /> Agregar precio por cantidad
                </Button>
            )}

            {!data.es_servicio && (
                <>
                    <Titulo
                        texto="Presentaciones"
                        ayuda="Otras formas de venderlo, como la caja de 24. Descuentan del mismo stock."
                    />
                    {data.presentaciones.map((fila, indice) => {
                        const id = `presentacion-${indice}`;
                        const error = (campo: string) =>
                            errores[`presentaciones.${indice}.${campo}`];

                        return (
                            <fieldset
                                key={indice}
                                className="space-y-4 panel p-4"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <legend className="text-sm font-medium">
                                        {fila.nombre ||
                                            `Presentación ${indice + 1}`}
                                    </legend>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        aria-label={`Quitar presentación ${indice + 1}`}
                                        onClick={() =>
                                            setData(
                                                'presentaciones',
                                                data.presentaciones.filter(
                                                    (_, posicion) =>
                                                        posicion !== indice,
                                                ),
                                            )
                                        }
                                    >
                                        <X /> Quitar
                                    </Button>
                                </div>
                                <div className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    <Campo
                                        id={`${id}-nombre`}
                                        etiqueta="Nombre"
                                        error={error('nombre')}
                                    >
                                        <Input
                                            id={`${id}-nombre`}
                                            value={fila.nombre}
                                            onChange={(e) =>
                                                cambiarPresentacion(indice, {
                                                    nombre: e.target.value,
                                                })
                                            }
                                            maxLength={100}
                                            placeholder="Caja x 24"
                                            required
                                        />
                                    </Campo>
                                    <Seleccion
                                        id={`${id}-unidad`}
                                        etiqueta="Unidad"
                                        valor={fila.unidad_id}
                                        opciones={opciones.unidades}
                                        onCambiar={(valor) =>
                                            cambiarPresentacion(indice, {
                                                unidad_id: valor,
                                            })
                                        }
                                        error={error('unidad_id')}
                                    />
                                    <Campo
                                        id={`${id}-factor`}
                                        etiqueta="Contiene"
                                        error={error('factor')}
                                    >
                                        <Input
                                            id={`${id}-factor`}
                                            type="number"
                                            min="0.001"
                                            step="any"
                                            value={fila.factor}
                                            onChange={(e) =>
                                                cambiarPresentacion(indice, {
                                                    factor: e.target.value,
                                                })
                                            }
                                            placeholder="24"
                                            required
                                        />
                                    </Campo>
                                    <Campo
                                        id={`${id}-precio`}
                                        etiqueta="Precio (S/)"
                                        error={error('precio_venta')}
                                    >
                                        <Input
                                            id={`${id}-precio`}
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={fila.precio_venta}
                                            onChange={(e) =>
                                                cambiarPresentacion(indice, {
                                                    precio_venta:
                                                        e.target.value,
                                                })
                                            }
                                            required
                                        />
                                    </Campo>
                                    <Campo
                                        id={`${id}-codigo`}
                                        etiqueta="Código de barras"
                                        error={error('codigo')}
                                    >
                                        <Input
                                            id={`${id}-codigo`}
                                            value={fila.codigo}
                                            onChange={(e) =>
                                                cambiarPresentacion(indice, {
                                                    codigo: e.target.value,
                                                })
                                            }
                                            onKeyDown={(e) =>
                                                e.key === 'Enter' &&
                                                e.preventDefault()
                                            }
                                            maxLength={50}
                                            autoComplete="off"
                                        />
                                    </Campo>
                                </div>
                            </fieldset>
                        );
                    })}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            setData('presentaciones', [
                                ...data.presentaciones,
                                {
                                    id: null,
                                    nombre: '',
                                    unidad_id: opciones.unidades[0].valor,
                                    factor: '',
                                    precio_venta: '',
                                    codigo: '',
                                },
                            ])
                        }
                    >
                        <Plus /> Agregar presentación
                    </Button>
                </>
            )}

            <div className="grid gap-3 pt-3 sm:grid-cols-[1fr_8rem]">
                <Seleccion
                    id="detraccion_codigo"
                    etiqueta="Detracción"
                    valor={data.detraccion_codigo || SIN_DETRACCION}
                    opciones={[
                        { valor: SIN_DETRACCION, etiqueta: 'No está sujeto' },
                        ...opciones.detracciones,
                    ]}
                    onCambiar={(valor) => {
                        const bien = opciones.detracciones.find(
                            (opcion) => opcion.valor === valor,
                        );
                        setData((actual) => ({
                            ...actual,
                            detraccion_codigo:
                                valor === SIN_DETRACCION ? '' : valor,
                            detraccion_porcentaje: bien?.porcentaje ?? '',
                        }));
                    }}
                    error={errores.detraccion_codigo}
                    ayuda="Solo en facturas de más de S/ 700. Confírmalo con tu contador."
                />
                {data.detraccion_codigo !== '' && (
                    <Campo
                        id="detraccion_porcentaje"
                        etiqueta="Porcentaje"
                        error={errores.detraccion_porcentaje}
                    >
                        <Input
                            id="detraccion_porcentaje"
                            inputMode="decimal"
                            className="tabular-nums"
                            value={data.detraccion_porcentaje}
                            onChange={(e) =>
                                setData('detraccion_porcentaje', e.target.value)
                            }
                        />
                    </Campo>
                )}
            </div>

            <div className="grid gap-3 pt-3">
                <Casilla
                    id="es_servicio"
                    etiqueta="Es un servicio"
                    ayuda="Se vende, pero no lleva stock. Por ejemplo, recargas o reparto."
                    marcada={data.es_servicio}
                    onCambiar={(valor) => setData('es_servicio', valor)}
                />
                {!data.es_servicio && (
                    <Casilla
                        id="controla_vencimiento"
                        etiqueta="Controlar vencimiento"
                        ayuda={
                            producto?.controla_vencimiento &&
                            !data.controla_vencimiento
                                ? 'Al guardar se olvidan las fechas de su stock actual.'
                                : 'Al comprarlo se pide la fecha. En Vencimientos verás lo que está por vencer.'
                        }
                        marcada={data.controla_vencimiento}
                        onCambiar={(valor) =>
                            setData('controla_vencimiento', valor)
                        }
                    />
                )}
                <Casilla
                    id="afecto_icbper"
                    etiqueta="Es una bolsa de plástico"
                    ayuda="Se le sumará el impuesto a las bolsas (ICBPER)."
                    marcada={data.afecto_icbper}
                    onCambiar={(valor) => setData('afecto_icbper', valor)}
                />
                <Casilla
                    id="activo"
                    etiqueta="Producto activo"
                    ayuda="Desactívalo para dejar de venderlo sin perder su historial."
                    marcada={data.activo}
                    onCambiar={(valor) => setData('activo', valor)}
                />
            </div>
        </Formulario>
    );
}

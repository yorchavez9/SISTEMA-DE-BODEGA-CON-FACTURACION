import { useForm, usePage } from '@inertiajs/react';
import { Plus, Truck, X } from 'lucide-react';
import { CamposPago } from '@/components/campos-pago';
import type { Metodo } from '@/components/campos-pago';
import { BuscadorProducto } from '@/components/buscador-producto';
import type { ProductoEncontrado } from '@/components/buscador-producto';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { Filtro } from '@/components/shared/filtros';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { FormularioProveedor } from '@/components/terceros/formulario-proveedor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useModal } from '@/hooks/use-modal';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearCantidad, formatearSoles } from '@/lib/formato';
import { store } from '@/routes/compras';

const FACTURA = '01';
const SIN_COMPROBANTE = '00';
const UNIDAD = '0';

export type OpcionesCompra = {
    proveedores: Opcion[];
    documentos: Opcion[];
    comprobantes: Opcion[];
    condiciones: Opcion[];
    tasas: string[];
    metodos: Metodo[];
    caja: string | null;
    nuevoRus: boolean;
    hoy: string;
};

type Linea = {
    clave: number;
    producto: ProductoEncontrado;
    presentacion_id: string;
    cantidad: string;
    importe: string;
    vence_el: string;
    lote: string;
};

const factorDe = ({ producto, presentacion_id }: Linea) =>
    Number(
        producto.presentaciones.find(({ id }) => String(id) === presentacion_id)
            ?.factor ?? 1,
    );

/** Vista previa en céntimos, con la misma regla que `CalculoCompra`. */
function calcular(lineas: Linea[], tasa: number, conIgv: boolean) {
    const centimos = (filas: Linea[]) =>
        filas.reduce(
            (suma, { importe }) => suma + Math.round(Number(importe) * 100),
            0,
        );
    const suma = centimos(lineas);
    const gravado = centimos(lineas.filter(({ producto }) => producto.gravado));
    const igv = conIgv
        ? gravado - Math.round((gravado * 100) / (100 + tasa))
        : Math.round((gravado * tasa) / 100);

    return { igv: igv / 100, total: (conIgv ? suma : suma + igv) / 100 };
}

export function FormularioCompra({
    opciones,
    onCerrar,
}: {
    opciones: OpcionesCompra;
    onCerrar: () => void;
}) {
    const sucursal = usePage().props.acceso_sucursales?.activa ?? 0;
    const creaProveedores = usePermisos()('proveedores.gestionar');
    const nuevoProveedor = useModal();
    const form = useForm({
        proveedor_id: '',
        tipo_comprobante: FACTURA,
        serie: '',
        numero: '',
        fecha: opciones.hoy,
        condicion: 'contado',
        vence_el: '',
        igv_tasa: opciones.tasas[0],
        importes_con_igv: true,
        credito_fiscal: true,
        metodo_pago_id: '',
        referencia: '',
        desde_caja: false,
        lineas: [] as Linea[],
    });
    const { data, setData } = form;
    const errores = form.errors as Record<string, string | undefined>;

    const admiteCredito =
        data.tipo_comprobante === FACTURA && !opciones.nuevoRus;
    const { igv, total } = calcular(
        data.lineas,
        Number(data.igv_tasa),
        data.importes_con_igv,
    );

    const agregar = (producto: ProductoEncontrado) =>
        setData('lineas', [
            ...data.lineas,
            {
                clave:
                    Math.max(0, ...data.lineas.map(({ clave }) => clave)) + 1,
                producto,
                presentacion_id: String(producto.presentacion_id ?? UNIDAD),
                cantidad: '1',
                importe: '',
                vence_el: '',
                lote: '',
            },
        ]);

    const cambiarLinea = (clave: number, cambio: Partial<Linea>) => {
        setData(
            'lineas',
            data.lineas.map((linea) =>
                linea.clave === clave ? { ...linea, ...cambio } : linea,
            ),
        );
        form.clearErrors();
    };

    const guardar = () => {
        form.transform((actual) => ({
            ...actual,
            sucursal_id: sucursal,
            lineas: actual.lineas.map((linea) => ({
                producto_id: linea.producto.id,
                presentacion_id:
                    linea.presentacion_id === UNIDAD
                        ? null
                        : linea.presentacion_id,
                cantidad: linea.cantidad,
                importe: linea.importe,
                ...(linea.producto.controla_vencimiento && {
                    vence_el: linea.vence_el,
                    lote: linea.lote || null,
                }),
            })),
        }));
        form.submit(store(), {
            preserveScroll: true,
            onSuccess: alGuardar(onCerrar),
        });
    };

    return (
        <>
            <Formulario
                procesando={form.processing}
                accion="Registrar compra"
                onGuardar={guardar}
            >
                <div className="flex items-start gap-2">
                    <div className="min-w-0 flex-1">
                        <Seleccion
                            id="proveedor_id"
                            etiqueta="Proveedor"
                            valor={data.proveedor_id}
                            opciones={opciones.proveedores}
                            onCambiar={(valor) =>
                                setData('proveedor_id', valor)
                            }
                            error={errores.proveedor_id}
                        />
                    </div>
                    {creaProveedores && (
                        <Button
                            type="button"
                            variant="outline"
                            className="mt-5.5"
                            aria-label="Nuevo proveedor"
                            onClick={() => nuevoProveedor.abrir()}
                        >
                            <Plus /> Nuevo
                        </Button>
                    )}
                </div>
                <div className="grid items-start gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <Seleccion
                        id="tipo_comprobante"
                        etiqueta="Comprobante"
                        valor={data.tipo_comprobante}
                        opciones={opciones.comprobantes}
                        onCambiar={(valor) =>
                            setData('tipo_comprobante', valor)
                        }
                        error={errores.tipo_comprobante}
                    />
                    {data.tipo_comprobante !== SIN_COMPROBANTE && (
                        <>
                            <Campo
                                id="serie"
                                etiqueta="Serie"
                                error={errores.serie}
                            >
                                <Input
                                    id="serie"
                                    value={data.serie}
                                    onChange={(e) =>
                                        setData(
                                            'serie',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    maxLength={20}
                                    placeholder="F001"
                                    autoComplete="off"
                                    required
                                />
                            </Campo>
                            <Campo
                                id="numero"
                                etiqueta="Número"
                                error={errores.numero}
                            >
                                <Input
                                    id="numero"
                                    value={data.numero}
                                    onChange={(e) =>
                                        setData('numero', e.target.value)
                                    }
                                    maxLength={20}
                                    placeholder="1234"
                                    autoComplete="off"
                                    required
                                />
                            </Campo>
                        </>
                    )}
                    <Campo id="fecha" etiqueta="Fecha" error={errores.fecha}>
                        <Input
                            id="fecha"
                            type="date"
                            max={opciones.hoy}
                            value={data.fecha}
                            onChange={(e) => setData('fecha', e.target.value)}
                            required
                        />
                    </Campo>
                </div>

                <Campo
                    id="buscar-producto"
                    etiqueta="Productos"
                    ayuda="Escribe el importe de toda la línea, como figura en el documento."
                >
                    <BuscadorProducto id="buscar-producto" onElegir={agregar} />
                </Campo>
                <InputError message={errores.lineas} />
                {data.lineas.length > 0 && (
                    <ul className="divide-y divide-background panel">
                        {data.lineas.map((linea, indice) => {
                            const { clave, producto } = linea;
                            const unidades =
                                Number(linea.cantidad) * factorDe(linea);

                            return (
                                <li key={clave} className="space-y-2 p-3">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="min-w-0 truncate font-medium">
                                            {producto.nombre}
                                        </p>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Quitar ${producto.nombre}`}
                                            onClick={() =>
                                                setData(
                                                    'lineas',
                                                    data.lineas.filter(
                                                        (otra) =>
                                                            otra.clave !==
                                                            clave,
                                                    ),
                                                )
                                            }
                                        >
                                            <X />
                                        </Button>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Input
                                            type="number"
                                            className="w-24 text-right"
                                            aria-label={`Cantidad de ${producto.nombre}`}
                                            min="0.001"
                                            step="any"
                                            value={linea.cantidad}
                                            onChange={(e) =>
                                                cambiarLinea(clave, {
                                                    cantidad: e.target.value,
                                                })
                                            }
                                            required
                                        />
                                        <Filtro
                                            etiqueta={`Presentación de ${producto.nombre}`}
                                            valor={linea.presentacion_id}
                                            opciones={[
                                                {
                                                    valor: UNIDAD,
                                                    etiqueta: producto.unidad,
                                                },
                                                ...producto.presentaciones.map(
                                                    ({ id, nombre }) => ({
                                                        valor: String(id),
                                                        etiqueta: nombre,
                                                    }),
                                                ),
                                            ]}
                                            onCambiar={(valor) =>
                                                cambiarLinea(clave, {
                                                    presentacion_id: valor,
                                                })
                                            }
                                        />
                                        <Input
                                            type="number"
                                            className="w-32 text-right"
                                            aria-label={`Importe de ${producto.nombre}`}
                                            placeholder="Importe S/"
                                            min="0"
                                            step="0.01"
                                            value={linea.importe}
                                            onChange={(e) =>
                                                cambiarLinea(clave, {
                                                    importe: e.target.value,
                                                })
                                            }
                                            required
                                        />
                                        {unidades > 0 &&
                                            linea.importe !== '' && (
                                                <p className="text-sm text-muted-foreground">
                                                    Entran{' '}
                                                    {formatearCantidad(
                                                        unidades,
                                                    )}
                                                    , a{' '}
                                                    {formatearSoles(
                                                        Number(linea.importe) /
                                                            unidades,
                                                    )}{' '}
                                                    cada una
                                                </p>
                                            )}
                                    </div>
                                    {producto.controla_vencimiento && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Label
                                                htmlFor={`vence-${clave}`}
                                                className="text-sm text-muted-foreground"
                                            >
                                                Vence el
                                            </Label>
                                            <Input
                                                id={`vence-${clave}`}
                                                type="date"
                                                className="w-40"
                                                value={linea.vence_el}
                                                onChange={(e) =>
                                                    cambiarLinea(clave, {
                                                        vence_el:
                                                            e.target.value,
                                                    })
                                                }
                                                required
                                            />
                                            <Input
                                                className="w-32"
                                                aria-label={`Lote de ${producto.nombre}`}
                                                placeholder="Lote (opcional)"
                                                maxLength={30}
                                                value={linea.lote}
                                                onChange={(e) =>
                                                    cambiarLinea(clave, {
                                                        lote: e.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                    )}
                                    <InputError
                                        message={
                                            errores[
                                                `lineas.${indice}.vence_el`
                                            ] ??
                                            errores[
                                                `lineas.${indice}.cantidad`
                                            ] ??
                                            errores[
                                                `lineas.${indice}.importe`
                                            ] ??
                                            errores[
                                                `lineas.${indice}.presentacion_id`
                                            ]
                                        }
                                    />
                                </li>
                            );
                        })}
                    </ul>
                )}

                <div className="grid items-start gap-3 sm:grid-cols-2">
                    <Casilla
                        id="importes_con_igv"
                        etiqueta="Los importes incluyen IGV"
                        ayuda="Desmárcala si el documento lo suma al final."
                        marcada={data.importes_con_igv}
                        onCambiar={(valor) =>
                            setData('importes_con_igv', valor)
                        }
                    />
                    {admiteCredito && (
                        <Casilla
                            id="credito_fiscal"
                            etiqueta="Uso el IGV como crédito fiscal"
                            ayuda="Entonces no cuenta como costo. Consúltalo con tu contador."
                            marcada={data.credito_fiscal}
                            onCambiar={(valor) =>
                                setData('credito_fiscal', valor)
                            }
                        />
                    )}
                </div>

                <div className="grid items-start gap-5 sm:grid-cols-3">
                    <Seleccion
                        id="igv_tasa"
                        etiqueta="IGV del proveedor"
                        valor={data.igv_tasa}
                        opciones={opciones.tasas.map((tasa) => ({
                            valor: tasa,
                            etiqueta: `${Number(tasa)} %`,
                        }))}
                        onCambiar={(valor) => setData('igv_tasa', valor)}
                        error={errores.igv_tasa}
                    />
                    <Seleccion
                        id="condicion"
                        etiqueta="Forma de pago"
                        valor={data.condicion}
                        opciones={opciones.condiciones}
                        onCambiar={(valor) => setData('condicion', valor)}
                        error={errores.condicion}
                    />
                    {data.condicion === 'credito' && (
                        <Campo
                            id="vence_el"
                            etiqueta="Vence el"
                            error={errores.vence_el}
                        >
                            <Input
                                id="vence_el"
                                type="date"
                                min={data.fecha}
                                value={data.vence_el}
                                onChange={(e) =>
                                    setData('vence_el', e.target.value)
                                }
                                required
                            />
                        </Campo>
                    )}
                </div>
                {data.condicion === 'contado' && (
                    <CamposPago
                        metodos={opciones.metodos}
                        metodo={data.metodo_pago_id}
                        referencia={data.referencia}
                        caja={opciones.caja}
                        desdeCaja={data.desde_caja}
                        errores={errores}
                        onCambiar={(cambio) =>
                            setData((actual) => ({ ...actual, ...cambio }))
                        }
                    />
                )}
                <dl className="flex justify-between gap-4 rounded-xl bg-muted/50 p-4">
                    <div>
                        <dt className="text-sm text-muted-foreground">IGV</dt>
                        <dd className="tabular-nums">{formatearSoles(igv)}</dd>
                    </div>
                    <div className="text-right">
                        <dt className="text-sm text-muted-foreground">
                            Total de la compra
                        </dt>
                        <dd className="text-2xl font-semibold tabular-nums">
                            {formatearSoles(total)}
                        </dd>
                    </div>
                </dl>
            </Formulario>
            <Modal
                abierto={nuevoProveedor.abierto}
                onCerrar={nuevoProveedor.cerrar}
                icono={Truck}
                titulo="Nuevo proveedor"
                descripcion="Al guardarlo podrás elegirlo en la compra"
            >
                <FormularioProveedor
                    proveedor={null}
                    tipos={opciones.documentos}
                    onCerrar={nuevoProveedor.cerrar}
                />
            </Modal>
        </>
    );
}

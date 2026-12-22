import { Ban } from 'lucide-react';
import { router, useForm } from '@inertiajs/react';
import { CamposPago } from '@/components/campos-pago';
import type { Metodo } from '@/components/campos-pago';
import { Campo } from '@/components/shared/campo';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Datos } from '@/components/shared/seccion';
import { Input } from '@/components/ui/input';
import {
    formatearCantidad,
    formatearDia,
    formatearFecha,
    formatearSoles,
} from '@/lib/formato';
import { anular, pagar } from '@/routes/compras';
import { anular as anularPago } from '@/routes/compras/pagos';
import { AccionFila } from '@/components/shared/accion-fila';

type Detalle = {
    id: number;
    producto: string;
    presentacion: string;
    cantidad: string;
    unidad: string;
    unidades: string;
    importe: string;
    costo_unitario: string;
    vence_el: string | null;
    lote: string | null;
};

type Pago = {
    id: number;
    monto: string;
    metodo: string;
    caja: string | null;
    referencia: string | null;
    usuario: string;
    fecha: string;
    anulado: boolean;
};

export type Compra = {
    id: number;
    documento: string;
    proveedor: string;
    usuario: string;
    fecha: string;
    vence_el: string | null;
    credito: boolean;
    credito_fiscal: boolean;
    estado: 'pagada' | 'pendiente' | 'vencida' | 'anulada';
    subtotal: string;
    impuestos: string;
    total: string;
    saldo: string;
    motivo_anulacion: string | null;
    detalles: Detalle[];
    pagos: Pago[];
};

const columnasDetalle: Columna<Detalle>[] = [
    {
        clave: 'producto',
        titulo: 'Producto',
        celda: (fila) => (
            <>
                {fila.producto}
                <span className="block text-sm text-muted-foreground">
                    {formatearCantidad(fila.cantidad)} × {fila.presentacion}
                </span>
                {fila.vence_el && (
                    <span className="block text-sm text-muted-foreground">
                        Vence el {formatearDia(fila.vence_el)}
                        {fila.lote && ` · lote ${fila.lote}`}
                    </span>
                )}
            </>
        ),
    },
    {
        clave: 'unidades',
        titulo: 'Entró al stock',
        celda: (fila) =>
            `${formatearCantidad(fila.unidades)} ${fila.unidad.toLowerCase()}`,
        numerica: true,
        secundaria: true,
    },
    {
        clave: 'costo',
        titulo: 'Costo por unidad',
        celda: (fila) => formatearSoles(fila.costo_unitario),
        numerica: true,
        secundaria: true,
    },
    {
        clave: 'importe',
        titulo: 'Importe',
        celda: (fila) => formatearSoles(fila.importe),
        numerica: true,
    },
];

export function DetalleCompra({ compra }: { compra: Compra }) {
    const columnasPago: Columna<Pago>[] = [
        {
            clave: 'fecha',
            titulo: 'Pago',
            celda: (fila) => (
                <>
                    {fila.metodo}
                    {fila.caja && `, de ${fila.caja}`}
                    {fila.referencia && ` · ${fila.referencia}`}
                    <span className="block text-sm text-muted-foreground">
                        {formatearFecha(fila.fecha)} · {fila.usuario}
                    </span>
                </>
            ),
        },
        {
            clave: 'monto',
            titulo: 'Monto',
            celda: (fila) => formatearSoles(fila.monto),
            numerica: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => {
                if (fila.anulado) {
                    return 'Anulado';
                }

                return (
                    compra.credito && (
                        <Confirmar
                            titulo="¿Anular el pago?"
                            detalle={`Se volverán a deber ${formatearSoles(fila.monto)} a ${compra.proveedor}.`}
                            accion="Anular pago"
                            onConfirmar={() =>
                                router.visit(anularPago(fila.id), {
                                    preserveScroll: true,
                                    preserveState: true,
                                })
                            }
                        >
                            <AccionFila
                                etiqueta="Anular pago"
                                icono={Ban}
                                tono="peligro"
                            />
                        </Confirmar>
                    )
                );
            },
        },
    ];

    return (
        <div className="space-y-5 overflow-y-auto p-6">
            <Datos
                filas={[
                    ['Fecha', formatearDia(compra.fecha)],
                    ['Registrada por', compra.usuario],
                    [
                        'Vence',
                        compra.vence_el
                            ? formatearDia(compra.vence_el)
                            : 'Al contado',
                    ],
                    ['Subtotal', formatearSoles(compra.subtotal)],
                    [
                        compra.credito_fiscal ? 'IGV (crédito fiscal)' : 'IGV',
                        formatearSoles(compra.impuestos),
                    ],
                    ['Total', formatearSoles(compra.total)],
                    ['Falta pagar', formatearSoles(compra.saldo)],
                    ...(compra.motivo_anulacion
                        ? [
                              ['Anulada por', compra.motivo_anulacion] as [
                                  string,
                                  string,
                              ],
                          ]
                        : []),
                ]}
            />
            <DataTable
                columnas={columnasDetalle}
                filas={compra.detalles}
                claveFila={(fila) => fila.id}
            />
            {compra.pagos.length > 0 && (
                <DataTable
                    columnas={columnasPago}
                    filas={compra.pagos}
                    claveFila={(fila) => fila.id}
                />
            )}
        </div>
    );
}

export function FormularioPago({
    compra,
    metodos,
    caja,
    onCerrar,
}: {
    compra: Compra;
    metodos: Metodo[];
    caja: string | null;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        monto: compra.saldo,
        metodo_pago_id: '',
        referencia: '',
        desde_caja: false,
    });

    return (
        <Formulario
            procesando={processing}
            accion="Registrar pago"
            onGuardar={() =>
                submit(pagar(compra.id), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="monto"
                etiqueta="Monto (S/)"
                error={errors.monto}
                ayuda={`Se deben ${formatearSoles(compra.saldo)}. Puedes pagar una parte.`}
            >
                <Input
                    id="monto"
                    type="number"
                    min="0.01"
                    max={compra.saldo}
                    step="0.01"
                    value={data.monto}
                    onChange={(e) => setData('monto', e.target.value)}
                    autoFocus
                    required
                />
            </Campo>
            <CamposPago
                metodos={metodos}
                metodo={data.metodo_pago_id}
                referencia={data.referencia}
                caja={caja}
                desdeCaja={data.desde_caja}
                errores={errors}
                onCambiar={(cambio) =>
                    setData((actual) => ({ ...actual, ...cambio }))
                }
            />
        </Formulario>
    );
}

export function FormularioAnulacion({
    compra,
    onCerrar,
}: {
    compra: Compra;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        motivo: '',
    });

    return (
        <Formulario
            procesando={processing}
            accion="Anular compra"
            onGuardar={() =>
                submit(anular(compra.id), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <p className="text-sm text-muted-foreground">
                La mercadería saldrá del stock y la deuda quedará en cero. No se
                puede deshacer. Si ya vendiste parte, el sistema no dejará
                anularla.
            </p>
            <Campo id="motivo" etiqueta="Motivo" error={errors.motivo}>
                <Input
                    id="motivo"
                    value={data.motivo}
                    onChange={(e) => setData('motivo', e.target.value)}
                    maxLength={255}
                    placeholder="Se registró con un error"
                    autoFocus
                    required
                />
            </Campo>
        </Formulario>
    );
}

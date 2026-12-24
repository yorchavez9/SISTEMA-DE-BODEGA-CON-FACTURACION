import { Ban, ShieldCheck } from 'lucide-react';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import type { TonoEstado } from '@/components/shared/estado-comprobante';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { ErrorHttp, pedir } from '@/lib/http';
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
import { anular, pagar, sunat as rutaSunat } from '@/routes/compras';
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

/** Lo que respondió SUNAT sobre el comprobante del proveedor. */
export type ValidacionSunat = {
    resultado:
        | 'valido'
        | 'anulado'
        | 'no_existe'
        | 'no_autorizado'
        | 'no_encontrado'
        | 'desconocido';
    texto: string;
    avisos: string[];
    fecha: string;
};

export const RESULTADOS_SUNAT: Record<
    ValidacionSunat['resultado'],
    { nombre: string; tono: TonoEstado }
> = {
    valido: { nombre: 'Válido en SUNAT', tono: 'exito' },
    anulado: { nombre: 'Anulado en SUNAT', tono: 'peligro' },
    no_existe: { nombre: 'No existe en SUNAT', tono: 'peligro' },
    no_autorizado: { nombre: 'No autorizado', tono: 'peligro' },
    no_encontrado: { nombre: 'Sin datos de SUNAT', tono: 'aviso' },
    desconocido: { nombre: 'Estado desconocido', tono: 'aviso' },
};

/** Un válido con avisos (proveedor no habido, observaciones) no va en verde. */
export const tonoSunat = (sunat: ValidacionSunat): TonoEstado =>
    sunat.resultado === 'valido' && sunat.avisos.length > 0
        ? 'aviso'
        : RESULTADOS_SUNAT[sunat.resultado].tono;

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
    sunat: ValidacionSunat | null;
    /** Por qué no se puede validar en SUNAT; nulo si se puede. */
    sin_validar: string | null;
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
                <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                    {formatearCantidad(fila.cantidad)} × {fila.presentacion}
                </span>
                {fila.vence_el && (
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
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
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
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
            <SeccionSunat compra={compra} />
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

/** Consulta en SUNAT, por medio de la API, el comprobante del proveedor. */
function SeccionSunat({ compra }: { compra: Compra }) {
    const [sunat, setSunat] = useState(compra.sunat);
    const [consultando, setConsultando] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const validar = async () => {
        setConsultando(true);
        setError(null);

        try {
            const respuesta = await pedir<{ sunat: ValidacionSunat }>(
                rutaSunat(compra.id),
            );
            setSunat(respuesta.sunat);
            router.reload({ only: ['compras'] });
        } catch (fallo) {
            setError(
                fallo instanceof ErrorHttp
                    ? fallo.message
                    : 'El sistema no pudo responder. Vuelve a intentarlo.',
            );
        } finally {
            setConsultando(false);
        }
    };

    return (
        <section
            aria-labelledby={`sunat-${compra.id}`}
            className="space-y-3 rounded-2xl bg-muted/50 p-4"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3
                    id={`sunat-${compra.id}`}
                    className="flex items-center gap-2 font-semibold"
                >
                    <ShieldCheck
                        className="size-4 text-primary"
                        aria-hidden="true"
                    />
                    Comprobante en SUNAT
                </h3>
                {compra.sin_validar === null && (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={consultando}
                        onClick={() => void validar()}
                    >
                        {consultando ? <Spinner /> : <ShieldCheck />}
                        {sunat ? 'Volver a consultar' : 'Validar con SUNAT'}
                    </Button>
                )}
            </div>
            {sunat ? (
                <div className="space-y-2 text-sm">
                    <p className="flex flex-wrap items-center gap-2">
                        <EstadoComprobante
                            estado={sunat.resultado}
                            nombre={RESULTADOS_SUNAT[sunat.resultado].nombre}
                            tono={tonoSunat(sunat)}
                        />
                        <span className="text-muted-foreground">
                            Consultado el {formatearFecha(sunat.fecha)}
                        </span>
                    </p>
                    <p>{sunat.texto}</p>
                    {sunat.avisos.length > 0 && (
                        <ul className="list-disc space-y-1 pl-5 text-muted-foreground">
                            {sunat.avisos.map((aviso) => (
                                <li key={aviso}>{aviso}</li>
                            ))}
                        </ul>
                    )}
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">
                    {compra.sin_validar ??
                        'Comprueba que el comprobante del proveedor existe y no fue anulado. Usa la Consulta Integrada CPE de SUNAT, que solo funciona en producción.'}
                </p>
            )}
            {error && (
                <p
                    role="alert"
                    className="text-sm font-semibold text-destructive"
                >
                    {error}
                </p>
            )}
        </section>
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

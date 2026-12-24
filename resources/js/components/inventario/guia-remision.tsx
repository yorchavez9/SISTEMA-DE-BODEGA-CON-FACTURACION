import { router } from '@inertiajs/react';
import { FileText, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import { Segmentado } from '@/components/ajustes/segmentado';
import { Campo } from '@/components/shared/campo';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import type { TonoEstado } from '@/components/shared/estado-comprobante';
import { Formulario } from '@/components/shared/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatearDia } from '@/lib/formato';
import { ErrorHttp, pedir } from '@/lib/http';
import {
    consultar as rutaConsultar,
    corregir as rutaCorregir,
    pdf as rutaPdf,
} from '@/routes/guias';
import { guia as rutaGuia } from '@/routes/transferencias';
import { emitir as rutaEmitir } from '@/routes/transferencias/guia';
import { guia as rutaGuiaVenta } from '@/routes/ventas';
import { emitir as rutaEmitirVenta } from '@/routes/ventas/guia';
import * as rutasGuiaVenta from '@/routes/ventas/guias';

export type EstadoGuia =
    | 'por_emitir'
    | 'enviada'
    | 'aceptada'
    | 'rechazada'
    | 'error_datos';

export const TONOS_GUIA: Record<EstadoGuia, TonoEstado> = {
    por_emitir: 'info',
    enviada: 'info',
    aceptada: 'exito',
    rechazada: 'peligro',
    error_datos: 'aviso',
};

type DatosGuia = {
    fecha_traslado: string;
    peso_total: string;
    num_bultos: number | null;
    placa: string;
    conductor_dni: string;
    conductor_nombres: string;
    conductor_apellidos: string;
    conductor_licencia: string;
    nota: string;
    /** Solo en el reparto de una venta. */
    m1l?: boolean;
    llegada_direccion?: string;
    llegada_ubigeo?: string;
    destinatario?: string;
};

/** De dónde sale la guía: un traslado entre sucursales o el reparto de una venta. */
export type FuenteGuia =
    | { tipo: 'traslado'; id: number; origen: string }
    | { tipo: 'venta'; id: number };

type Guia = {
    id: number;
    nombre: string;
    estado: EstadoGuia;
    estado_nombre: string;
    en_proceso: boolean;
    mensaje: string | null;
    codigo_sunat: string | null;
    pdf: boolean;
    fecha_traslado: string;
    datos: DatosGuia;
};

type Respuesta = {
    guia: Guia | null;
    /** Se trabaja en la sucursal de donde sale: ahí se emite y se corrige. */
    es_origen: boolean;
    puede_emitir: boolean;
    /** Por qué la venta no puede llevar guía. */
    motivo?: string | null;
    destinatario?: string | null;
    sugerido: Omit<
        DatosGuia,
        'fecha_traslado' | 'peso_total' | 'num_bultos' | 'nota'
    >;
};

const mensajeDe = (fallo: unknown) =>
    fallo instanceof ErrorHttp
        ? fallo.message
        : 'El sistema no pudo responder. Vuelve a intentarlo.';

const hoy = () => new Date().toLocaleDateString('en-CA');

/** Guía de remisión de un traslado o de un reparto: su estado o el formulario para emitirla. */
export function GuiaRemision({
    fuente,
    onCerrar,
}: {
    fuente: FuenteGuia;
    onCerrar: () => void;
}) {
    const reparto = fuente.tipo === 'venta';
    const listado = reparto ? 'ventas' : 'transferencias';
    const rutas = reparto
        ? rutasGuiaVenta
        : { consultar: rutaConsultar, corregir: rutaCorregir, pdf: rutaPdf };
    const [datos, setDatos] = useState<Respuesta | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [corrigiendo, setCorrigiendo] = useState(false);
    const [consultando, setConsultando] = useState(false);

    useEffect(() => {
        const control = new AbortController();

        pedir<Respuesta>(
            fuente.tipo === 'venta'
                ? rutaGuiaVenta(fuente.id)
                : rutaGuia(fuente.id),
            undefined,
            control.signal,
        )
            .then(setDatos)
            .catch((fallo) => {
                if (!control.signal.aborted) {
                    setError(mensajeDe(fallo));
                }
            });

        return () => control.abort();
    }, [fuente.tipo, fuente.id]);

    if (datos === null) {
        return (
            <div className="flex min-h-40 items-center justify-center px-6 py-5 text-sm text-muted-foreground">
                {error ?? <Spinner />}
            </div>
        );
    }

    const guia = datos.guia;
    const mostrarFormulario =
        corrigiendo ||
        (datos.puede_emitir && guia === null) ||
        (datos.puede_emitir && guia?.estado === 'rechazada');

    const alGuardar = (nueva: Guia, mensaje: string) => {
        setDatos({ ...datos, guia: nueva, puede_emitir: false });
        setCorrigiendo(false);
        toast.success(mensaje);
        router.reload({ only: [listado] });
    };

    if (mostrarFormulario) {
        return (
            <FormularioGuia
                destinatario={reparto ? (datos.destinatario ?? '') : null}
                iniciales={
                    corrigiendo && guia
                        ? guia.datos
                        : {
                              ...datos.sugerido,
                              fecha_traslado: hoy(),
                              peso_total: '',
                              num_bultos: null,
                              nota: '',
                          }
                }
                aviso={
                    corrigiendo
                        ? 'Corrige lo que señaló la API. Se envía de nuevo con el mismo número.'
                        : guia?.estado === 'rechazada'
                          ? `SUNAT rechazó ${guia.nombre}. Esta guía tendrá otro número.`
                          : null
                }
                enviar={(valores) =>
                    corrigiendo && guia
                        ? pedir<{ guia: Guia; mensaje: string }>(
                              rutas.corregir(guia.id),
                              valores,
                          )
                        : pedir<{ guia: Guia; mensaje: string }>(
                              fuente.tipo === 'venta'
                                  ? rutaEmitirVenta(fuente.id)
                                  : rutaEmitir(fuente.id),
                              valores,
                          )
                }
                onListo={alGuardar}
            />
        );
    }

    if (guia === null) {
        return (
            <p className="px-6 pt-2 pb-6 text-sm text-muted-foreground">
                {fuente.tipo === 'venta'
                    ? (datos.motivo ?? 'Esta venta no puede llevar guía.')
                    : `La guía se emite en ${fuente.origen} mientras la mercadería está en camino.`}
            </p>
        );
    }

    const consultar = async () => {
        setConsultando(true);

        try {
            const respuesta = await pedir<{ guia: Guia }>(
                rutas.consultar(guia.id),
            );
            setDatos({ ...datos, guia: respuesta.guia });
            router.reload({ only: [listado] });
        } catch (fallo) {
            toast.error(mensajeDe(fallo));
        } finally {
            setConsultando(false);
        }
    };

    return (
        <div className="space-y-4 px-6 pt-2 pb-6">
            <div className="flex flex-wrap items-center gap-3">
                <span className="text-lg font-semibold">{guia.nombre}</span>
                <EstadoComprobante
                    estado={guia.estado}
                    nombre={guia.estado_nombre}
                    tono={TONOS_GUIA[guia.estado]}
                />
            </div>
            <p className="text-sm text-muted-foreground">
                {[
                    `Traslado del ${formatearDia(guia.fecha_traslado)}`,
                    guia.datos.destinatario,
                    guia.datos.llegada_direccion,
                    guia.datos.m1l ? 'Moto o auto' : null,
                    guia.datos.placa,
                    `${guia.datos.conductor_nombres} ${guia.datos.conductor_apellidos}`.trim(),
                    `${guia.datos.peso_total} kg`,
                ]
                    .filter(Boolean)
                    .join(' · ')}
            </p>
            {guia.mensaje && (
                <p
                    className={
                        guia.estado === 'aceptada'
                            ? 'text-sm'
                            : 'text-sm font-semibold text-destructive'
                    }
                >
                    {guia.codigo_sunat && guia.estado === 'rechazada'
                        ? `${guia.codigo_sunat}: `
                        : ''}
                    {guia.mensaje}
                </p>
            )}
            {guia.en_proceso && (
                <p className="text-sm text-muted-foreground">
                    El sistema consulta a SUNAT por su cuenta; puedes adelantar
                    la consulta.
                </p>
            )}
            <div className="flex flex-wrap justify-end gap-2">
                {guia.en_proceso && (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={consultando}
                        onClick={() => void consultar()}
                    >
                        {consultando ? <Spinner /> : <RefreshCw />} Consultar
                        ahora
                    </Button>
                )}
                {guia.estado === 'error_datos' && datos.es_origen && (
                    <Button type="button" onClick={() => setCorrigiendo(true)}>
                        Corregir y reenviar
                    </Button>
                )}
                {guia.pdf && (
                    <Button variant="outline" asChild>
                        <a
                            href={rutas.pdf.url(guia.id)}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <FileText /> Ver PDF
                        </a>
                    </Button>
                )}
                <Button type="button" variant="outline" onClick={onCerrar}>
                    Cerrar
                </Button>
            </div>
        </div>
    );
}

function FormularioGuia({
    destinatario,
    iniciales,
    aviso,
    enviar,
    onListo,
}: {
    /** Nulo en un traslado: el destinatario es la misma empresa. */
    destinatario: string | null;
    iniciales: DatosGuia;
    aviso: string | null;
    enviar: (valores: DatosGuia) => Promise<{ guia: Guia; mensaje: string }>;
    onListo: (guia: Guia, mensaje: string) => void;
}) {
    const reparto = destinatario !== null;
    const [valores, setValores] = useState(iniciales);
    // En moto o auto (M1/L) basta la placa, y es opcional.
    const sinConductor = reparto && valores.m1l === true;
    const [error, setError] = useState<string | null>(null);
    const [enviando, setEnviando] = useState(false);

    const cambiar =
        (campo: keyof DatosGuia) => (evento: FormEvent<HTMLInputElement>) =>
            setValores({ ...valores, [campo]: evento.currentTarget.value });

    const guardar = async () => {
        setEnviando(true);
        setError(null);

        try {
            const { guia, mensaje } = await enviar({
                ...valores,
                num_bultos: valores.num_bultos || null,
            });
            onListo(guia, mensaje);
        } catch (fallo) {
            setError(mensajeDe(fallo));
        } finally {
            setEnviando(false);
        }
    };

    const campo = (
        id: keyof DatosGuia,
        etiqueta: string,
        props: Partial<React.ComponentProps<typeof Input>> = {},
    ) => (
        <Campo id={`guia-${id}`} etiqueta={etiqueta}>
            <Input
                id={`guia-${id}`}
                autoComplete="off"
                value={String(valores[id] ?? '')}
                onChange={cambiar(id)}
                {...props}
            />
        </Campo>
    );

    return (
        <Formulario
            onGuardar={() => void guardar()}
            procesando={enviando}
            accion="Emitir guía"
        >
            {aviso && <p className="text-sm font-semibold">{aviso}</p>}
            {reparto && (
                <>
                    <p className="text-sm">
                        <span className="text-muted-foreground">Para </span>
                        <span className="font-medium">{destinatario}</span>
                    </p>
                    <div className="grid gap-4 sm:grid-cols-[1fr_10rem]">
                        {campo('llegada_direccion', 'Dirección de entrega', {
                            required: true,
                            maxLength: 500,
                            placeholder: 'Jr. Las Flores 123, Mz B Lt 4',
                        })}
                        {campo('llegada_ubigeo', 'Ubigeo del distrito', {
                            required: true,
                            inputMode: 'numeric',
                            maxLength: 6,
                            placeholder: '150101',
                        })}
                    </div>
                </>
            )}
            <div className="grid gap-4 sm:grid-cols-3">
                {campo('fecha_traslado', 'Fecha del traslado', {
                    type: 'date',
                    required: true,
                })}
                {campo('peso_total', 'Peso total (kg)', {
                    inputMode: 'decimal',
                    required: true,
                    placeholder: '25.5',
                })}
                {campo('num_bultos', 'Bultos (opcional)', {
                    inputMode: 'numeric',
                })}
            </div>
            {reparto && (
                <Campo id="guia-vehiculo" etiqueta="Vehículo">
                    <div className="flex">
                        <Segmentado
                            id="guia-vehiculo"
                            etiqueta="Vehículo"
                            valor={valores.m1l ? 'm1l' : 'otro'}
                            opciones={[
                                { valor: 'm1l', etiqueta: 'Moto o auto' },
                                { valor: 'otro', etiqueta: 'Otro vehículo' },
                            ]}
                            onCambiar={(valor) =>
                                setValores({ ...valores, m1l: valor === 'm1l' })
                            }
                        />
                    </div>
                </Campo>
            )}
            {sinConductor ? (
                <div className="grid gap-4 sm:grid-cols-3">
                    {campo('placa', 'Placa (opcional)', {
                        placeholder: '1234AB',
                    })}
                </div>
            ) : (
                <>
                    <div className="grid gap-4 sm:grid-cols-3">
                        {campo('placa', 'Placa del vehículo', {
                            required: true,
                            placeholder: 'ABC123',
                        })}
                        {campo('conductor_dni', 'DNI del conductor', {
                            inputMode: 'numeric',
                            required: true,
                            maxLength: 8,
                        })}
                        {campo('conductor_licencia', 'Licencia de conducir', {
                            required: true,
                            placeholder: 'Q12345678',
                        })}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {campo('conductor_nombres', 'Nombres del conductor', {
                            required: true,
                        })}
                        {campo(
                            'conductor_apellidos',
                            'Apellidos del conductor',
                            {
                                required: true,
                            },
                        )}
                    </div>
                </>
            )}
            {campo('nota', 'Observación (opcional)', { maxLength: 500 })}
            <p className="text-sm text-muted-foreground">
                {reparto
                    ? 'Reparto de una venta (motivo 01) con transporte propio. Los productos salen de la venta, sin lo devuelto. En moto o auto pequeño (categorías M1 y L) no hacen falta los datos del conductor.'
                    : 'Traslado entre establecimientos de la misma empresa (motivo 04) con vehículo propio. Las direcciones salen de las sucursales y los productos, del traslado.'}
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

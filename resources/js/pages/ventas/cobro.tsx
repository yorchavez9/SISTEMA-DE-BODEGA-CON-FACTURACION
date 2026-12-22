import { usePage } from '@inertiajs/react';
import {
    Banknote,
    CalendarClock,
    Send,
    Check,
    CreditCard,
    Landmark,
    Smartphone,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { Segmentado } from '@/components/ajustes/segmentado';
import { Campo } from '@/components/shared/campo';
import { Interruptor } from '@/components/shared/interruptor';
import { Formulario } from '@/components/shared/modal';
import type { Opcion } from '@/components/shared/seleccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { formatearSoles } from '@/lib/formato';
import { cn } from '@/lib/utils';
import type { TonoEstado } from '@/components/shared/estado-comprobante';
import { ErrorHttp, pedir } from '@/lib/http';
import { store } from '@/routes/ventas';
import { aCentimos, paraEnviar, totalCarrito } from './carrito';
import type { Carrito } from './carrito';

const NOTA = '00';
const BOLETA = '03';
const BILLETES = [10, 20, 50, 100, 200];

export type MetodoPos = {
    id: number;
    nombre: string;
    requiere_referencia: boolean;
    efectivo: boolean;
    tipo: string;
};

const ICONOS: Record<string, LucideIcon> = {
    efectivo: Banknote,
    billetera: Smartphone,
    tarjeta: CreditCard,
    transferencia: Landmark,
};

export type OpcionesCobro = {
    metodos: MetodoPos[];
    documentos: Opcion[];
    modos_envio: Opcion[];
    preferencias: {
        documento: string;
        modo_envio: string;
        descuento_maximo: string;
        moneda_minima: string;
        imprimir: boolean;
        vence_el: string;
        hoy: string;
    };
};

export type ComprobanteVenta = {
    nombre: string;
    /** Ancho del ticket configurado: 58 u 80 mm. */
    ticket_mm: number;
    numero: string;
    estado: string;
    /** Estado ante SUNAT, distinto del de la venta. */
    estado_nombre: string;
    situacion: string;
    tono: TonoEstado;
    mensaje: string | null;
    codigo: string | null;
    observaciones: string[];
    modo_envio: string | null;
    entorno: string;
    pdf: boolean;
    /** Se puede entregar al cliente: aceptado, o boleta del resumen. */
    compartible: boolean;
    /** Por qué todavía no se puede enviar. */
    sin_compartir: string | null;
    xml: boolean;
    cdr: boolean;
    /** Por qué todavía no hay CDR. */
    sin_cdr: string | null;
    consultable: boolean;
    en_curso: boolean;
};

export type VentaHecha = {
    id: number;
    nombre: string;
    documento: string;
    /** Nulo en una nota de venta. */
    comprobante: ComprobanteVenta | null;
    total: string;
    redondeo: string;
    saldo: string;
    vuelto: string;
    repetida: boolean;
};

type Entrega = {
    clave: number;
    metodo: MetodoPos;
    /** Vacío: lo que falte para completar. */
    monto: string;
    referencia: string;
};

/** Vista previa con la misma regla que `Cobro` en el servidor. En céntimos. */
function repartir(
    total: number,
    entregas: Entrega[],
    credito: boolean,
    monedaMinima: number,
) {
    const sinCentimos = (monto: number) =>
        Math.floor(monto / monedaMinima) * monedaMinima || monto;
    let resta = entregas.reduce(
        (falta, { monto }) => falta - aCentimos(monto),
        total,
    );
    const montos = entregas.map(({ monto, metodo }) => {
        if (monto !== '') {
            return aCentimos(monto);
        }

        const completa = credito || resta <= 0 ? 0 : resta;
        resta -= completa;

        return metodo.efectivo && completa > 0
            ? sinCentimos(completa)
            : completa;
    });
    const efectivo = entregas.findIndex(({ metodo }) => metodo.efectivo);
    const otros = montos.reduce(
        (suma, monto, indice) => (indice === efectivo ? suma : suma + monto),
        0,
    );
    const recibido = efectivo < 0 ? 0 : montos[efectivo];
    const porCubrir = total - otros;
    const aCobrar =
        credito || efectivo < 0 || porCubrir <= 0
            ? porCubrir
            : sinCentimos(porCubrir);

    return {
        montos,
        /** Positivo si falta; negativo si es vuelto. */
        diferencia: aCobrar - recibido,
        redondeo: porCubrir - aCobrar,
    };
}

type FormularioCobroProps = OpcionesCobro & {
    carrito: Carrito;
    /** Elegido en el carrito. */
    documento: string;
    onCobrada: (venta: VentaHecha) => void;
    /** Cambia el comprobante también en el carrito. */
    onDocumento: (documento: string) => void;
    /** El servidor rechazó el carrito: conviene volver a leer precios y stock. */
    onRechazada: () => void;
};

export function FormularioCobro({
    carrito,
    documento,
    metodos,
    documentos,
    modos_envio,
    preferencias,
    onCobrada,
    onDocumento,
    onRechazada,
}: FormularioCobroProps) {
    const sucursal = usePage().props.acceso_sucursales?.activa ?? 0;
    const [modoEnvio, setModoEnvio] = useState(preferencias.modo_envio);
    const [credito, setCredito] = useState(false);
    const [venceEl, setVenceEl] = useState(preferencias.vence_el);
    const [combinar, setCombinar] = useState(false);
    const [entregas, setEntregas] = useState<Entrega[]>(() =>
        [metodos.find(({ efectivo }) => efectivo) ?? metodos[0]]
            .filter(Boolean)
            .map((metodo) => ({ clave: 1, metodo, monto: '', referencia: '' })),
    );
    const [enviando, setEnviando] = useState(false);
    const [error, setError] = useState('');

    const total = totalCarrito(carrito.lineas);
    const { montos, diferencia, redondeo } = repartir(
        total,
        entregas,
        credito,
        aCentimos(preferencias.moneda_minima),
    );
    const conEfectivo = entregas.find(({ metodo }) => metodo.efectivo);
    const nombreDocumento =
        documentos.find(({ valor }) => valor === documento)?.etiqueta ??
        'Nota de venta';
    const falta = !credito && diferencia > 0;

    const cambiar = (clave: number, cambio: Partial<Entrega>) => {
        setError('');
        setEntregas((actuales) =>
            actuales.map((entrega) =>
                entrega.clave === clave ? { ...entrega, ...cambio } : entrega,
            ),
        );
    };

    /** Un toque cambia el método; combinando, lo suma o lo quita. */
    const elegirMetodo = (metodo: MetodoPos) => {
        setError('');
        setEntregas((actuales) => {
            const elegida = actuales.find(
                (entrega) => entrega.metodo.id === metodo.id,
            );

            if (!combinar) {
                return [
                    {
                        clave: 1,
                        metodo,
                        monto: '',
                        referencia: elegida?.referencia ?? '',
                    },
                ];
            }

            if (elegida) {
                return actuales.length > 1
                    ? actuales.filter((entrega) => entrega !== elegida)
                    : actuales;
            }

            return [
                ...actuales,
                {
                    clave:
                        Math.max(0, ...actuales.map(({ clave }) => clave)) + 1,
                    metodo,
                    monto: '',
                    referencia: '',
                },
            ];
        });
    };

    const cambiarCombinar = (activo: boolean) => {
        setCombinar(activo);

        if (!activo) {
            setEntregas((actuales) =>
                actuales
                    .slice(0, 1)
                    .map((entrega) => ({ ...entrega, monto: '' })),
            );
        }
    };

    const cobrar = async () => {
        if (enviando) {
            return;
        }

        setEnviando(true);
        setError('');

        try {
            const venta = await pedir<VentaHecha>(store(), {
                uuid: carrito.uuid,
                sucursal_id: sucursal,
                cliente_id: carrito.cliente?.id ?? null,
                cotizacion_id: carrito.cotizacion?.id ?? null,
                tipo_documento: documento,
                modo_envio: documento === BOLETA ? modoEnvio : null,
                credito,
                vence_el: credito ? venceEl : null,
                total: (total / 100).toFixed(2),
                lineas: paraEnviar(carrito.lineas),
                pagos: entregas
                    .map(({ metodo, referencia }, indice) => ({
                        metodo_pago_id: metodo.id,
                        monto: (montos[indice] / 100).toFixed(2),
                        referencia: referencia || null,
                    }))
                    .filter((_, indice) => montos[indice] > 0),
            });
            onCobrada(venta);
        } catch (fallo) {
            const sinRespuesta =
                !(fallo instanceof ErrorHttp) ||
                fallo.estado === null ||
                fallo.estado >= 500;

            setError(
                sinRespuesta
                    ? 'No se pudo confirmar la venta. Vuelve a tocar Cobrar: si ya se registró, no se cobrará dos veces.'
                    : fallo.message,
            );

            if (!sinRespuesta) {
                onRechazada();
            }
        } finally {
            setEnviando(false);
        }
    };

    return (
        <Formulario
            procesando={enviando}
            accion={credito ? 'Fiar' : `Cobrar ${formatearSoles(total / 100)}`}
            onGuardar={() => void cobrar()}
        >
            <dl className="grid grid-cols-2 gap-3">
                <div className="rounded-xl bg-muted/70 p-4">
                    <dt className="text-sm text-muted-foreground">Total</dt>
                    <dd className="text-3xl font-semibold tracking-tight tabular-nums">
                        {formatearSoles(total / 100)}
                    </dd>
                </div>
                <div
                    className={cn(
                        'rounded-xl p-4 transition-colors',
                        credito || falta
                            ? 'bg-muted/70'
                            : 'bg-muted text-primary-texto',
                    )}
                    aria-live="polite"
                >
                    <dt
                        className={cn(
                            'text-sm',
                            credito || falta
                                ? 'text-muted-foreground'
                                : 'text-primary-texto',
                        )}
                    >
                        {credito
                            ? 'Queda debiendo'
                            : falta
                              ? 'Falta'
                              : 'Vuelto'}
                    </dt>
                    <dd className="text-3xl font-semibold tracking-tight tabular-nums">
                        {formatearSoles(Math.abs(diferencia) / 100)}
                    </dd>
                </div>
            </dl>
            {redondeo > 0 && (
                <p className="-mt-2 text-sm text-muted-foreground">
                    En efectivo se redondea {formatearSoles(redondeo / 100)} a
                    favor del cliente.
                </p>
            )}

            <fieldset className="space-y-3">
                <div className="flex items-center justify-between gap-4">
                    <legend className="text-sm font-medium">
                        {credito ? 'Adelanto (opcional)' : 'Cómo paga'}
                    </legend>
                    {metodos.length > 1 && (
                        <label className="flex cursor-pointer items-center gap-2 text-sm text-muted-foreground">
                            Combinar
                            <Switch
                                checked={combinar}
                                onCheckedChange={cambiarCombinar}
                                aria-label="Combinar métodos de pago"
                            />
                        </label>
                    )}
                </div>
                <div
                    role="group"
                    aria-label="Métodos de pago"
                    className="grid grid-cols-2 gap-2 sm:grid-cols-3"
                >
                    {metodos.map((metodo) => {
                        const Icono = ICONOS[metodo.tipo] ?? Wallet;
                        const activo = entregas.some(
                            (entrega) => entrega.metodo.id === metodo.id,
                        );

                        return (
                            <button
                                key={metodo.id}
                                type="button"
                                aria-pressed={activo}
                                onClick={() => elegirMetodo(metodo)}
                                className={cn(
                                    'relative flex h-16 flex-col items-start justify-between rounded-xl px-3 py-2.5 text-left text-sm font-medium transition-[background-color,transform] focus-visible:foco active:scale-[0.97]',
                                    activo
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-muted/70 hover:bg-accent',
                                )}
                            >
                                <Icono
                                    className={cn(
                                        'size-4',
                                        !activo && 'text-muted-foreground',
                                    )}
                                    aria-hidden="true"
                                />
                                <span className="truncate">
                                    {metodo.nombre}
                                </span>
                                {activo && (
                                    <Check
                                        className="absolute top-2.5 right-2.5 size-4 animate-in zoom-in-50"
                                        aria-hidden="true"
                                    />
                                )}
                            </button>
                        );
                    })}
                </div>

                <div className="space-y-2">
                    {entregas.map((entrega, indice) => {
                        const recibe =
                            entrega.metodo.efectivo && !credito && !combinar;

                        return (
                            <div
                                key={entrega.clave}
                                className="flex flex-wrap items-center gap-2 rounded-xl bg-muted/40 p-2 pl-3"
                            >
                                <span className="min-w-24 flex-1 text-sm text-muted-foreground">
                                    {recibe
                                        ? 'Recibido'
                                        : `Monto en ${entrega.metodo.nombre.toLowerCase()}`}
                                </span>
                                <div className="relative">
                                    <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground">
                                        S/
                                    </span>
                                    <Input
                                        type="number"
                                        inputMode="decimal"
                                        className="h-10 w-36 pl-8 text-right text-base font-medium tabular-nums"
                                        aria-label={
                                            recibe
                                                ? 'Efectivo recibido'
                                                : `Monto en ${entrega.metodo.nombre}`
                                        }
                                        min="0"
                                        step="0.01"
                                        placeholder={(
                                            montos[indice] / 100
                                        ).toFixed(2)}
                                        value={entrega.monto}
                                        onChange={(e) =>
                                            cambiar(entrega.clave, {
                                                monto: e.target.value,
                                            })
                                        }
                                        onFocus={(e) => e.target.select()}
                                        autoFocus={indice === 0}
                                    />
                                </div>
                                {entrega.metodo.requiere_referencia && (
                                    <Input
                                        className="h-10 w-full sm:w-44"
                                        aria-label={`Número de operación de ${entrega.metodo.nombre}`}
                                        placeholder="N.º de operación"
                                        maxLength={50}
                                        autoComplete="off"
                                        value={entrega.referencia}
                                        onChange={(e) =>
                                            cambiar(entrega.clave, {
                                                referencia: e.target.value,
                                            })
                                        }
                                        required={montos[indice] > 0}
                                    />
                                )}
                            </div>
                        );
                    })}
                </div>
                {conEfectivo && !credito && (
                    <div
                        className="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Billetes"
                    >
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={() =>
                                cambiar(conEfectivo.clave, { monto: '' })
                            }
                        >
                            Exacto
                        </Button>
                        {BILLETES.filter(
                            (billete) => billete * 100 >= total,
                        ).map((billete) => (
                            <Button
                                key={billete}
                                type="button"
                                variant="secondary"
                                size="sm"
                                className="tabular-nums"
                                onClick={() =>
                                    cambiar(conEfectivo.clave, {
                                        monto: String(billete),
                                    })
                                }
                            >
                                S/ {billete}
                            </Button>
                        ))}
                    </div>
                )}
            </fieldset>

            <Interruptor
                id="credito"
                etiqueta="Fiar esta venta"
                ayuda={
                    carrito.cliente
                        ? `${carrito.cliente.nombre} puede deber hasta ${formatearSoles(carrito.cliente.credito)} más.`
                        : 'Primero elige un cliente en el carrito.'
                }
                activo={credito}
                onCambiar={(valor) => {
                    setCredito(valor);
                    setError('');
                }}
            />
            {credito && (
                <Campo id="vence_el" etiqueta="Debe pagar hasta el">
                    <Input
                        id="vence_el"
                        type="date"
                        min={preferencias.hoy}
                        value={venceEl}
                        onChange={(e) => setVenceEl(e.target.value)}
                        required
                    />
                </Campo>
            )}

            <div className="space-y-3 rounded-xl bg-muted/40 p-4">
                {documentos.length > 1 ? (
                    <div className="space-y-2">
                        <p className="text-sm text-muted-foreground">
                            Comprobante
                        </p>
                        <Segmentado
                            etiqueta="Comprobante"
                            valor={documento}
                            opciones={documentos.map((opcion) => ({
                                ...opcion,
                                etiqueta: opcion.etiqueta.replace(
                                    ' (interna)',
                                    '',
                                ),
                            }))}
                            onCambiar={(elegido) => {
                                setError('');
                                onDocumento(elegido);
                            }}
                            lleno
                        />
                    </div>
                ) : (
                    <p className="flex items-center justify-between gap-4 text-sm">
                        <span className="text-muted-foreground">
                            Comprobante
                        </span>
                        <span className="font-medium">{nombreDocumento}</span>
                    </p>
                )}
                {documento === BOLETA && (
                    <ModalidadEnvio
                        valor={modoEnvio}
                        opciones={modos_envio}
                        predeterminada={preferencias.modo_envio}
                        onCambiar={setModoEnvio}
                    />
                )}
                <p className="text-xs text-muted-foreground">
                    {documento === NOTA
                        ? documentos.length === 1
                            ? 'Control interno. Para emitir boletas y facturas, completa la conexión, el régimen y las series en Configuración.'
                            : 'Control interno. No reemplaza a la boleta.'
                        : documento === BOLETA && modoEnvio === 'resumen'
                          ? 'Se registra al terminar la venta y verás su PDF al instante. SUNAT la recibe con el resumen del día.'
                          : 'Se envía a SUNAT al terminar la venta. Verás el PDF y la respuesta de SUNAT al instante.'}
                </p>
            </div>
            {error && (
                <Alert variant="destructive">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}
        </Formulario>
    );
}

const MODALIDADES: Record<
    string,
    { icono: LucideIcon; titulo: string; detalle: string }
> = {
    individual: {
        icono: Send,
        titulo: 'Envío individual',
        detalle: 'Va a SUNAT ahora y su respuesta llega en segundos.',
    },
    resumen: {
        icono: CalendarClock,
        titulo: 'Resumen diario',
        detalle: 'Se registra ahora y va a SUNAT con las boletas del día.',
    },
};

/** Cómo llega la boleta a SUNAT. Parte de lo que eligió la empresa. */
function ModalidadEnvio({
    valor,
    opciones,
    predeterminada,
    onCambiar,
}: {
    valor: string;
    opciones: Opcion[];
    predeterminada: string;
    onCambiar: (valor: string) => void;
}) {
    return (
        <fieldset className="space-y-2">
            <legend className="mb-2 text-sm text-muted-foreground">
                Envío a SUNAT
            </legend>
            <div className="grid gap-2 sm:grid-cols-2">
                {opciones.map(({ valor: opcion, etiqueta }) => {
                    const modalidad = MODALIDADES[opcion];
                    const Icono = modalidad?.icono ?? Send;
                    const elegida = valor === opcion;

                    return (
                        <label
                            key={opcion}
                            className={cn(
                                'relative flex cursor-pointer items-start gap-3 rounded-xl p-3 transition-colors duration-150 has-focus-visible:ring-2 has-focus-visible:ring-ring',
                                elegida
                                    ? 'bg-foreground/8'
                                    : 'bg-background hover:bg-background/70',
                            )}
                        >
                            <input
                                type="radio"
                                name="modo_envio"
                                value={opcion}
                                checked={elegida}
                                onChange={() => onCambiar(opcion)}
                                className="sr-only"
                            />
                            <span
                                className={cn(
                                    'flex size-8 shrink-0 items-center justify-center rounded-lg transition-colors',
                                    elegida
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-muted text-muted-foreground',
                                )}
                            >
                                <Icono className="size-4" aria-hidden="true" />
                            </span>
                            <span className="min-w-0 space-y-0.5">
                                <span className="flex flex-wrap items-center gap-x-2 text-sm font-medium">
                                    {modalidad?.titulo ?? etiqueta}
                                    {opcion === predeterminada && (
                                        <span className="text-xs font-normal text-muted-foreground">
                                            Predeterminada
                                        </span>
                                    )}
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    {modalidad?.detalle}
                                </span>
                            </span>
                            {elegida && (
                                <Check
                                    className="absolute top-3 right-3 size-4 text-primary-texto"
                                    aria-hidden="true"
                                />
                            )}
                        </label>
                    );
                })}
            </div>
        </fieldset>
    );
}

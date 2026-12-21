import { usePage } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { Filtro } from '@/components/shared/filtros';
import { Formulario } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatearSoles } from '@/lib/formato';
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
    estado: string;
    estado_nombre: string;
    pdf: boolean;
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
    onCobrada: (venta: VentaHecha) => void;
    /** El servidor rechazó el carrito: conviene volver a leer precios y stock. */
    onRechazada: () => void;
};

export function FormularioCobro({
    carrito,
    metodos,
    documentos,
    modos_envio,
    preferencias,
    onCobrada,
    onRechazada,
}: FormularioCobroProps) {
    const sucursal = usePage().props.acceso_sucursales?.activa ?? 0;
    const [documento, setDocumento] = useState(preferencias.documento);
    const [modoEnvio, setModoEnvio] = useState(preferencias.modo_envio);
    const [credito, setCredito] = useState(false);
    const [venceEl, setVenceEl] = useState(preferencias.vence_el);
    const [entregas, setEntregas] = useState<Entrega[]>(() =>
        [metodos.find(({ efectivo }) => efectivo) ?? metodos[0]].map(
            (metodo) => ({ clave: 1, metodo, monto: '', referencia: '' }),
        ),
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
    const libres = metodos.filter(
        ({ id }) => !entregas.some(({ metodo }) => metodo.id === id),
    );
    const conEfectivo = entregas.find(({ metodo }) => metodo.efectivo);

    const cambiar = (clave: number, cambio: Partial<Entrega>) => {
        setError('');
        setEntregas((actuales) =>
            actuales.map((entrega) =>
                entrega.clave === clave ? { ...entrega, ...cambio } : entrega,
            ),
        );
    };

    const agregar = () =>
        setEntregas((actuales) => [
            ...actuales,
            {
                clave: Math.max(0, ...actuales.map(({ clave }) => clave)) + 1,
                metodo: libres[0],
                monto: '',
                referencia: '',
            },
        ]);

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
            accion={credito ? 'Fiar' : 'Cobrar'}
            onGuardar={() => void cobrar()}
        >
            <dl className="flex items-end justify-between gap-4 rounded-xl bg-muted/50 p-4">
                <div>
                    <dt className="text-sm text-muted-foreground">Total</dt>
                    <dd className="text-3xl font-semibold tabular-nums">
                        {formatearSoles(total / 100)}
                    </dd>
                </div>
                <div className="text-right" aria-live="polite">
                    <dt className="text-sm text-muted-foreground">
                        {credito
                            ? 'Queda debiendo'
                            : diferencia > 0
                              ? 'Falta'
                              : 'Vuelto'}
                    </dt>
                    <dd className="text-3xl font-semibold tabular-nums">
                        {formatearSoles(Math.abs(diferencia) / 100)}
                    </dd>
                </div>
            </dl>
            {redondeo > 0 && (
                <p className="text-sm text-muted-foreground">
                    En efectivo se redondea {formatearSoles(redondeo / 100)} a
                    favor del cliente.
                </p>
            )}

            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Seleccion
                    id="tipo_documento"
                    etiqueta="Documento"
                    valor={documento}
                    opciones={documentos}
                    onCambiar={setDocumento}
                    ayuda={
                        documento === NOTA
                            ? documentos.length === 1
                                ? 'Control interno. Para emitir boletas y facturas, completa la conexión, el régimen y las series en Configuración.'
                                : 'Control interno. No reemplaza a la boleta.'
                            : 'Se envía a SUNAT al terminar la venta.'
                    }
                />
                {documento === BOLETA && (
                    <Seleccion
                        id="modo_envio"
                        etiqueta="Envío de la boleta"
                        valor={modoEnvio}
                        opciones={modos_envio}
                        onCambiar={setModoEnvio}
                    />
                )}
            </div>

            <Casilla
                id="credito"
                etiqueta="Fiar esta venta"
                ayuda={
                    carrito.cliente
                        ? `${carrito.cliente.nombre} puede deber hasta ${formatearSoles(carrito.cliente.credito)} más.`
                        : 'Primero elige un cliente en el carrito.'
                }
                marcada={credito}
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

            <fieldset className="space-y-3">
                <legend className="mb-2 text-sm font-medium">
                    {credito ? 'Adelanto (opcional)' : 'Pago'}
                </legend>
                {entregas.map((entrega, indice) => (
                    <div
                        key={entrega.clave}
                        className="flex flex-wrap items-center gap-2"
                    >
                        <Filtro
                            etiqueta="Método de pago"
                            valor={String(entrega.metodo.id)}
                            opciones={[entrega.metodo, ...libres]
                                .sort((a, b) => a.id - b.id)
                                .map(({ id, nombre }) => ({
                                    valor: String(id),
                                    etiqueta: nombre,
                                }))}
                            onCambiar={(id) =>
                                cambiar(entrega.clave, {
                                    metodo:
                                        metodos.find(
                                            (metodo) =>
                                                String(metodo.id) === id,
                                        ) ?? entrega.metodo,
                                })
                            }
                        />
                        <Input
                            type="number"
                            className="w-32 text-right"
                            aria-label={`Monto en ${entrega.metodo.nombre}`}
                            min="0"
                            step="0.01"
                            placeholder={(montos[indice] / 100).toFixed(2)}
                            value={entrega.monto}
                            onChange={(e) =>
                                cambiar(entrega.clave, {
                                    monto: e.target.value,
                                })
                            }
                            autoFocus={indice === 0}
                        />
                        {entrega.metodo.requiere_referencia && (
                            <Input
                                className="w-40"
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
                        {entregas.length > 1 && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={`Quitar ${entrega.metodo.nombre}`}
                                onClick={() =>
                                    setEntregas((actuales) =>
                                        actuales.filter(
                                            ({ clave }) =>
                                                clave !== entrega.clave,
                                        ),
                                    )
                                }
                            >
                                <X />
                            </Button>
                        )}
                    </div>
                ))}
                <div className="flex flex-wrap gap-2">
                    {conEfectivo && !credito && (
                        <>
                            {BILLETES.map((billete) => (
                                <Button
                                    key={billete}
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    onClick={() =>
                                        cambiar(conEfectivo.clave, {
                                            monto: String(billete),
                                        })
                                    }
                                >
                                    S/ {billete}
                                </Button>
                            ))}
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
                        </>
                    )}
                    {libres.length > 0 && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={agregar}
                        >
                            <Plus /> Otro método
                        </Button>
                    )}
                </div>
            </fieldset>
            {error && (
                <Alert variant="destructive">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}
        </Formulario>
    );
}

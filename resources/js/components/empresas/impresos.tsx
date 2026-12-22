import { Deferred, useForm } from '@inertiajs/react';
import { Plus, Receipt, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { Seleccion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { useModal } from '@/hooks/use-modal';
import { impresos as guardarImpresos } from '@/routes/facturacion-empresa';
import type { Billetera, Cuenta, CuentaBancaria } from './tipos';

const MAXIMO = 5;

const monedas = [
    { valor: 'PEN', etiqueta: 'Soles' },
    { valor: 'USD', etiqueta: 'Dólares' },
];

const billeteras = [
    { valor: 'yape', etiqueta: 'Yape' },
    { valor: 'plin', etiqueta: 'Plin' },
    { valor: 'tunki', etiqueta: 'Tunki' },
    { valor: 'otro', etiqueta: 'Otra' },
];

type ListaProps<Fila> = {
    titulo: string;
    filas: Fila[];
    nueva: Fila;
    onCambiar: (filas: Fila[]) => void;
    error?: string;
    fila: (
        fila: Fila,
        indice: number,
        cambiar: (fila: Fila) => void,
    ) => ReactNode;
};

/** Lista editable de hasta cinco elementos. */
function Lista<Fila>({
    titulo,
    filas,
    nueva,
    onCambiar,
    error,
    fila,
}: ListaProps<Fila>) {
    return (
        <fieldset className="space-y-3">
            <div className="flex items-center justify-between gap-2">
                <legend className="text-sm font-medium">{titulo}</legend>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    disabled={filas.length >= MAXIMO}
                    onClick={() => onCambiar([...filas, nueva])}
                >
                    <Plus /> Agregar
                </Button>
            </div>
            {filas.length === 0 && (
                <p className="text-sm text-muted-foreground">Ninguno.</p>
            )}
            {filas.map((actual, indice) => (
                <div
                    key={indice}
                    className="flex items-start gap-2 rounded-xl bg-muted/50 p-3"
                >
                    <div className="grid min-w-0 flex-1 items-start gap-3 sm:grid-cols-2">
                        {fila(actual, indice, (cambiada) =>
                            onCambiar(
                                filas.map((otra, posicion) =>
                                    posicion === indice ? cambiada : otra,
                                ),
                            ),
                        )}
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Quitar ${titulo.toLowerCase()} ${indice + 1}`}
                        onClick={() =>
                            onCambiar(
                                filas.filter(
                                    (_, posicion) => posicion !== indice,
                                ),
                            )
                        }
                    >
                        <Trash2 />
                    </Button>
                </div>
            ))}
            {error && <p className="text-sm text-destructive">{error}</p>}
        </fieldset>
    );
}

function FormularioImpresos({
    empresa,
    cuenta,
    onCerrar,
}: {
    empresa: number;
    cuenta: Cuenta;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm<{
        telefonos: string[];
        emails: string[];
        cuentas_bancarias: CuentaBancaria[];
        billeteras_digitales: Billetera[];
        mensaje_agradecimiento: string;
        mensaje_promocional: string;
        url_webhook: string;
    }>({
        telefonos: cuenta.telefonos ?? [],
        emails: cuenta.emails ?? [],
        cuentas_bancarias: (cuenta.cuentas_bancarias ?? []).map((fila) => ({
            ...fila,
            cci: fila.cci ?? '',
            titular: fila.titular ?? '',
        })),
        billeteras_digitales: (cuenta.billeteras_digitales ?? []).map(
            (fila) => ({
                ...fila,
                titular: fila.titular ?? '',
            }),
        ),
        mensaje_agradecimiento: cuenta.mensaje_agradecimiento ?? '',
        mensaje_promocional: cuenta.mensaje_promocional ?? '',
        url_webhook: '',
    });
    const errores = errors as Partial<Record<string, string>>;
    const primerError = (prefijo: string) =>
        Object.entries(errores).find(([clave]) =>
            clave.startsWith(prefijo),
        )?.[1];

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarImpresos(empresa), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Lista
                titulo="Teléfonos"
                filas={data.telefonos}
                nueva=""
                onCambiar={(filas) => setData('telefonos', filas)}
                error={primerError('telefonos')}
                fila={(valor, indice, cambiar) => (
                    <Input
                        aria-label={`Teléfono ${indice + 1}`}
                        value={valor}
                        onChange={(e) => cambiar(e.target.value)}
                        maxLength={20}
                        inputMode="tel"
                        required
                    />
                )}
            />
            <Lista
                titulo="Correos"
                filas={data.emails}
                nueva=""
                onCambiar={(filas) => setData('emails', filas)}
                error={primerError('emails')}
                fila={(valor, indice, cambiar) => (
                    <Input
                        aria-label={`Correo ${indice + 1}`}
                        type="email"
                        value={valor}
                        onChange={(e) => cambiar(e.target.value)}
                        maxLength={100}
                        required
                    />
                )}
            />
            <Lista
                titulo="Cuentas bancarias"
                filas={data.cuentas_bancarias}
                nueva={{
                    banco: '',
                    tipo_cuenta: 'Ahorros',
                    moneda: 'PEN',
                    numero: '',
                    cci: '',
                    titular: '',
                }}
                onCambiar={(filas) => setData('cuentas_bancarias', filas)}
                error={primerError('cuentas_bancarias')}
                fila={(cuentaBancaria, indice, cambiar) => (
                    <>
                        <Input
                            aria-label={`Banco de la cuenta ${indice + 1}`}
                            placeholder="Banco"
                            value={cuentaBancaria.banco}
                            onChange={(e) =>
                                cambiar({
                                    ...cuentaBancaria,
                                    banco: e.target.value,
                                })
                            }
                            maxLength={50}
                            required
                        />
                        <Input
                            aria-label={`Tipo de la cuenta ${indice + 1}`}
                            placeholder="Ahorros o corriente"
                            value={cuentaBancaria.tipo_cuenta}
                            onChange={(e) =>
                                cambiar({
                                    ...cuentaBancaria,
                                    tipo_cuenta: e.target.value,
                                })
                            }
                            maxLength={30}
                            required
                        />
                        <Input
                            aria-label={`Número de la cuenta ${indice + 1}`}
                            placeholder="Número"
                            value={cuentaBancaria.numero}
                            onChange={(e) =>
                                cambiar({
                                    ...cuentaBancaria,
                                    numero: e.target.value,
                                })
                            }
                            maxLength={30}
                            required
                        />
                        <Input
                            aria-label={`CCI de la cuenta ${indice + 1}`}
                            placeholder="CCI (opcional)"
                            value={cuentaBancaria.cci ?? ''}
                            onChange={(e) =>
                                cambiar({
                                    ...cuentaBancaria,
                                    cci: e.target.value,
                                })
                            }
                            maxLength={25}
                        />
                        <Seleccion
                            id={`moneda-${indice}`}
                            etiqueta="Moneda"
                            valor={cuentaBancaria.moneda}
                            opciones={monedas}
                            onCambiar={(moneda) =>
                                cambiar({ ...cuentaBancaria, moneda })
                            }
                        />
                        <Campo
                            id={`titular-cuenta-${indice}`}
                            etiqueta="Titular (opcional)"
                        >
                            <Input
                                id={`titular-cuenta-${indice}`}
                                value={cuentaBancaria.titular ?? ''}
                                onChange={(e) =>
                                    cambiar({
                                        ...cuentaBancaria,
                                        titular: e.target.value,
                                    })
                                }
                                maxLength={100}
                            />
                        </Campo>
                    </>
                )}
            />
            <Lista
                titulo="Billeteras digitales"
                filas={data.billeteras_digitales}
                nueva={{ tipo: 'yape', numero: '', titular: '' }}
                onCambiar={(filas) => setData('billeteras_digitales', filas)}
                error={primerError('billeteras_digitales')}
                fila={(billetera, indice, cambiar) => (
                    <>
                        <Seleccion
                            id={`billetera-${indice}`}
                            etiqueta="Billetera"
                            valor={billetera.tipo}
                            opciones={billeteras}
                            onCambiar={(tipo) =>
                                cambiar({ ...billetera, tipo })
                            }
                        />
                        <Campo
                            id={`numero-billetera-${indice}`}
                            etiqueta="Número"
                        >
                            <Input
                                id={`numero-billetera-${indice}`}
                                value={billetera.numero}
                                onChange={(e) =>
                                    cambiar({
                                        ...billetera,
                                        numero: e.target.value,
                                    })
                                }
                                maxLength={20}
                                inputMode="tel"
                                required
                            />
                        </Campo>
                    </>
                )}
            />
            <Campo
                id="mensaje_agradecimiento"
                etiqueta="Mensaje de agradecimiento"
                error={errores.mensaje_agradecimiento}
            >
                <Textarea
                    id="mensaje_agradecimiento"
                    value={data.mensaje_agradecimiento}
                    onChange={(e) =>
                        setData('mensaje_agradecimiento', e.target.value)
                    }
                    maxLength={500}
                    rows={2}
                />
            </Campo>
            <Campo
                id="mensaje_promocional"
                etiqueta="Mensaje promocional"
                error={errores.mensaje_promocional}
            >
                <Textarea
                    id="mensaje_promocional"
                    value={data.mensaje_promocional}
                    onChange={(e) =>
                        setData('mensaje_promocional', e.target.value)
                    }
                    maxLength={500}
                    rows={2}
                />
            </Campo>
            <Campo
                id="url_webhook"
                etiqueta="Webhook (opcional)"
                error={errores.url_webhook}
                ayuda={
                    cuenta.tiene_webhook
                        ? 'Ya tiene uno. Escribe otro solo para reemplazarlo.'
                        : 'La API avisará a esta dirección cuando SUNAT responda.'
                }
            >
                <Input
                    id="url_webhook"
                    type="url"
                    value={data.url_webhook}
                    onChange={(e) => setData('url_webhook', e.target.value)}
                    autoComplete="off"
                />
            </Campo>
            <p className="text-sm text-muted-foreground">
                La API no permite borrar un mensaje ni el webhook: para
                cambiarlos, escribe otro texto.
            </p>
        </Formulario>
    );
}

/** Un valor guardado en la API, alineado como dato. */
function Valor({ children }: { children: ReactNode }) {
    return (
        <div className="max-w-full text-sm break-words sm:max-w-80 sm:text-right">
            {children || <span className="text-muted-foreground">—</span>}
        </div>
    );
}

const lista = (valores: string[] | null | undefined) =>
    valores && valores.length > 0 ? valores.join(', ') : 'Ninguno';

function Resumen({
    cuenta,
    empresa,
    puedeConexion,
}: {
    cuenta: Cuenta | undefined;
    empresa: number;
    puedeConexion: boolean;
}) {
    const modal = useModal();

    if (!cuenta?.disponible) {
        return (
            <p className="panel p-5 text-sm text-muted-foreground">
                {cuenta?.error ??
                    'Estos datos viven en la API: podrás verlos y editarlos cuando la empresa esté conectada y verificada.'}
            </p>
        );
    }

    return (
        <>
            <Filas>
                <Fila etiqueta="Teléfonos">
                    <Valor>{lista(cuenta.telefonos)}</Valor>
                </Fila>
                <Fila etiqueta="Correos">
                    <Valor>{lista(cuenta.emails)}</Valor>
                </Fila>
                <Fila
                    etiqueta="Cuentas bancarias"
                    descripcion="Para que el cliente te pague por transferencia."
                >
                    <Valor>
                        {(cuenta.cuentas_bancarias ?? []).length > 0
                            ? (cuenta.cuentas_bancarias ?? []).map((fila) => (
                                  <span key={fila.numero} className="block">
                                      {fila.banco} {fila.moneda}{' '}
                                      <span className="tabular-nums">
                                          {fila.numero}
                                      </span>
                                  </span>
                              ))
                            : 'Ninguna'}
                    </Valor>
                </Fila>
                <Fila etiqueta="Billeteras digitales">
                    <Valor>
                        {(cuenta.billeteras_digitales ?? []).length > 0
                            ? (cuenta.billeteras_digitales ?? []).map(
                                  (fila) => (
                                      <span
                                          key={fila.numero}
                                          className="block capitalize"
                                      >
                                          {fila.tipo}{' '}
                                          <span className="tabular-nums">
                                              {fila.numero}
                                          </span>
                                      </span>
                                  ),
                              )
                            : 'Ninguna'}
                    </Valor>
                </Fila>
                <Fila etiqueta="Mensaje de agradecimiento">
                    <Valor>{cuenta.mensaje_agradecimiento}</Valor>
                </Fila>
                <Fila etiqueta="Mensaje promocional">
                    <Valor>{cuenta.mensaje_promocional}</Valor>
                </Fila>
                <Fila
                    etiqueta="Webhook"
                    descripcion="La dirección a la que la API avisa cuando SUNAT responde."
                >
                    <Valor>
                        {cuenta.tiene_webhook
                            ? 'Configurado'
                            : 'Sin configurar'}
                    </Valor>
                </Fila>
            </Filas>
            {puedeConexion && (
                <div className="flex justify-end">
                    <Button variant="outline" onClick={() => modal.abrir()}>
                        Editar datos impresos
                    </Button>
                </div>
            )}
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={Receipt}
                titulo="Datos impresos"
                descripcion="Se guardan en la API y salen en sus comprobantes"
                amplio
            >
                <FormularioImpresos
                    empresa={empresa}
                    cuenta={cuenta}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </>
    );
}

export function PestanaImpresos({
    empresa,
    cuenta,
    puedeConexion,
    conectada,
}: {
    empresa: number;
    cuenta: Cuenta | undefined;
    puedeConexion: boolean;
    conectada: boolean;
}) {
    return (
        <Grupo
            titulo="Datos en sus comprobantes"
            descripcion="Contacto, cuentas de pago y mensajes que la API imprime en el PDF de cada comprobante."
        >
            {conectada ? (
                <Deferred
                    data="cuenta"
                    fallback={
                        <div className="space-y-4 panel p-5" aria-busy="true">
                            {Array.from({ length: 4 }, (_, indice) => (
                                <Skeleton key={indice} className="h-8" />
                            ))}
                            <span className="sr-only">Consultando la API…</span>
                        </div>
                    }
                >
                    <Resumen
                        cuenta={cuenta}
                        empresa={empresa}
                        puedeConexion={puedeConexion}
                    />
                </Deferred>
            ) : (
                <Resumen
                    cuenta={undefined}
                    empresa={empresa}
                    puedeConexion={puedeConexion}
                />
            )}
        </Grupo>
    );
}

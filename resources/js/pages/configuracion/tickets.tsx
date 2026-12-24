import { Head, useForm, usePage } from '@inertiajs/react';
import { FormularioAjustes } from '@/components/ajustes/formulario-ajustes';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { ImpresionDirecta } from '@/components/ajustes/impresion-directa';
import { Segmentado } from '@/components/ajustes/segmentado';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { configuracion } from '@/routes';
import { update as guardarImpresion } from '@/routes/configuracion/impresion';

type Impresion = { ancho_mm: number; mensaje: string; automatica: boolean };

/** 80 mm se dibujan a 256 px; 58 mm, a escala. */
const ANCHO_VISTA = { 80: 256, 58: 186 } as const;

/** Un ticket de ejemplo: muestra el ancho del papel y el mensaje al pie. */
function VistaTicket({ ancho, mensaje }: { ancho: number; mensaje: string }) {
    const { name } = usePage().props;
    const lineas: [string, string][] = [
        ['2 × Arroz 1 kg', '9.00'],
        ['1 × Aceite 1 L', '8.50'],
        ['3 × Leche 400 g', '11.40'],
    ];

    return (
        <figure className="flex flex-col items-center gap-3">
            <div
                className="space-y-3 rounded-sm bg-white px-4 py-5 font-mono text-[0.6875rem] leading-relaxed text-neutral-800 transition-[width] duration-300 ease-out"
                style={{
                    width: ANCHO_VISTA[ancho === 58 ? 58 : 80],
                }}
                aria-hidden="true"
            >
                <p className="text-center font-semibold uppercase">{name}</p>
                <div className="space-y-0.5">
                    {lineas.map(([detalle, importe]) => (
                        <p key={detalle} className="flex justify-between gap-2">
                            <span className="truncate">{detalle}</span>
                            <span className="tabular-nums">{importe}</span>
                        </p>
                    ))}
                </div>
                <p className="flex justify-between font-semibold">
                    <span>TOTAL S/</span>
                    <span className="tabular-nums">28.90</span>
                </p>
                {mensaje.trim() && (
                    <p className="text-center break-words whitespace-pre-line">
                        {mensaje.trim()}
                    </p>
                )}
            </div>
            <figcaption className="text-xs text-muted-foreground">
                Vista previa en papel de {ancho} mm
            </figcaption>
        </figure>
    );
}

type Props = { impresion: Impresion; predeterminada: Impresion };

export default function Tickets({ impresion, predeterminada }: Props) {
    const formulario = useForm<Impresion>({ ...impresion });
    const { data, setData, errors } = formulario;

    return (
        <>
            <Head title="Tickets" />
            <div className="grid items-start gap-10 xl:grid-cols-[minmax(0,1fr)_auto]">
                <Grupo
                    titulo="Impresión del ticket"
                    descripcion="Ajústala a tu impresora térmica."
                >
                    <FormularioAjustes
                        titulo="Impresión del ticket"
                        formulario={formulario}
                        ruta={guardarImpresion()}
                        predeterminados={predeterminada}
                    >
                        <Filas>
                            <Fila
                                etiqueta="Ancho del papel"
                                descripcion="El de tu rollo térmico. El más común es 80 mm."
                                error={errors.ancho_mm}
                            >
                                <Segmentado
                                    etiqueta="Ancho del papel"
                                    valor={String(data.ancho_mm)}
                                    opciones={[
                                        { valor: '80', etiqueta: '80 mm' },
                                        { valor: '58', etiqueta: '58 mm' },
                                    ]}
                                    onCambiar={(ancho) =>
                                        setData('ancho_mm', Number(ancho))
                                    }
                                />
                            </Fila>
                            <Fila
                                etiqueta="Imprimir al terminar cada venta"
                                descripcion="Sale el ticket sin pulsar «Imprimir». Apagado, se imprime solo cuando lo pidas."
                                htmlFor="automatica"
                                error={errors.automatica}
                            >
                                <Switch
                                    id="automatica"
                                    checked={data.automatica}
                                    onCheckedChange={(valor) =>
                                        setData('automatica', valor)
                                    }
                                />
                            </Fila>
                            <Fila
                                etiqueta="Mensaje al pie"
                                descripcion="Un agradecimiento o un aviso corto. Déjalo vacío para no imprimir nada."
                                htmlFor="mensaje"
                                error={errors.mensaje}
                                apilada
                            >
                                <Input
                                    id="mensaje"
                                    value={data.mensaje}
                                    onChange={(e) =>
                                        setData('mensaje', e.target.value)
                                    }
                                    maxLength={200}
                                    placeholder="Gracias por su compra"
                                />
                                <p className="text-right text-xs text-muted-foreground tabular-nums">
                                    {data.mensaje.length} / 200
                                </p>
                            </Fila>
                        </Filas>
                    </FormularioAjustes>
                </Grupo>
                <div className="flex justify-center panel p-6 xl:sticky xl:top-20 xl:w-80">
                    <VistaTicket ancho={data.ancho_mm} mensaje={data.mensaje} />
                </div>
            </div>
            <div className="mt-10 xl:max-w-[calc(100%-22.5rem)]">
                <ImpresionDirecta />
            </div>
        </>
    );
}

Tickets.layout = {
    breadcrumbs: [{ title: 'Configuración', href: configuracion() }],
};

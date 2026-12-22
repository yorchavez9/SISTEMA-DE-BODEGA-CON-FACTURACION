import { Copy, Mail, MessageCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { ErrorHttp, pedir } from '@/lib/http';
import { copiar } from '@/lib/portapapeles';
import { envio } from '@/routes/ventas';
import { correo as rutaCorreo } from '@/routes/ventas/envio';

type Envio = {
    enlace: string;
    vence: string;
    celular: string | null;
    correo: string | null;
    cliente: string | null;
    correo_disponible: boolean;
    mensaje: string;
};

const mensajeDe = (fallo: unknown) =>
    fallo instanceof Error ? fallo.message : 'No se pudo completar.';

/** Celular del Perú en formato internacional sin signos, o null. */
function internacional(texto: string): string | null {
    const digitos = texto.replace(/\D/g, '');

    if (/^9\d{8}$/.test(digitos)) {
        return `51${digitos}`;
    }

    return /^519\d{8}$/.test(digitos) ? digitos : null;
}

/**
 * Entrega el comprobante al cliente. WhatsApp se abre con el mensaje y un
 * enlace firmado al PDF: la persona decide si lo envía. El correo sale desde
 * el servidor con el PDF y el XML adjuntos.
 */
export function EnviarComprobante({
    venta,
    onCerrar,
}: {
    venta: number;
    onCerrar: () => void;
}) {
    const [datos, setDatos] = useState<Envio | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const control = new AbortController();

        pedir<Envio>(envio(venta), undefined, control.signal)
            .then(setDatos)
            .catch((fallo) => {
                if (!control.signal.aborted) {
                    setError(mensajeDe(fallo));
                }
            });

        return () => control.abort();
    }, [venta]);

    if (error) {
        return (
            <p className="px-6 pt-3 pb-6 text-sm text-muted-foreground">
                {error}
            </p>
        );
    }

    if (!datos) {
        return (
            <div className="flex items-center gap-2 px-6 pt-3 pb-6 text-sm text-muted-foreground">
                <Spinner /> Preparando el enlace…
            </div>
        );
    }

    return <Formulario venta={venta} datos={datos} onCerrar={onCerrar} />;
}

function Formulario({
    venta,
    datos,
    onCerrar,
}: {
    venta: number;
    datos: Envio;
    onCerrar: () => void;
}) {
    const [mensaje, setMensaje] = useState(datos.mensaje);
    const [celular, setCelular] = useState(
        datos.celular ? datos.celular.slice(2) : '',
    );
    const [correo, setCorreo] = useState(datos.correo ?? '');
    const [guardar, setGuardar] = useState(true);
    const [enviando, setEnviando] = useState(false);
    const [errorCorreo, setErrorCorreo] = useState<string | undefined>();

    const numero = internacional(celular);
    const celularInvalido = celular.trim() !== '' && numero === null;
    const texto = `${mensaje.trim()}\n\nTu comprobante: ${datos.enlace}`;
    // Sin número, WhatsApp deja elegir el contacto.
    const whatsapp = `https://wa.me/${numero ?? ''}?text=${encodeURIComponent(texto)}`;
    const puedeGuardar = datos.cliente !== null && !datos.correo;

    const enviarCorreo = async () => {
        setEnviando(true);
        setErrorCorreo(undefined);

        try {
            const { mensaje: aviso } = await pedir<{ mensaje: string }>(
                rutaCorreo(venta),
                { correo, mensaje, guardar: puedeGuardar && guardar },
            );
            toast.success(aviso);
            onCerrar();
        } catch (fallo) {
            if (fallo instanceof ErrorHttp && fallo.estado === 422) {
                setErrorCorreo(fallo.message);
            } else {
                toast.error(mensajeDe(fallo));
            }
        } finally {
            setEnviando(false);
        }
    };

    return (
        <div className="flex min-h-0 flex-col">
            <div className="min-h-0 space-y-6 overflow-y-auto px-6 pt-3 pb-6">
                <Campo
                    id="envio-mensaje"
                    etiqueta="Mensaje"
                    ayuda={`Se agrega el enlace al PDF, que sirve hasta el ${datos.vence}.`}
                >
                    <Textarea
                        id="envio-mensaje"
                        value={mensaje}
                        onChange={(e) => setMensaje(e.target.value)}
                        maxLength={1000}
                        className="min-h-24"
                    />
                </Campo>

                <section
                    aria-labelledby="envio-whatsapp"
                    className="space-y-3 rounded-2xl bg-muted/50 p-4"
                >
                    <h3
                        id="envio-whatsapp"
                        className="flex items-center gap-2 font-semibold"
                    >
                        <MessageCircle
                            className="size-4 text-primary"
                            aria-hidden="true"
                        />
                        WhatsApp
                    </h3>
                    <Campo
                        id="envio-celular"
                        etiqueta="Celular (opcional)"
                        error={
                            celularInvalido
                                ? 'Escribe un celular del Perú: 9 dígitos que empiezan en 9.'
                                : undefined
                        }
                        ayuda="Sin número, eliges el contacto en WhatsApp."
                    >
                        <Input
                            id="envio-celular"
                            inputMode="tel"
                            autoComplete="off"
                            placeholder="987 654 321"
                            value={celular}
                            onChange={(e) => setCelular(e.target.value)}
                        />
                    </Campo>
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={async () => {
                                if (await copiar(texto)) {
                                    toast.success('Mensaje y enlace copiados.');
                                } else {
                                    toast.error('No se pudo copiar.');
                                }
                            }}
                        >
                            <Copy /> Copiar
                        </Button>
                        {celularInvalido || mensaje.trim() === '' ? (
                            <Button type="button" disabled>
                                <MessageCircle /> Abrir WhatsApp
                            </Button>
                        ) : (
                            <Button asChild>
                                <a
                                    href={whatsapp}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    onClick={onCerrar}
                                >
                                    <MessageCircle /> Abrir WhatsApp
                                </a>
                            </Button>
                        )}
                    </div>
                </section>

                <section
                    aria-labelledby="envio-correo"
                    className="space-y-3 rounded-2xl bg-muted/50 p-4"
                >
                    <h3
                        id="envio-correo"
                        className="flex items-center gap-2 font-semibold"
                    >
                        <Mail
                            className="size-4 text-primary"
                            aria-hidden="true"
                        />
                        Correo
                    </h3>
                    {datos.correo_disponible ? (
                        <form
                            className="space-y-3"
                            onSubmit={(evento) => {
                                evento.preventDefault();
                                void enviarCorreo();
                            }}
                        >
                            <Campo
                                id="envio-correo-campo"
                                etiqueta="Correo del cliente"
                                error={errorCorreo}
                                ayuda="Lleva el PDF y el XML adjuntos."
                            >
                                <Input
                                    id="envio-correo-campo"
                                    type="email"
                                    required
                                    autoComplete="off"
                                    placeholder="cliente@correo.com"
                                    value={correo}
                                    onChange={(e) => setCorreo(e.target.value)}
                                />
                            </Campo>
                            {puedeGuardar && (
                                <Casilla
                                    id="envio-guardar"
                                    etiqueta={`Guardar este correo en ${datos.cliente}`}
                                    marcada={guardar}
                                    onCambiar={setGuardar}
                                />
                            )}
                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={
                                        enviando ||
                                        correo.trim() === '' ||
                                        mensaje.trim() === ''
                                    }
                                >
                                    {enviando ? <Spinner /> : <Mail />} Enviar
                                    por correo
                                </Button>
                            </div>
                        </form>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            El correo del sistema todavía no está configurado.
                            Pídele al administrador que complete los datos MAIL_
                            del archivo .env.
                        </p>
                    )}
                </section>
            </div>
        </div>
    );
}

import { useHttp } from '@inertiajs/react';
import { Info, Search } from 'lucide-react';
import { useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Campo } from '@/components/shared/campo';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

const SIN_DOCUMENTO = '0';

/** Documentos que APIsPERU puede consultar, con su número de dígitos. */
const CONSULTABLES: Record<string, number> = { '1': 8, '6': 11 };

type Respuesta = {
    /** Nombre con el que ya figura en el sistema. */
    registrado: string | null;
    nombre?: string;
    direccion?: string | null;
    advertencia?: string | null;
};

export type DatosDocumento = { nombre: string; direccion: string | null };

type CampoDocumentoProps = {
    tipos: Opcion[];
    tipo: string;
    numero: string;
    consultar: { url: string; method: 'post' };
    errores: { tipo_doc?: string; num_doc?: string };
    onCambiar: (documento: { tipo_doc: string; num_doc: string }) => void;
    onCompletar: (datos: DatosDocumento) => void;
};

/**
 * Tipo y número de documento. La consulta solo ahorra escribir: si falla, el
 * formulario se completa a mano.
 */
export function CampoDocumento({
    tipos,
    tipo,
    numero,
    consultar,
    errores,
    onCambiar,
    onCompletar,
}: CampoDocumentoProps) {
    const [aviso, setAviso] = useState('');
    const http = useHttp<{ tipo_doc: string; num_doc: string }, Respuesta>({
        tipo_doc: '',
        num_doc: '',
    });
    const digitos = CONSULTABLES[tipo];
    const consultable = digitos !== undefined;
    const completo = consultable && numero.length === digitos;

    const cambiar = (documento: { tipo_doc: string; num_doc: string }) => {
        // La respuesta de un número anterior ya no sirve.
        http.cancel();
        setAviso('');
        onCambiar(documento);
    };

    const buscar = () => {
        if (!completo || http.processing) {
            return;
        }

        setAviso('');
        http.transform(() => ({ tipo_doc: tipo, num_doc: numero }));
        http.submit(consultar, {
            onSuccess: (respuesta) => {
                if (respuesta.registrado !== null) {
                    setAviso(`Ya está registrado: ${respuesta.registrado}.`);

                    return;
                }

                setAviso(respuesta.advertencia ?? '');
                onCompletar({
                    nombre: respuesta.nombre ?? '',
                    direccion: respuesta.direccion ?? null,
                });
            },
            onError: (fallos) => {
                const mensaje = Object.values(fallos)[0];
                setAviso(`${String(mensaje)} Puedes escribir los datos.`);
            },
            onHttpException: ({ status }) =>
                setAviso(
                    status === 429
                        ? 'Demasiadas consultas seguidas. Espera un minuto o escribe los datos.'
                        : 'No se pudo consultar. Puedes escribir los datos.',
                ),
            onNetworkError: () =>
                setAviso('No hay conexión. Puedes escribir los datos.'),
        }).catch(() => {
            // Cada fallo ya se avisó arriba; cancelar no necesita aviso.
        });
    };

    const alPulsar = (evento: KeyboardEvent) => {
        if (evento.key === 'Enter' && consultable) {
            evento.preventDefault();
            buscar();
        }
    };

    return (
        <div className="space-y-3">
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Seleccion
                    id="tipo_doc"
                    etiqueta="Documento"
                    valor={tipo || SIN_DOCUMENTO}
                    opciones={[
                        { valor: SIN_DOCUMENTO, etiqueta: 'Sin documento' },
                        ...tipos,
                    ]}
                    onCambiar={(valor) =>
                        cambiar({
                            tipo_doc: valor === SIN_DOCUMENTO ? '' : valor,
                            num_doc: valor === SIN_DOCUMENTO ? '' : numero,
                        })
                    }
                    error={errores.tipo_doc}
                />
                {tipo !== '' && (
                    <Campo
                        id="num_doc"
                        etiqueta="Número"
                        error={errores.num_doc}
                    >
                        <div className="flex gap-2">
                            <Input
                                id="num_doc"
                                value={numero}
                                onChange={(e) =>
                                    cambiar({
                                        tipo_doc: tipo,
                                        num_doc: consultable
                                            ? e.target.value.replace(/\D/g, '')
                                            : e.target.value.toUpperCase(),
                                    })
                                }
                                onKeyDown={alPulsar}
                                inputMode={consultable ? 'numeric' : 'text'}
                                maxLength={digitos ?? 15}
                                autoComplete="off"
                                required
                            />
                            {consultable && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={buscar}
                                    disabled={!completo || http.processing}
                                >
                                    {http.processing ? <Spinner /> : <Search />}
                                    Consultar
                                </Button>
                            )}
                        </div>
                    </Campo>
                )}
            </div>
            {aviso && (
                <Alert>
                    <Info />
                    <AlertDescription>{aviso}</AlertDescription>
                </Alert>
            )}
        </div>
    );
}

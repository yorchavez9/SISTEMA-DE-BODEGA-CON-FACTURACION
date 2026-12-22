import { Head, router, useForm } from '@inertiajs/react';
import { IdCard } from 'lucide-react';
import { useState } from 'react';
import PasswordInput from '@/components/password-input';
import { Campo } from '@/components/shared/campo';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useModal } from '@/hooks/use-modal';
import { formatearFecha } from '@/lib/formato';
import { configuracion } from '@/routes';
import {
    probar as probarDocumentos,
    update as guardarDocumentos,
} from '@/routes/conexiones/documentos';

type Documentos = { token: string; verificada_at: string | null };

function FormularioToken({ onCerrar }: { onCerrar: () => void }) {
    const { data, setData, submit, processing, errors } = useForm({
        token: '',
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarDocumentos(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="token"
                etiqueta="Token"
                error={errors.token}
                ayuda="Lo obtienes al registrarte en dniruc.apisperu.com."
            >
                <PasswordInput
                    id="token"
                    value={data.token}
                    onChange={(e) => setData('token', e.target.value)}
                    autoComplete="off"
                    required
                />
            </Campo>
        </Formulario>
    );
}

type BotonProbarProps = {
    ruta: { url: string; method: 'post' };
    etiqueta: string;
    disabled: boolean;
};

function BotonProbar({ ruta, etiqueta, disabled }: BotonProbarProps) {
    const [probando, setProbando] = useState(false);

    return (
        <Button
            variant="outline"
            disabled={disabled || probando}
            onClick={() =>
                router.visit(ruta, {
                    preserveScroll: true,
                    onStart: () => setProbando(true),
                    onFinish: () => setProbando(false),
                })
            }
        >
            {probando && <Spinner />}
            {etiqueta}
        </Button>
    );
}

function Verificacion({ fecha }: { fecha: string | null }) {
    return (
        <span className="flex flex-wrap items-center gap-2">
            <Estado
                activo={fecha !== null}
                si="Verificada"
                no="Sin verificar"
            />
            {fecha && (
                <span className="text-sm text-muted-foreground">
                    {formatearFecha(fecha)}
                </span>
            )}
        </span>
    );
}

type Props = { documentos: Documentos | null; tieneRuc: boolean };

export default function Conexiones({ documentos, tieneRuc }: Props) {
    const token = useModal();

    return (
        <>
            <Head title="Conexiones" />
            <Grupo
                titulo="Consulta de DNI y RUC"
                descripcion={
                    <>
                        Con APIsPERU, al escribir un DNI o RUC se completan el
                        nombre y la dirección de clientes y proveedores.
                    </>
                }
            >
                <Filas>
                    <Fila
                        etiqueta="Token de APIsPERU"
                        descripcion="Lo obtienes al registrarte en dniruc.apisperu.com. Se guarda cifrado y no se vuelve a mostrar completo."
                    >
                        <div className="flex w-full items-center justify-between gap-3 sm:w-auto">
                            <span
                                className={
                                    documentos
                                        ? 'font-mono text-sm'
                                        : 'text-sm text-muted-foreground'
                                }
                            >
                                {documentos?.token ?? 'Sin configurar'}
                            </span>
                            <Button
                                variant={documentos ? 'outline' : 'default'}
                                onClick={() => token.abrir()}
                            >
                                {documentos ? 'Cambiar' : 'Agregar token'}
                            </Button>
                        </div>
                    </Fila>
                    {documentos && (
                        <Fila
                            etiqueta="Estado"
                            descripcion={
                                tieneRuc
                                    ? 'Prueba el token con el RUC de tu empresa. Cada prueba gasta una consulta de tu plan.'
                                    : 'Para probarlo se necesita el RUC de una empresa: regístralo primero en Empresas.'
                            }
                        >
                            <div className="flex w-full items-center justify-between gap-3 sm:w-auto">
                                <Verificacion
                                    fecha={documentos.verificada_at}
                                />
                                <BotonProbar
                                    ruta={probarDocumentos()}
                                    etiqueta="Probar"
                                    disabled={!tieneRuc}
                                />
                            </div>
                        </Fila>
                    )}
                </Filas>
            </Grupo>
            <Modal
                abierto={token.abierto}
                onCerrar={token.cerrar}
                icono={IdCard}
                titulo="Token de APIsPERU"
                descripcion="Se guarda cifrado"
            >
                <FormularioToken onCerrar={token.cerrar} />
            </Modal>
        </>
    );
}

Conexiones.layout = {
    breadcrumbs: [{ title: 'Configuración', href: configuracion() }],
};

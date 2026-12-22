import { Head, router, useForm } from '@inertiajs/react';
import { IdCard } from 'lucide-react';
import { useState } from 'react';
import PasswordInput from '@/components/password-input';
import { Campo } from '@/components/shared/campo';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useModal } from '@/hooks/use-modal';
import { formatearFecha } from '@/lib/formato';
import { index } from '@/routes/conexiones';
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
            <p className="text-sm text-muted-foreground">
                La API de facturación se conecta en cada empresa, desde
                Empresas.
            </p>
            {!tieneRuc && (
                <p className="panel p-4 text-sm">
                    Registra primero el RUC de una empresa: se necesita para
                    probar el token.
                </p>
            )}
            <Seccion
                titulo="Consulta de DNI y RUC (APIsPERU)"
                descripcion="Completará los datos de tus clientes. Cada prueba gasta una consulta de tu plan."
                acciones={
                    <>
                        <BotonProbar
                            ruta={probarDocumentos()}
                            etiqueta="Probar token"
                            disabled={!documentos || !tieneRuc}
                        />
                        <Button onClick={() => token.abrir()}>
                            {documentos ? 'Cambiar token' : 'Agregar token'}
                        </Button>
                    </>
                }
            >
                <Datos
                    filas={[
                        ['Token', documentos?.token],
                        [
                            'Estado',
                            <Verificacion
                                key="estado"
                                fecha={documentos?.verificada_at ?? null}
                            />,
                        ],
                    ]}
                />
            </Seccion>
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
    breadcrumbs: [{ title: 'Configuración', href: index() }],
};

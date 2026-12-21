import { Head, router, useForm } from '@inertiajs/react';
import { IdCard, PlugZap } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useModal } from '@/hooks/use-modal';
import { formatearFecha } from '@/lib/formato';
import { index } from '@/routes/conexiones';
import {
    probar as probarDocumentos,
    update as guardarDocumentos,
} from '@/routes/conexiones/documentos';
import {
    probar as probarFacturacion,
    update as guardarFacturacion,
} from '@/routes/conexiones/facturacion';

type Facturacion = {
    base_url: string;
    api_key: string;
    api_secret: string;
    entorno: string;
    entorno_nombre: string;
    verificada_at: string | null;
};

type Documentos = { token: string; verificada_at: string | null };

type FormularioFacturacionProps = {
    facturacion: Facturacion | null;
    entornos: Opcion[];
    onCerrar: () => void;
};

function FormularioFacturacion({
    facturacion,
    entornos,
    onCerrar,
}: FormularioFacturacionProps) {
    const { data, setData, submit, processing, errors } = useForm({
        base_url: facturacion?.base_url ?? '',
        api_key: '',
        api_secret: '',
        entorno: facturacion?.entorno ?? 'beta',
        confirmado: false,
    });
    const guardada =
        facturacion?.base_url === data.base_url ? facturacion : null;
    const pasaAProduccion =
        data.entorno === 'production' && facturacion?.entorno !== 'production';

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarFacturacion(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="base_url"
                etiqueta="Dirección de la API"
                error={errors.base_url}
                ayuda="Empieza con https:// y termina en /api/v1."
            >
                <Input
                    id="base_url"
                    type="url"
                    value={data.base_url}
                    onChange={(e) => setData('base_url', e.target.value)}
                    autoComplete="off"
                    required
                />
            </Campo>
            <Campo id="api_key" etiqueta="API key" error={errors.api_key}>
                <PasswordInput
                    id="api_key"
                    value={data.api_key}
                    onChange={(e) => setData('api_key', e.target.value)}
                    placeholder={guardada?.api_key}
                    autoComplete="off"
                    required={!guardada}
                />
            </Campo>
            <Campo
                id="api_secret"
                etiqueta="API secret"
                error={errors.api_secret}
                ayuda={
                    guardada
                        ? 'Deja la key y el secret vacíos para conservar los guardados.'
                        : undefined
                }
            >
                <PasswordInput
                    id="api_secret"
                    value={data.api_secret}
                    onChange={(e) => setData('api_secret', e.target.value)}
                    placeholder={guardada?.api_secret}
                    autoComplete="off"
                    required={!guardada}
                />
            </Campo>
            <Seleccion
                id="entorno"
                etiqueta="Entorno"
                valor={data.entorno}
                opciones={entornos}
                onCambiar={(entorno) => setData('entorno', entorno)}
                error={errors.entorno}
            />
            {pasaAProduccion && (
                <>
                    <Casilla
                        id="confirmado"
                        etiqueta="Quiero emitir comprobantes reales"
                        ayuda="En producción cada comprobante tiene validez ante SUNAT."
                        marcada={data.confirmado}
                        onCambiar={(valor) => setData('confirmado', valor)}
                    />
                    <InputError message={errors.confirmado} />
                </>
            )}
        </Formulario>
    );
}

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

type Props = {
    facturacion: Facturacion | null;
    documentos: Documentos | null;
    entornos: Opcion[];
    tieneRuc: boolean;
};

export default function Conexiones({
    facturacion,
    documentos,
    entornos,
    tieneRuc,
}: Props) {
    const api = useModal();
    const token = useModal();

    return (
        <>
            <Head title="Conexiones" />
            {!tieneRuc && (
                <p className="rounded-xl border p-4 text-sm">
                    Registra primero el RUC en la pestaña Empresa: se necesita
                    para probar las conexiones.
                </p>
            )}
            <Seccion
                titulo="API de facturación"
                descripcion="Envía tus comprobantes a SUNAT"
                acciones={
                    <>
                        <BotonProbar
                            ruta={probarFacturacion()}
                            etiqueta="Probar conexión"
                            disabled={!facturacion || !tieneRuc}
                        />
                        <Button onClick={() => api.abrir()}>
                            {facturacion ? 'Editar conexión' : 'Configurar API'}
                        </Button>
                    </>
                }
            >
                <Datos
                    filas={[
                        ['Dirección', facturacion?.base_url],
                        ['API key', facturacion?.api_key],
                        ['API secret', facturacion?.api_secret],
                        ['Entorno', facturacion?.entorno_nombre],
                        [
                            'Estado',
                            <Verificacion
                                key="estado"
                                fecha={facturacion?.verificada_at ?? null}
                            />,
                        ],
                    ]}
                />
            </Seccion>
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
                abierto={api.abierto}
                onCerrar={api.cerrar}
                icono={PlugZap}
                titulo="API de facturación"
                descripcion="Las credenciales se guardan cifradas"
            >
                <FormularioFacturacion
                    facturacion={facturacion}
                    entornos={entornos}
                    onCerrar={api.cerrar}
                />
            </Modal>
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

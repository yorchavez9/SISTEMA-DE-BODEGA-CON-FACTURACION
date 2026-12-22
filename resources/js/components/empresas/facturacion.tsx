import { Deferred, router, useForm } from '@inertiajs/react';
import {
    FileKey,
    KeyRound,
    MailCheck,
    PlugZap,
    RefreshCw,
    Rocket,
    ShieldCheck,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { useModal } from '@/hooks/use-modal';
import { formatearFecha } from '@/lib/formato';
import {
    certificado as subirCertificado,
    conexion as guardarConexion,
    probar,
    recuperar,
    regenerar,
    registrar,
    sunat as guardarSunat,
} from '@/routes/facturacion-empresa';
import { verificar } from '@/routes/facturacion-empresa/recuperar';
import type {
    Conexion,
    Cuenta,
    EstadoConexion,
    OpcionesEmpresa,
} from './tipos';

const PRODUCCION = 'production';

const estados: Record<
    EstadoConexion,
    {
        texto: string;
        variante: 'default' | 'secondary' | 'outline' | 'destructive';
    }
> = {
    sin_conexion: { texto: 'Sin conectar', variante: 'secondary' },
    sin_verificar: { texto: 'Sin verificar', variante: 'outline' },
    verificada: { texto: 'Verificada', variante: 'default' },
    pausada: { texto: 'Envíos pausados', variante: 'destructive' },
};

export function EstadoDeConexion({ estado }: { estado: EstadoConexion }) {
    return (
        <Badge variant={estados[estado].variante}>
            {estados[estado].texto}
        </Badge>
    );
}

type Base = { empresa: number; onCerrar: () => void };

function ConfirmarProduccion({
    visible,
    marcada,
    onCambiar,
    error,
}: {
    visible: boolean;
    marcada: boolean;
    onCambiar: (valor: boolean) => void;
    error?: string;
}) {
    if (!visible) {
        return null;
    }

    return (
        <>
            <Casilla
                id="confirmado"
                etiqueta="Quiero emitir comprobantes reales"
                ayuda="En producción cada comprobante tiene validez ante SUNAT."
                marcada={marcada}
                onCambiar={onCambiar}
            />
            <InputError message={error} />
        </>
    );
}

function FormularioConexion({
    empresa,
    conexion,
    opciones,
    onCerrar,
}: Base & { conexion: Conexion | null; opciones: OpcionesEmpresa }) {
    const { data, setData, submit, processing, errors } = useForm({
        base_url: conexion?.base_url ?? '',
        api_key: '',
        api_secret: '',
        entorno: conexion?.entorno ?? 'beta',
        confirmado: false,
    });
    const guardada = conexion?.base_url === data.base_url ? conexion : null;

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarConexion(empresa), {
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
                    placeholder={guardada?.api_key ?? undefined}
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
                    placeholder={guardada?.api_secret ?? undefined}
                    autoComplete="off"
                    required={!guardada}
                />
            </Campo>
            <Seleccion
                id="entorno"
                etiqueta="Entorno"
                valor={data.entorno}
                opciones={opciones.entornos}
                onCambiar={(entorno) => setData('entorno', entorno)}
                error={errors.entorno}
            />
            <ConfirmarProduccion
                visible={
                    data.entorno === PRODUCCION &&
                    conexion?.entorno !== PRODUCCION
                }
                marcada={data.confirmado}
                onCambiar={(valor) => setData('confirmado', valor)}
                error={errors.confirmado}
            />
        </Formulario>
    );
}

function CamposCertificado({
    archivo,
    contrasena,
    onArchivo,
    onContrasena,
    errores,
}: {
    archivo: File | null;
    contrasena: string;
    onArchivo: (archivo: File | null) => void;
    onContrasena: (valor: string) => void;
    errores: Partial<Record<string, string>>;
}) {
    const conClave = /\.(pfx|p12)$/i.test(archivo?.name ?? '');

    return (
        <div className="grid items-start gap-5 sm:grid-cols-2">
            <Campo
                id="certificado"
                etiqueta="Certificado digital"
                error={errores.certificado}
                ayuda=".pfx, .p12, .pem, .cer o .crt, hasta 100 KB."
            >
                <Input
                    id="certificado"
                    type="file"
                    accept=".pfx,.p12,.pem,.cer,.crt"
                    onChange={(e) => onArchivo(e.target.files?.[0] ?? null)}
                    required
                />
            </Campo>
            <Campo
                id="contrasena_certificado"
                etiqueta={
                    conClave
                        ? 'Contraseña del certificado'
                        : 'Contraseña (si tiene)'
                }
                error={errores.contrasena_certificado}
            >
                <PasswordInput
                    id="contrasena_certificado"
                    value={contrasena}
                    onChange={(e) => onContrasena(e.target.value)}
                    autoComplete="off"
                    required={conClave}
                />
            </Campo>
        </div>
    );
}

function FormularioRegistro({
    empresa,
    conexion,
    opciones,
    onCerrar,
}: Base & { conexion: Conexion | null; opciones: OpcionesEmpresa }) {
    const { data, setData, submit, processing, errors } = useForm<{
        base_url: string;
        entorno: string;
        plan: string;
        sol_user: string;
        sol_pass: string;
        client_id: string;
        client_secret: string;
        certificado: File | null;
        contrasena_certificado: string;
        confirmado: boolean;
    }>({
        base_url: conexion?.base_url ?? '',
        entorno: 'beta',
        plan: opciones.planes[0]?.valor ?? 'free',
        sol_user: '',
        sol_pass: '',
        client_id: '',
        client_secret: '',
        certificado: null,
        contrasena_certificado: '',
        confirmado: false,
    });

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.certificado}
            accion="Abrir cuenta"
            onGuardar={() =>
                submit(registrar(empresa), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Alert>
                <ShieldCheck />
                <AlertDescription>
                    La clave SOL y el certificado viajan directo a la API: aquí
                    no se guardan. La API devolverá las credenciales de la
                    cuenta y quedarán guardadas cifradas.
                </AlertDescription>
            </Alert>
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
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Seleccion
                    id="entorno"
                    etiqueta="Entorno"
                    valor={data.entorno}
                    opciones={opciones.entornos}
                    onCambiar={(entorno) => setData('entorno', entorno)}
                    error={errors.entorno}
                />
                <Seleccion
                    id="plan"
                    etiqueta="Plan"
                    valor={data.plan}
                    opciones={opciones.planes}
                    onCambiar={(plan) => setData('plan', plan)}
                    error={errors.plan}
                />
                <Campo
                    id="sol_user"
                    etiqueta="Usuario SOL"
                    error={errors.sol_user}
                >
                    <Input
                        id="sol_user"
                        value={data.sol_user}
                        onChange={(e) => setData('sol_user', e.target.value)}
                        maxLength={20}
                        autoComplete="off"
                        required
                    />
                </Campo>
                <Campo
                    id="sol_pass"
                    etiqueta="Clave SOL"
                    error={errors.sol_pass}
                >
                    <PasswordInput
                        id="sol_pass"
                        value={data.sol_pass}
                        onChange={(e) => setData('sol_pass', e.target.value)}
                        maxLength={50}
                        autoComplete="off"
                        required
                    />
                </Campo>
            </div>
            <CamposCertificado
                archivo={data.certificado}
                contrasena={data.contrasena_certificado}
                onArchivo={(archivo) => setData('certificado', archivo)}
                onContrasena={(valor) =>
                    setData('contrasena_certificado', valor)
                }
                errores={errors}
            />
            <details className="rounded-xl bg-muted/50 p-4 text-sm">
                <summary className="cursor-pointer font-medium focus-visible:foco">
                    API de SUNAT para guías (opcional)
                </summary>
                <div className="mt-4 grid items-start gap-5 sm:grid-cols-2">
                    <Campo
                        id="client_id"
                        etiqueta="Client ID"
                        error={errors.client_id}
                    >
                        <Input
                            id="client_id"
                            value={data.client_id}
                            onChange={(e) =>
                                setData('client_id', e.target.value)
                            }
                            maxLength={100}
                            autoComplete="off"
                        />
                    </Campo>
                    <Campo
                        id="client_secret"
                        etiqueta="Client secret"
                        error={errors.client_secret}
                    >
                        <PasswordInput
                            id="client_secret"
                            value={data.client_secret}
                            onChange={(e) =>
                                setData('client_secret', e.target.value)
                            }
                            maxLength={255}
                            autoComplete="off"
                        />
                    </Campo>
                </div>
            </details>
            <ConfirmarProduccion
                visible={data.entorno === PRODUCCION}
                marcada={data.confirmado}
                onCambiar={(valor) => setData('confirmado', valor)}
                error={errors.confirmado}
            />
        </Formulario>
    );
}

function FormularioCertificado({ empresa, onCerrar }: Base) {
    const { data, setData, submit, processing, errors } = useForm<{
        certificado: File | null;
        contrasena_certificado: string;
    }>({ certificado: null, contrasena_certificado: '' });

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.certificado}
            accion="Enviar certificado"
            onGuardar={() =>
                submit(subirCertificado(empresa), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <CamposCertificado
                archivo={data.certificado}
                contrasena={data.contrasena_certificado}
                onArchivo={(archivo) => setData('certificado', archivo)}
                onContrasena={(valor) =>
                    setData('contrasena_certificado', valor)
                }
                errores={errors}
            />
            <p className="text-sm text-muted-foreground">
                Reemplaza al que tiene la API. Hazlo antes de que venza el
                actual: sin certificado vigente SUNAT rechaza los comprobantes.
            </p>
        </Formulario>
    );
}

function FormularioSunat({
    empresa,
    cuenta,
    onCerrar,
}: Base & { cuenta: Cuenta | undefined }) {
    const { data, setData, submit, processing, errors } = useForm({
        sol_user: cuenta?.sol_user ?? '',
        sol_pass: '',
        client_id: cuenta?.client_id ?? '',
        client_secret: '',
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarSunat(empresa), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="sol_user"
                    etiqueta="Usuario SOL"
                    error={errors.sol_user}
                >
                    <Input
                        id="sol_user"
                        value={data.sol_user}
                        onChange={(e) => setData('sol_user', e.target.value)}
                        maxLength={20}
                        autoComplete="off"
                    />
                </Campo>
                <Campo
                    id="sol_pass"
                    etiqueta="Clave SOL"
                    error={errors.sol_pass}
                    ayuda={
                        cuenta?.tiene_sol_pass
                            ? 'Vacía conserva la que tiene la API.'
                            : undefined
                    }
                >
                    <PasswordInput
                        id="sol_pass"
                        value={data.sol_pass}
                        onChange={(e) => setData('sol_pass', e.target.value)}
                        maxLength={50}
                        autoComplete="off"
                    />
                </Campo>
                <Campo
                    id="client_id"
                    etiqueta="Client ID (guías)"
                    error={errors.client_id}
                >
                    <Input
                        id="client_id"
                        value={data.client_id}
                        onChange={(e) => setData('client_id', e.target.value)}
                        maxLength={100}
                        autoComplete="off"
                    />
                </Campo>
                <Campo
                    id="client_secret"
                    etiqueta="Client secret (guías)"
                    error={errors.client_secret}
                    ayuda={
                        cuenta?.tiene_client_secret
                            ? 'Vacío conserva el que tiene la API.'
                            : undefined
                    }
                >
                    <PasswordInput
                        id="client_secret"
                        value={data.client_secret}
                        onChange={(e) =>
                            setData('client_secret', e.target.value)
                        }
                        maxLength={255}
                        autoComplete="off"
                    />
                </Campo>
            </div>
        </Formulario>
    );
}

function FormularioRegenerar({ empresa, onCerrar }: Base) {
    const { data, setData, submit, processing, errors } = useForm({
        confirmado: false,
    });

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.confirmado}
            accion="Regenerar credenciales"
            onGuardar={() =>
                submit(regenerar(empresa), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Alert variant="destructive">
                <TriangleAlert />
                <AlertTitle>
                    Las credenciales actuales dejarán de servir
                </AlertTitle>
                <AlertDescription>
                    Las nuevas se guardan aquí en el acto. Si otro sistema usa
                    esta misma cuenta, dejará de poder emitir.
                </AlertDescription>
            </Alert>
            <Casilla
                id="confirmado"
                etiqueta="Entiendo y quiero regenerarlas"
                marcada={data.confirmado}
                onCambiar={(valor) => setData('confirmado', valor)}
            />
            <InputError message={errors.confirmado} />
        </Formulario>
    );
}

function FormularioRecuperar({
    empresa,
    conexion,
    onCerrar,
}: Base & { conexion: Conexion | null }) {
    const [enviado, setEnviado] = useState(false);
    const solicitud = useForm({ base_url: conexion?.base_url ?? '' });
    const { data, setData, submit, processing, errors } = useForm({
        base_url: conexion?.base_url ?? '',
        token: '',
    });

    return (
        <Formulario
            procesando={processing}
            incompleto={!enviado || data.token.length !== 64}
            accion="Recuperar credenciales"
            onGuardar={() =>
                submit(verificar(empresa), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <p className="text-sm text-muted-foreground">
                Sirve si se perdieron las credenciales. La API envía un código
                al correo registrado de la empresa y, con él, entrega
                credenciales nuevas. Las anteriores dejan de servir.
            </p>
            <Campo
                id="base_url_recuperar"
                etiqueta="Dirección de la API"
                error={solicitud.errors.base_url ?? errors.base_url}
            >
                <div className="flex gap-2">
                    <Input
                        id="base_url_recuperar"
                        type="url"
                        value={solicitud.data.base_url}
                        onChange={(e) => {
                            solicitud.setData('base_url', e.target.value);
                            setData('base_url', e.target.value);
                        }}
                        autoComplete="off"
                        required
                    />
                    <Button
                        type="button"
                        variant="outline"
                        disabled={
                            solicitud.processing || !solicitud.data.base_url
                        }
                        onClick={() =>
                            solicitud.submit(recuperar(empresa), {
                                preserveScroll: true,
                                onSuccess: () => setEnviado(true),
                            })
                        }
                    >
                        {solicitud.processing ? <Spinner /> : <MailCheck />}
                        {enviado ? 'Reenviar' : 'Enviar código'}
                    </Button>
                </div>
            </Campo>
            {enviado && (
                <Campo
                    id="token"
                    etiqueta="Código del correo"
                    error={errors.token}
                    ayuda="Tiene 64 caracteres. Cópialo completo."
                >
                    <Input
                        id="token"
                        value={data.token}
                        onChange={(e) =>
                            setData('token', e.target.value.trim())
                        }
                        maxLength={64}
                        autoComplete="one-time-code"
                        className="font-mono"
                        required
                    />
                </Campo>
            )}
        </Formulario>
    );
}

function BotonProbar({ empresa }: { empresa: number }) {
    const [probando, setProbando] = useState(false);

    return (
        <Button
            variant="outline"
            disabled={probando}
            onClick={() =>
                router.visit(probar(empresa), {
                    preserveScroll: true,
                    onStart: () => setProbando(true),
                    onFinish: () => setProbando(false),
                })
            }
        >
            {probando && <Spinner />}
            Probar conexión
        </Button>
    );
}

const si = (valor: boolean | undefined) =>
    valor === undefined ? '—' : valor ? 'Sí' : 'No';

function DatosCuenta({ cuenta }: { cuenta: Cuenta | undefined }) {
    if (!cuenta) {
        return null;
    }

    if (cuenta.error) {
        return (
            <Alert variant="destructive">
                <TriangleAlert />
                <AlertTitle>No se pudo leer la cuenta</AlertTitle>
                <AlertDescription>
                    <p>{cuenta.error}</p>
                    <Button
                        variant="outline"
                        size="sm"
                        className="mt-2"
                        onClick={() => router.reload({ only: ['cuenta'] })}
                    >
                        <RefreshCw /> Reintentar
                    </Button>
                </AlertDescription>
            </Alert>
        );
    }

    if (!cuenta.disponible) {
        return (
            <p className="panel p-4 text-sm text-muted-foreground">
                Cuando la conexión quede verificada verás aquí el plan, el
                certificado y las credenciales de SUNAT que tiene la API.
            </p>
        );
    }

    const limite = cuenta.max_documentos_mes
        ? `${cuenta.documentos_este_mes ?? 0} de ${cuenta.max_documentos_mes}`
        : `${cuenta.documentos_este_mes ?? 0} (sin límite)`;

    return (
        <Datos
            filas={[
                ['Plan', cuenta.plan],
                ['Comprobantes este mes', limite],
                ['Cuenta activa en la API', si(cuenta.activo)],
                ['Certificado digital', si(cuenta.tiene_certificado)],
                ['Usuario SOL', cuenta.sol_user],
                ['Clave SOL', cuenta.tiene_sol_pass ? 'Guardada' : 'Falta'],
                ['Client ID (guías)', cuenta.client_id],
                [
                    'Client secret (guías)',
                    cuenta.tiene_client_secret ? 'Guardado' : 'No',
                ],
            ]}
        />
    );
}

type Props = {
    empresa: number;
    conexion: Conexion | null;
    cuenta: Cuenta | undefined;
    opciones: OpcionesEmpresa;
    puedeConexion: boolean;
    completa: boolean;
};

export function PestanaFacturacion({
    empresa,
    conexion,
    cuenta,
    opciones,
    puedeConexion,
    completa,
}: Props) {
    const editar = useModal();
    const alta = useModal();
    const certificado = useModal();
    const sunat = useModal();
    const nuevas = useModal();
    const recuperacion = useModal();
    const verificada =
        conexion?.estado === 'verificada' || conexion?.estado === 'pausada';

    return (
        <>
            {!puedeConexion && (
                <p className="panel p-4 text-sm">
                    Para conectar la empresa o cambiar sus credenciales se
                    necesita el permiso de conexiones.
                </p>
            )}
            {puedeConexion && !conexion && (
                <section className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-3 panel p-5">
                        <Rocket
                            className="size-5 text-primary"
                            aria-hidden="true"
                        />
                        <h3 className="font-semibold">
                            Abrir su cuenta en la API
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            Con el certificado digital y la clave SOL. La API
                            entrega las credenciales y se guardan solas.
                        </p>
                        <Button
                            onClick={() => alta.abrir()}
                            disabled={!completa}
                        >
                            Abrir cuenta
                        </Button>
                        {!completa && (
                            <p className="text-sm text-muted-foreground">
                                Antes completa sus datos fiscales y elige su
                                régimen.
                            </p>
                        )}
                    </div>
                    <div className="space-y-3 panel p-5">
                        <PlugZap
                            className="size-5 text-primary"
                            aria-hidden="true"
                        />
                        <h3 className="font-semibold">Ya tiene una cuenta</h3>
                        <p className="text-sm text-muted-foreground">
                            Escribe la API key y el secret que te entregó la
                            API, o recupéralos por correo.
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                onClick={() => editar.abrir()}
                            >
                                Conectar
                            </Button>
                            <Button
                                variant="ghost"
                                onClick={() => recuperacion.abrir()}
                            >
                                Recuperar credenciales
                            </Button>
                        </div>
                    </div>
                </section>
            )}
            {conexion && (
                <Seccion
                    titulo="Conexión con la API de facturación"
                    descripcion="Por aquí salen sus comprobantes a SUNAT"
                    acciones={
                        puedeConexion && (
                            <>
                                <BotonProbar empresa={empresa} />
                                <Button onClick={() => editar.abrir()}>
                                    Editar conexión
                                </Button>
                            </>
                        )
                    }
                >
                    {conexion.estado === 'pausada' && (
                        <Alert variant="destructive">
                            <TriangleAlert />
                            <AlertTitle>La API rechazó el acceso</AlertTitle>
                            <AlertDescription>
                                {conexion.pausa_motivo} Revisa las credenciales
                                y vuelve a probar la conexión.
                            </AlertDescription>
                        </Alert>
                    )}
                    <Datos
                        filas={[
                            [
                                'Estado',
                                <EstadoDeConexion
                                    key="estado"
                                    estado={conexion.estado}
                                />,
                            ],
                            ['Entorno', conexion.entorno_nombre],
                            ['Dirección', conexion.base_url],
                            ['API key', conexion.api_key],
                            ['API secret', conexion.api_secret],
                            [
                                'Verificada',
                                conexion.verificada_at
                                    ? formatearFecha(conexion.verificada_at)
                                    : 'Nunca',
                            ],
                        ]}
                    />
                    {!verificada && puedeConexion && (
                        <p className="text-sm text-muted-foreground">
                            ¿Aún no tiene cuenta en la API?{' '}
                            <button
                                type="button"
                                className="font-medium text-primary-texto underline-offset-4 hover:underline focus-visible:foco"
                                onClick={() => alta.abrir()}
                                disabled={!completa}
                            >
                                Ábrela con su certificado
                            </button>
                        </p>
                    )}
                </Seccion>
            )}
            {conexion && (
                <Seccion
                    titulo="Cuenta en la API"
                    descripcion="Lo que la API tiene guardado, consultado ahora"
                    acciones={
                        puedeConexion &&
                        verificada && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => certificado.abrir()}
                                >
                                    <FileKey /> Certificado
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => sunat.abrir()}
                                >
                                    <KeyRound /> Clave SOL
                                </Button>
                            </>
                        )
                    }
                >
                    <Deferred
                        data="cuenta"
                        fallback={
                            <div
                                className="grid gap-4 panel p-5 sm:grid-cols-3"
                                aria-busy="true"
                            >
                                {Array.from({ length: 6 }, (_, indice) => (
                                    <Skeleton key={indice} className="h-10" />
                                ))}
                                <span className="sr-only">
                                    Consultando la API…
                                </span>
                            </div>
                        }
                    >
                        <DatosCuenta cuenta={cuenta} />
                    </Deferred>
                </Seccion>
            )}
            {conexion && puedeConexion && (
                <Seccion
                    titulo="Credenciales de la API"
                    descripcion="Úsalas si se filtraron o se perdieron"
                >
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            onClick={() => nuevas.abrir()}
                            disabled={!verificada}
                        >
                            <RefreshCw /> Regenerar
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => recuperacion.abrir()}
                        >
                            <MailCheck /> Recuperar por correo
                        </Button>
                    </div>
                </Seccion>
            )}
            <Modal
                abierto={editar.abierto}
                onCerrar={editar.cerrar}
                icono={PlugZap}
                titulo="Conexión con la API"
                descripcion="Las credenciales se guardan cifradas"
            >
                <FormularioConexion
                    empresa={empresa}
                    conexion={conexion}
                    opciones={opciones}
                    onCerrar={editar.cerrar}
                />
            </Modal>
            <Modal
                abierto={alta.abierto}
                onCerrar={alta.cerrar}
                icono={Rocket}
                titulo="Abrir cuenta en la API"
                descripcion="Se registra con el RUC y los datos de esta empresa"
                amplio
            >
                <FormularioRegistro
                    empresa={empresa}
                    conexion={conexion}
                    opciones={opciones}
                    onCerrar={alta.cerrar}
                />
            </Modal>
            <Modal
                abierto={certificado.abierto}
                onCerrar={certificado.cerrar}
                icono={FileKey}
                titulo="Certificado digital"
                descripcion="Va directo a la API: aquí no se guarda"
            >
                <FormularioCertificado
                    empresa={empresa}
                    onCerrar={certificado.cerrar}
                />
            </Modal>
            <Modal
                abierto={sunat.abierto}
                onCerrar={sunat.cerrar}
                icono={KeyRound}
                titulo="Credenciales de SUNAT"
                descripcion="Solo viaja lo que escribas"
            >
                <FormularioSunat
                    empresa={empresa}
                    cuenta={cuenta}
                    onCerrar={sunat.cerrar}
                />
            </Modal>
            <Modal
                abierto={nuevas.abierto}
                onCerrar={nuevas.cerrar}
                icono={RefreshCw}
                titulo="Regenerar credenciales"
                descripcion="La API emite unas nuevas"
            >
                <FormularioRegenerar
                    empresa={empresa}
                    onCerrar={nuevas.cerrar}
                />
            </Modal>
            <Modal
                abierto={recuperacion.abierto}
                onCerrar={recuperacion.cerrar}
                icono={MailCheck}
                titulo="Recuperar credenciales"
                descripcion="Con un código enviado al correo de la empresa"
            >
                <FormularioRecuperar
                    empresa={empresa}
                    conexion={conexion}
                    onCerrar={recuperacion.cerrar}
                />
            </Modal>
        </>
    );
}

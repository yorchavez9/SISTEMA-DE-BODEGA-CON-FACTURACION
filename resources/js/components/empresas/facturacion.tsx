import { Deferred, router, useForm } from '@inertiajs/react';
import {
    Building2,
    ChevronRight,
    FileKey,
    KeyRound,
    MailCheck,
    PlugZap,
    RefreshCw,
    Rocket,
    ShieldCheck,
    TriangleAlert,
    Unplug,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { FormularioReemplazo } from '@/components/empresas/formulario-empresa';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { useModal } from '@/hooks/use-modal';
import { formatearFecha } from '@/lib/formato';
import { cn } from '@/lib/utils';
import {
    certificado as subirCertificado,
    conexion as guardarConexion,
    desconectar,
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
    desconectada: { texto: 'Desconectada', variante: 'secondary' },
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
    // Una desconectada ya no tiene credenciales que conservar.
    const guardada =
        conexion?.estado !== 'desconectada' &&
        conexion?.base_url === data.base_url
            ? conexion
            : null;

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

function FormularioDesconectar({
    empresa,
    nombre,
    onCerrar,
}: Base & { nombre: string }) {
    const { data, setData, submit, processing, errors } = useForm({
        confirmado: false,
    });

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.confirmado}
            accion="Desconectar"
            onGuardar={() =>
                submit(desconectar(empresa), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Alert variant="destructive">
                <TriangleAlert />
                <AlertTitle>{nombre} dejará de emitir ante SUNAT</AlertTitle>
                <AlertDescription>
                    Se borran de aquí sus credenciales de la API. Sus ventas,
                    comprobantes y reportes se conservan, y su cuenta sigue en
                    la API: puedes volver a conectarla con sus credenciales o
                    recuperarlas por correo.
                </AlertDescription>
            </Alert>
            <Casilla
                id="confirmado_desconectar"
                etiqueta="Entiendo y quiero desconectarla"
                marcada={data.confirmado}
                onCambiar={(valor) => setData('confirmado', valor)}
            />
            <InputError message={errors.confirmado} />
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

/** Un dato de solo lectura, con la misma disposición que los ajustes. */
function Dato({
    etiqueta,
    descripcion,
    children,
}: {
    etiqueta: string;
    descripcion?: string;
    children: ReactNode;
}) {
    return (
        <Fila etiqueta={etiqueta} descripcion={descripcion}>
            <div className="max-w-full text-sm break-words sm:text-right">
                {children ?? <span className="text-muted-foreground">—</span>}
            </div>
        </Fila>
    );
}

function Cargando() {
    return (
        <div className="space-y-4 panel p-5" aria-busy="true">
            {Array.from({ length: 4 }, (_, indice) => (
                <Skeleton key={indice} className="h-8" />
            ))}
            <span className="sr-only">Consultando la API…</span>
        </div>
    );
}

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
            <p className="panel p-5 text-sm text-muted-foreground">
                Cuando la conexión quede verificada verás aquí el plan, el
                certificado y las credenciales de SUNAT que tiene la API.
            </p>
        );
    }

    const usados = cuenta.documentos_este_mes ?? 0;
    const tope = cuenta.max_documentos_mes ?? null;

    return (
        <Filas>
            <Dato etiqueta="Plan">{cuenta.plan}</Dato>
            <Dato
                etiqueta="Comprobantes este mes"
                descripcion={
                    tope
                        ? 'Al llegar al límite, la API deja de emitir hasta el mes siguiente.'
                        : undefined
                }
            >
                <span className="tabular-nums">
                    {tope ? `${usados} de ${tope}` : `${usados} (sin límite)`}
                </span>
                {tope ? (
                    <span
                        className="mt-2 block h-1.5 w-full overflow-hidden rounded-full bg-muted sm:w-40"
                        role="meter"
                        aria-label="Comprobantes usados este mes"
                        aria-valuemin={0}
                        aria-valuemax={tope}
                        aria-valuenow={usados}
                    >
                        <span
                            className={cn(
                                'block h-full rounded-full transition-[width] duration-500',
                                usados / tope >= 0.9
                                    ? 'bg-destructive'
                                    : 'bg-primary',
                            )}
                            style={{
                                width: `${Math.min(100, (usados / tope) * 100)}%`,
                            }}
                        />
                    </span>
                ) : null}
            </Dato>
            <Dato etiqueta="Cuenta activa en la API">{si(cuenta.activo)}</Dato>
            <Dato
                etiqueta="Certificado digital"
                descripcion="Sin uno vigente, SUNAT rechaza los comprobantes."
            >
                {cuenta.tiene_certificado ? (
                    'Cargado'
                ) : (
                    <span className="text-destructive">Falta</span>
                )}
            </Dato>
            <Dato etiqueta="Usuario SOL">{cuenta.sol_user}</Dato>
            <Dato etiqueta="Clave SOL">
                {cuenta.tiene_sol_pass ? 'Guardada' : 'Falta'}
            </Dato>
            <Dato
                etiqueta="Guías de remisión"
                descripcion="Credenciales de la API de SUNAT para guías (opcional)."
            >
                {cuenta.client_id
                    ? `${cuenta.client_id} · secret ${cuenta.tiene_client_secret ? 'guardado' : 'sin guardar'}`
                    : 'Sin configurar'}
            </Dato>
        </Filas>
    );
}

type Props = {
    empresa: number;
    nombre: string;
    conexion: Conexion | null;
    /** Con una sola empresa y ya sin cuenta: se puede empezar con otra. */
    reemplazable: boolean;
    cuenta: Cuenta | undefined;
    opciones: OpcionesEmpresa;
    puedeConexion: boolean;
    completa: boolean;
};

export function PestanaFacturacion({
    empresa,
    nombre,
    conexion: guardada,
    reemplazable,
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
    const baja = useModal();
    const otra = useModal();
    const desconectada = guardada?.estado === 'desconectada';
    // Desconectada se muestra como sin conexión: hay que conectarla de nuevo.
    const conexion = desconectada ? null : guardada;
    const verificada =
        conexion?.estado === 'verificada' || conexion?.estado === 'pausada';

    return (
        <>
            {!puedeConexion && (
                <Alert>
                    <ShieldCheck />
                    <AlertDescription>
                        Para conectar la empresa o cambiar sus credenciales se
                        necesita el permiso de conexiones.
                    </AlertDescription>
                </Alert>
            )}
            {desconectada && (
                <Alert>
                    <Unplug />
                    <AlertTitle>Desconectada de la API</AlertTitle>
                    <AlertDescription>
                        No emite ante SUNAT. Sus ventas y comprobantes siguen
                        aquí. Para volver a emitir, conéctala con sus
                        credenciales o recupéralas por correo.
                    </AlertDescription>
                </Alert>
            )}
            {puedeConexion && !conexion && (
                <Grupo
                    titulo="Conectar con la API de facturación"
                    descripcion="Por ahí salen sus comprobantes a SUNAT. Elige cómo empezar."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="flex flex-col gap-3 panel p-5">
                            <span className="flex size-9 items-center justify-center rounded-lg bg-muted text-primary">
                                <Rocket
                                    className="size-4.5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="space-y-1">
                                <h4 className="font-medium">Abrir su cuenta</h4>
                                <p className="text-sm text-muted-foreground">
                                    Con el certificado digital y la clave SOL.
                                    La API entrega las credenciales y se guardan
                                    solas.
                                </p>
                            </div>
                            <div className="mt-auto space-y-2 pt-1">
                                <Button
                                    onClick={() => alta.abrir()}
                                    disabled={!completa}
                                >
                                    Abrir cuenta
                                </Button>
                                {!completa && (
                                    <p className="text-sm text-muted-foreground">
                                        Antes completa sus datos fiscales y
                                        elige su régimen.
                                    </p>
                                )}
                            </div>
                        </div>
                        <div className="flex flex-col gap-3 panel p-5">
                            <span className="flex size-9 items-center justify-center rounded-lg bg-muted text-primary">
                                <PlugZap
                                    className="size-4.5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="space-y-1">
                                <h4 className="font-medium">
                                    Ya tiene una cuenta
                                </h4>
                                <p className="text-sm text-muted-foreground">
                                    Escribe la API key y el secret que te
                                    entregó la API, o recupéralos por correo.
                                </p>
                            </div>
                            <div className="mt-auto flex flex-wrap gap-2 pt-1">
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
                    </div>
                </Grupo>
            )}
            {conexion && (
                <Grupo
                    titulo="Conexión con la API"
                    descripcion="Por aquí salen sus comprobantes a SUNAT."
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
                    <Filas>
                        <Dato
                            etiqueta="Estado"
                            descripcion={
                                conexion.verificada_at
                                    ? `Verificada el ${formatearFecha(conexion.verificada_at)}.`
                                    : 'Aún no se verificó: pulsa «Probar conexión».'
                            }
                        >
                            <EstadoDeConexion estado={conexion.estado} />
                        </Dato>
                        <Dato
                            etiqueta="Entorno"
                            descripcion={
                                conexion.entorno === PRODUCCION
                                    ? 'Cada comprobante tiene validez ante SUNAT.'
                                    : 'De prueba: los comprobantes no tienen validez.'
                            }
                        >
                            {conexion.entorno_nombre}
                        </Dato>
                        <Dato etiqueta="Dirección de la API">
                            <span className="font-mono text-xs break-all">
                                {conexion.base_url}
                            </span>
                        </Dato>
                        <Dato
                            etiqueta="Credenciales"
                            descripcion="Se guardan cifradas y nunca se muestran completas."
                        >
                            <span className="block font-mono text-xs">
                                {conexion.api_key ?? '—'}
                            </span>
                            <span className="block font-mono text-xs">
                                {conexion.api_secret ?? '—'}
                            </span>
                        </Dato>
                    </Filas>
                    {!verificada && puedeConexion && (
                        <p className="text-sm text-muted-foreground">
                            ¿Aún no tiene cuenta en la API?{' '}
                            <button
                                type="button"
                                className="font-medium text-primary-texto underline-offset-4 hover:underline focus-visible:foco disabled:opacity-50"
                                onClick={() => alta.abrir()}
                                disabled={!completa}
                            >
                                Ábrela con su certificado
                            </button>
                        </p>
                    )}
                </Grupo>
            )}
            {conexion && (
                <Grupo
                    titulo="Cuenta en la API"
                    descripcion="Lo que la API tiene guardado, consultado ahora."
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
                    <Deferred data="cuenta" fallback={<Cargando />}>
                        <DatosCuenta cuenta={cuenta} />
                    </Deferred>
                </Grupo>
            )}
            {conexion && puedeConexion && (
                <Collapsible className="group/avanzado space-y-3">
                    <CollapsibleTrigger className="flex items-center gap-2 rounded-md text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:foco">
                        <ChevronRight
                            className="size-4 transition-transform duration-200 group-data-[state=open]/avanzado:rotate-90"
                            aria-hidden="true"
                        />
                        Avanzado: credenciales de la API
                    </CollapsibleTrigger>
                    <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0">
                        <Filas>
                            <Fila
                                etiqueta="Regenerar credenciales"
                                descripcion="Si se filtraron. Las actuales dejan de servir y las nuevas se guardan aquí en el acto."
                            >
                                <Button
                                    variant="outline"
                                    onClick={() => nuevas.abrir()}
                                    disabled={!verificada}
                                >
                                    <RefreshCw /> Regenerar
                                </Button>
                            </Fila>
                            <Fila
                                etiqueta="Recuperar por correo"
                                descripcion="Si se perdieron. La API envía un código al correo de la empresa y entrega credenciales nuevas."
                            >
                                <Button
                                    variant="outline"
                                    onClick={() => recuperacion.abrir()}
                                >
                                    <MailCheck /> Recuperar
                                </Button>
                            </Fila>
                        </Filas>
                    </CollapsibleContent>
                </Collapsible>
            )}
            {conexion && puedeConexion && (
                <Grupo
                    titulo="Desconectar de la API"
                    descripcion="Para dejar de emitir con esta cuenta, por ejemplo al cambiar de empresa. No borra nada."
                >
                    <Filas>
                        <Fila
                            etiqueta="Desconectar"
                            descripcion="Se borran de aquí sus credenciales. Antes deben terminar los comprobantes pendientes."
                        >
                            <Button
                                variant="outline"
                                className="text-destructive-foreground"
                                onClick={() => baja.abrir()}
                            >
                                <Unplug /> Desconectar
                            </Button>
                        </Fila>
                    </Filas>
                </Grupo>
            )}
            {reemplazable && (
                <Grupo
                    titulo="Empezar con otra empresa"
                    descripcion="Registra un nuevo RUC desde cero. Esta empresa queda desactivada con sus sucursales y su historia se conserva."
                >
                    <Filas>
                        <Fila
                            etiqueta="Nueva empresa"
                            descripcion="Con su sucursal principal. Antes cierra las cajas abiertas."
                        >
                            <Button onClick={() => otra.abrir()}>
                                <Building2 /> Empezar con otra
                            </Button>
                        </Fila>
                    </Filas>
                </Grupo>
            )}
            <Modal
                abierto={baja.abierto}
                onCerrar={baja.cerrar}
                icono={Unplug}
                titulo="Desconectar de la API"
                descripcion={nombre}
            >
                <FormularioDesconectar
                    empresa={empresa}
                    nombre={nombre}
                    onCerrar={baja.cerrar}
                />
            </Modal>
            <Modal
                abierto={otra.abierto}
                onCerrar={otra.cerrar}
                icono={Building2}
                titulo="Empezar con otra empresa"
                descripcion={`${nombre} quedará desactivada`}
                amplio
            >
                <FormularioReemplazo nombre={nombre} onCerrar={otra.cerrar} />
            </Modal>
            <Modal
                abierto={editar.abierto}
                onCerrar={editar.cerrar}
                icono={PlugZap}
                titulo="Conexión con la API"
                descripcion="Las credenciales se guardan cifradas"
            >
                <FormularioConexion
                    empresa={empresa}
                    conexion={guardada}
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
                    conexion={guardada}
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
                    conexion={guardada}
                    onCerrar={recuperacion.cerrar}
                />
            </Modal>
        </>
    );
}

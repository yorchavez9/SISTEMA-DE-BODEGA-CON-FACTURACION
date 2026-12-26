import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    ChevronRight,
    CloudDownload,
    Hash,
    ImagePlus,
    Info,
    Landmark,
    PlugZap,
    Power,
    Receipt,
    Store,
    Trash2,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { PendientesDePestana } from '@/components/ajustes/cambios-pendientes';
import { FormularioAjustes } from '@/components/ajustes/formulario-ajustes';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import {
    EstadoDeConexion,
    PestanaFacturacion,
} from '@/components/empresas/facturacion';
import {
    CamposEmpresa,
    valoresEmpresa,
} from '@/components/empresas/formulario-empresa';
import type { ValoresEmpresa } from '@/components/empresas/formulario-empresa';
import { PestanaImpresos } from '@/components/empresas/impresos';
import { PestanaSeries } from '@/components/empresas/series';
import type {
    Boletas,
    Conexion,
    Cuenta,
    DatosEmpresa,
    OpcionesEmpresa,
    Serie,
    SucursalDeEmpresa,
    Tributacion,
} from '@/components/empresas/tipos';
import { PestanaTributacion } from '@/components/empresas/tributacion';
import { Campo } from '@/components/shared/campo';
import { Confirmar } from '@/components/shared/confirmar';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { cn } from '@/lib/utils';
import { configuracion } from '@/routes';
import {
    destroy,
    estado,
    index,
    logo as guardarLogo,
    update,
} from '@/routes/configuracion/empresas';
import { index as sucursalesIndex } from '@/routes/configuracion/sucursales';
import { importar } from '@/routes/facturacion-empresa';

const pestanas = [
    { clave: 'datos', titulo: 'Datos', icono: Building2 },
    { clave: 'facturacion', titulo: 'Facturación electrónica', icono: PlugZap },
    { clave: 'tributacion', titulo: 'Régimen y boletas', icono: Landmark },
    { clave: 'series', titulo: 'Series', icono: Hash },
    { clave: 'impresos', titulo: 'Datos impresos', icono: Receipt },
] as const;

type ClavePestana = (typeof pestanas)[number]['clave'];

/** La pestaña vive en la dirección: al recargar o compartir se conserva. */
function usePestana(): [ClavePestana, (clave: ClavePestana) => void] {
    const [actual, setActual] = useState<ClavePestana>(() => {
        const pedida = new URLSearchParams(window.location.search).get(
            'seccion',
        );

        return pestanas.find(({ clave }) => clave === pedida)?.clave ?? 'datos';
    });

    return [
        actual,
        (clave) => {
            const url = new URL(window.location.href);
            url.searchParams.set('seccion', clave);
            window.history.replaceState(window.history.state, '', url);
            setActual(clave);
        },
    ];
}

function FormularioLogo({
    empresa,
    onCerrar,
}: {
    empresa: number;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm<{
        logo: File | null;
    }>({ logo: null });

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.logo}
            accion="Subir logo"
            onGuardar={() =>
                submit(guardarLogo(empresa), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="logo"
                etiqueta="Imagen"
                error={errors.logo}
                ayuda="PNG, JPG o WEBP de hasta 10 MB: se optimiza al subirlo. Si la empresa ya está conectada, también se envía a la API para sus PDF."
            >
                <Input
                    id="logo"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    onChange={(e) =>
                        setData('logo', e.target.files?.[0] ?? null)
                    }
                    required
                />
            </Campo>
        </Formulario>
    );
}

/** Trae de la API (GET /empresa) los datos fiscales de la cuenta conectada. */
function TraerDeApi({
    empresa,
    reemplaza,
}: {
    empresa: number;
    reemplaza: boolean;
}) {
    const [trayendo, setTrayendo] = useState(false);
    const traer = () =>
        router.post(
            importar(empresa),
            {},
            {
                preserveScroll: true,
                onStart: () => setTrayendo(true),
                onFinish: () => setTrayendo(false),
            },
        );
    const boton = (
        <Button
            variant="outline"
            disabled={trayendo}
            onClick={reemplaza ? undefined : traer}
        >
            <CloudDownload />
            {trayendo ? 'Trayendo…' : 'Traer de la API'}
        </Button>
    );

    return reemplaza ? (
        <Confirmar
            titulo="¿Traer los datos de la API?"
            detalle="Los datos fiscales de aquí se reemplazan por los que tiene la API para este RUC. El teléfono y el correo se conservan."
            accion="Traer datos"
            onConfirmar={traer}
        >
            {boton}
        </Confirmar>
    ) : (
        boton
    );
}

/** Los datos fiscales y de contacto, editables en la misma pestaña. */
function DatosFiscales({
    empresa,
    conectada,
}: {
    empresa: DatosEmpresa;
    conectada: boolean;
}) {
    const formulario = useForm<ValoresEmpresa>(valoresEmpresa(empresa));

    return (
        <FormularioAjustes
            titulo="los datos de la empresa"
            formulario={formulario}
            ruta={update(empresa.id)}
        >
            <div className="panel p-5 sm:p-6">
                <CamposEmpresa
                    datos={formulario.data}
                    onCambiar={(clave, valor) =>
                        formulario.setData(clave, valor)
                    }
                    errores={formulario.errors}
                    rucFijo={empresa.ruc_fijo}
                    avisoRuc={
                        empresa.emitio && !empresa.ruc_fijo
                            ? 'Solo emitió en pruebas: puedes cambiarlo. Se desconectará de la API y luego abrirás la cuenta del nuevo RUC.'
                            : undefined
                    }
                />
            </div>
            {conectada && (
                <p className="px-1 text-sm text-muted-foreground">
                    Al guardar, los datos fiscales también se actualizan en la
                    API de facturación.
                </p>
            )}
        </FormularioAjustes>
    );
}

function PestanaDatos({
    empresa,
    sucursales,
    conexion,
    puedeConexion,
    onIrAFacturacion,
}: {
    empresa: DatosEmpresa;
    sucursales: SucursalDeEmpresa[];
    conexion: Conexion | null;
    puedeConexion: boolean;
    onIrAFacturacion: () => void;
}) {
    const imagen = useModal();
    const vacia = !empresa.ruc && !empresa.razon_social;

    return (
        <>
            {vacia && (
                <Alert>
                    <Info />
                    <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <span>
                            {conexion && puedeConexion
                                ? 'Esta empresa aún no tiene datos. Tráelos de su cuenta en la API, o escríbelos abajo.'
                                : puedeConexion
                                  ? 'Esta empresa aún no tiene datos. Escríbelos abajo, o conéctala a la API y tráelos desde allí.'
                                  : 'Esta empresa aún no tiene datos. Escríbelos abajo.'}
                        </span>
                        {!conexion && puedeConexion && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={onIrAFacturacion}
                            >
                                Conectar a la API
                            </Button>
                        )}
                    </AlertDescription>
                </Alert>
            )}
            <Grupo
                titulo="Datos fiscales y de contacto"
                descripcion="Escríbelos como figuran en su ficha RUC: salen en cada comprobante."
                acciones={
                    conexion &&
                    puedeConexion && (
                        <TraerDeApi empresa={empresa.id} reemplaza={!vacia} />
                    )
                }
            >
                <DatosFiscales
                    key={JSON.stringify(valoresEmpresa(empresa))}
                    empresa={empresa}
                    conectada={conexion?.estado === 'verificada'}
                />
            </Grupo>
            <Grupo
                titulo="Logo"
                descripcion="Se imprime en los tickets de sus sucursales."
            >
                <Filas>
                    <Fila
                        etiqueta="Logo de los tickets"
                        descripcion="PNG, JPG o WEBP de hasta 10 MB. Si está conectada, también sale en sus PDF."
                    >
                        <div className="flex w-full items-center gap-3 sm:w-auto">
                            <span className="mr-auto flex h-14 w-24 items-center justify-center rounded-lg bg-white p-1.5 sm:mr-0">
                                {empresa.logo ? (
                                    <img
                                        src={empresa.logo}
                                        alt={`Logo de ${empresa.nombre}`}
                                        className="max-h-full max-w-full object-contain"
                                    />
                                ) : (
                                    <Store
                                        className="size-6 text-neutral-400"
                                        aria-label="Sin logo"
                                    />
                                )}
                            </span>
                            <Button
                                variant="outline"
                                onClick={() => imagen.abrir()}
                            >
                                <ImagePlus />
                                {empresa.logo ? 'Cambiar' : 'Subir logo'}
                            </Button>
                        </div>
                    </Fila>
                </Filas>
            </Grupo>
            <Grupo
                titulo="Sucursales"
                descripcion="Sus locales: emiten con este RUC."
                acciones={
                    <Button variant="outline" asChild>
                        <Link
                            href={sucursalesIndex({
                                query: { empresa: empresa.id },
                            })}
                        >
                            Gestionar sucursales <ChevronRight />
                        </Link>
                    </Button>
                }
            >
                {sucursales.length === 0 ? (
                    <p className="panel p-5 text-sm text-muted-foreground">
                        Aún no tiene sucursales. Sin una no puede vender ni
                        emitir.
                    </p>
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {sucursales.map((sucursal) => (
                            <li
                                key={sucursal.id}
                                className="flex items-center justify-between gap-3 panel p-4"
                            >
                                <span className="min-w-0">
                                    <span className="block truncate font-medium">
                                        {sucursal.nombre}
                                    </span>
                                    <span className="text-sm text-muted-foreground tabular-nums">
                                        Local {sucursal.cod_local}
                                    </span>
                                </span>
                                <Estado
                                    activo={sucursal.activa}
                                    si="Activa"
                                    no="Inactiva"
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </Grupo>
            <Modal
                abierto={imagen.abierto}
                onCerrar={imagen.cerrar}
                icono={ImagePlus}
                titulo="Logo"
                descripcion="Reemplaza al actual"
            >
                <FormularioLogo empresa={empresa.id} onCerrar={imagen.cerrar} />
            </Modal>
        </>
    );
}

type Props = {
    empresa: DatosEmpresa;
    tributacion: Tributacion;
    boletas: Boletas;
    cuenta_detracciones: string | null;
    conexion: Conexion | null;
    cuenta?: Cuenta;
    sucursales: SucursalDeEmpresa[];
    series: Serie[];
    puedeConexion: boolean;
    opciones: OpcionesEmpresa;
    reemplazable: boolean;
};

export default function PaginaEmpresa({
    empresa,
    tributacion,
    boletas,
    cuenta_detracciones,
    conexion,
    cuenta,
    sucursales,
    series,
    puedeConexion,
    opciones,
    reemplazable,
}: Props) {
    const { multiempresa } = usePage().props;
    const [pestana, setPestana] = usePestana();
    const [sinGuardar, setSinGuardar] = useState<
        Partial<Record<ClavePestana, boolean>>
    >({});
    const conectada =
        conexion?.estado === 'verificada' || conexion?.estado === 'pausada';
    const completa = Boolean(
        empresa.ruc &&
        empresa.razon_social &&
        empresa.direccion &&
        empresa.ubigeo &&
        tributacion.regimen,
    );
    const eliminable =
        sucursales.length === 0 && series.length === 0 && !empresa.emitio;

    const contenido: Record<ClavePestana, ReactNode> = {
        datos: (
            <PestanaDatos
                empresa={empresa}
                sucursales={sucursales}
                conexion={conexion?.estado === 'desconectada' ? null : conexion}
                puedeConexion={puedeConexion}
                onIrAFacturacion={() => setPestana('facturacion')}
            />
        ),
        facturacion: (
            <PestanaFacturacion
                empresa={empresa.id}
                nombre={empresa.nombre}
                conexion={conexion}
                reemplazable={reemplazable}
                cuenta={cuenta}
                opciones={opciones}
                puedeConexion={puedeConexion}
                completa={completa}
            />
        ),
        tributacion: (
            <PestanaTributacion
                empresa={empresa.id}
                tributacion={tributacion}
                boletas={boletas}
                cuentaDetracciones={cuenta_detracciones}
                opciones={opciones}
                conectada={conectada}
            />
        ),
        series: (
            <PestanaSeries
                empresa={empresa.id}
                series={series}
                sucursales={sucursales}
                opciones={opciones}
                entorno={conexion?.entorno ?? 'beta'}
                conectada={conectada}
            />
        ),
        impresos: (
            <PestanaImpresos
                empresa={empresa.id}
                cuenta={cuenta}
                puedeConexion={puedeConexion}
                conectada={conectada}
            />
        ),
    };

    return (
        <>
            <Head title={empresa.nombre} />
            <div className="space-y-6">
                {multiempresa && (
                    <Link
                        href={index()}
                        className="inline-flex items-center gap-1.5 rounded-md text-sm text-muted-foreground transition-colors hover:text-foreground focus-visible:foco"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />{' '}
                        Todas las empresas
                    </Link>
                )}
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex min-w-0 items-center gap-4">
                        <span className="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white p-1.5">
                            {empresa.logo ? (
                                <img
                                    src={empresa.logo}
                                    alt=""
                                    className="max-h-full max-w-full object-contain"
                                />
                            ) : (
                                <Building2
                                    className="size-6 text-neutral-400"
                                    aria-hidden="true"
                                />
                            )}
                        </span>
                        <div className="min-w-0 space-y-1">
                            <h2 className="truncate text-lg font-semibold tracking-tight">
                                {empresa.nombre}
                            </h2>
                            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                <span className="tabular-nums">
                                    {empresa.ruc
                                        ? `RUC ${empresa.ruc}`
                                        : 'Sin RUC'}
                                </span>
                                <Estado
                                    activo={empresa.activa}
                                    si="Activa"
                                    no="Inactiva"
                                />
                                <EstadoDeConexion
                                    estado={conexion?.estado ?? 'sin_conexion'}
                                />
                            </div>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {/* La única empresa no se desactiva: nadie podría vender. */}
                        {(multiempresa || !empresa.activa) && (
                            <Confirmar
                                titulo={
                                    empresa.activa
                                        ? `¿Desactivar ${empresa.nombre}?`
                                        : `¿Activar ${empresa.nombre}?`
                                }
                                detalle={
                                    empresa.activa
                                        ? 'Sus sucursales también se desactivan y nadie podrá vender ni emitir en ellas. Lo emitido se conserva y los envíos pendientes terminan.'
                                        : 'Podrá volver a emitir. Sus sucursales siguen desactivadas: actívalas en Sucursales.'
                                }
                                accion={
                                    empresa.activa ? 'Desactivar' : 'Activar'
                                }
                                onConfirmar={() =>
                                    router.put(
                                        estado(empresa.id),
                                        { activa: !empresa.activa },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Button variant="outline">
                                    <Power />{' '}
                                    {empresa.activa ? 'Desactivar' : 'Activar'}
                                </Button>
                            </Confirmar>
                        )}
                        {eliminable && (
                            <Confirmar
                                titulo={`¿Eliminar ${empresa.nombre}?`}
                                detalle="No tiene sucursales, series ni comprobantes. Si ya tiene cuenta en la API, allí no se borra nada."
                                accion="Eliminar empresa"
                                onConfirmar={() =>
                                    router.delete(destroy(empresa.id))
                                }
                            >
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Eliminar ${empresa.nombre}`}
                                >
                                    <Trash2 />
                                </Button>
                            </Confirmar>
                        )}
                    </div>
                </header>
                <div
                    role="tablist"
                    aria-label={`Configuración de ${empresa.nombre}`}
                    className="scrollbar-none flex max-w-full gap-1 overflow-x-auto rounded-xl bg-muted p-1 sm:w-fit"
                >
                    {pestanas.map(({ clave, titulo, icono: Icono }) => (
                        <button
                            key={clave}
                            type="button"
                            role="tab"
                            id={`pestana-${clave}`}
                            aria-selected={pestana === clave}
                            aria-controls={`panel-${clave}`}
                            tabIndex={pestana === clave ? 0 : -1}
                            onClick={() => setPestana(clave)}
                            onKeyDown={(evento) => {
                                const posicion = pestanas.findIndex(
                                    (otra) => otra.clave === clave,
                                );
                                const paso =
                                    evento.key === 'ArrowRight'
                                        ? 1
                                        : evento.key === 'ArrowLeft'
                                          ? -1
                                          : 0;

                                if (paso !== 0) {
                                    const siguiente =
                                        pestanas[
                                            (posicion +
                                                paso +
                                                pestanas.length) %
                                                pestanas.length
                                        ].clave;
                                    setPestana(siguiente);
                                    document
                                        .getElementById(`pestana-${siguiente}`)
                                        ?.focus();
                                }
                            }}
                            className={cn(
                                'flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-sm whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:foco-interno',
                                pestana === clave &&
                                    'bg-background font-medium text-foreground',
                            )}
                        >
                            <Icono
                                className={cn(
                                    'size-4 shrink-0',
                                    pestana === clave && 'text-primary',
                                )}
                                aria-hidden="true"
                            />
                            {titulo}
                            {sinGuardar[clave] && (
                                <>
                                    <span
                                        className="size-1.5 rounded-full bg-primary"
                                        aria-hidden="true"
                                    />
                                    <span className="sr-only">
                                        (cambios sin guardar)
                                    </span>
                                </>
                            )}
                        </button>
                    ))}
                </div>
                {pestanas.map(({ clave }) => (
                    // Todas siguen montadas: cambiar de pestaña no pierde lo escrito.
                    <div
                        key={clave}
                        role="tabpanel"
                        id={`panel-${clave}`}
                        aria-labelledby={`pestana-${clave}`}
                        hidden={pestana !== clave}
                        className="animate-in space-y-10 duration-200 fade-in-0"
                    >
                        <PendientesDePestana
                            onCambio={(sucio) =>
                                setSinGuardar((actual) =>
                                    actual[clave] === sucio
                                        ? actual
                                        : { ...actual, [clave]: sucio },
                                )
                            }
                        >
                            {contenido[clave]}
                        </PendientesDePestana>
                    </div>
                ))}
            </div>
        </>
    );
}

PaginaEmpresa.layout = {
    breadcrumbs: [{ title: 'Configuración', href: configuracion() }],
};

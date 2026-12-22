import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    CloudDownload,
    ImagePlus,
    Info,
    Power,
    Store,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import {
    EstadoDeConexion,
    PestanaFacturacion,
} from '@/components/empresas/facturacion';
import {
    camposEmpresa,
    clavesEmpresa,
    FormularioEmpresa,
} from '@/components/empresas/formulario-empresa';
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
import { Datos, Seccion } from '@/components/shared/seccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { cn } from '@/lib/utils';
import {
    destroy,
    estado,
    index,
    logo as guardarLogo,
} from '@/routes/configuracion/empresas';
import { index as sucursalesIndex } from '@/routes/configuracion/sucursales';
import { importar } from '@/routes/facturacion-empresa';

const pestanas = [
    { clave: 'datos', titulo: 'Datos' },
    { clave: 'facturacion', titulo: 'Facturación electrónica' },
    { clave: 'tributacion', titulo: 'Régimen y boletas' },
    { clave: 'series', titulo: 'Series' },
    { clave: 'impresos', titulo: 'Datos impresos' },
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
                ayuda="PNG o JPG de hasta 1 MB. Si la empresa ya está conectada, también se envía a la API para sus PDF."
            >
                <Input
                    id="logo"
                    type="file"
                    accept="image/png,image/jpeg"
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
    const datos = useModal();
    const imagen = useModal();
    const vacia = !empresa.ruc && !empresa.razon_social;

    return (
        <>
            {vacia && (
                <div className="flex flex-col gap-3 panel p-5 sm:flex-row sm:items-center">
                    <Info
                        className="size-5 shrink-0 text-primary-texto"
                        aria-hidden="true"
                    />
                    <p className="flex-1 text-sm">
                        {conexion && puedeConexion
                            ? 'Esta empresa aún no tiene datos. Tráelos de su cuenta en la API con «Traer de la API», o escríbelos con «Editar».'
                            : puedeConexion
                              ? 'Esta empresa aún no tiene datos. Escríbelos con «Editar», o conéctala a la API y tráelos desde allí.'
                              : 'Esta empresa aún no tiene datos. Escríbelos con «Editar».'}
                    </p>
                    {!conexion && puedeConexion && (
                        <Button variant="outline" onClick={onIrAFacturacion}>
                            Conectar a la API
                        </Button>
                    )}
                </div>
            )}
            <Seccion
                titulo="Datos fiscales y de contacto"
                descripcion="Deben coincidir con su ficha RUC. Si ya está conectada, los fiscales se actualizan también en la API."
                acciones={
                    <div className="flex flex-wrap gap-2">
                        {conexion && puedeConexion && (
                            <TraerDeApi
                                empresa={empresa.id}
                                reemplaza={!vacia}
                            />
                        )}
                        <Button onClick={() => datos.abrir()}>Editar</Button>
                    </div>
                }
            >
                <Datos
                    filas={clavesEmpresa.map((clave) => [
                        camposEmpresa[clave],
                        empresa[clave],
                    ])}
                />
            </Seccion>
            <Seccion
                titulo="Logo"
                descripcion="Se imprime en los tickets de sus sucursales"
                acciones={
                    <Button variant="outline" onClick={() => imagen.abrir()}>
                        {empresa.logo ? 'Cambiar logo' : 'Subir logo'}
                    </Button>
                }
            >
                <div className="flex h-36 w-full max-w-xs items-center justify-center rounded-xl bg-white p-4">
                    {empresa.logo ? (
                        <img
                            src={empresa.logo}
                            alt={`Logo de ${empresa.nombre}`}
                            className="max-h-full max-w-full object-contain"
                        />
                    ) : (
                        <Store
                            className="size-10 text-muted-foreground/50"
                            aria-label="Sin logo"
                        />
                    )}
                </div>
            </Seccion>
            <Seccion
                titulo="Sucursales"
                descripcion="Sus establecimientos: emiten con este RUC"
                acciones={
                    <Button variant="outline" asChild>
                        <Link
                            href={sucursalesIndex({
                                query: { empresa: empresa.id },
                            })}
                        >
                            Gestionar sucursales
                        </Link>
                    </Button>
                }
            >
                {sucursales.length === 0 ? (
                    <p className="panel p-4 text-sm text-muted-foreground">
                        Aún no tiene sucursales. Sin una no puede vender ni
                        emitir.
                    </p>
                ) : (
                    <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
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
            </Seccion>
            <Modal
                abierto={datos.abierto}
                onCerrar={datos.cerrar}
                icono={Building2}
                titulo="Datos de la empresa"
                descripcion="Escríbelos como figuran en su ficha RUC"
                amplio
            >
                <FormularioEmpresa empresa={empresa} onCerrar={datos.cerrar} />
            </Modal>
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
    conexion: Conexion | null;
    cuenta?: Cuenta;
    sucursales: SucursalDeEmpresa[];
    series: Serie[];
    puedeConexion: boolean;
    opciones: OpcionesEmpresa;
};

export default function PaginaEmpresa({
    empresa,
    tributacion,
    boletas,
    conexion,
    cuenta,
    sucursales,
    series,
    puedeConexion,
    opciones,
}: Props) {
    const [pestana, setPestana] = usePestana();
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

    return (
        <>
            <Head title={empresa.nombre} />
            <div className="space-y-6">
                <Link
                    href={index()}
                    className="inline-flex items-center gap-1.5 rounded-md text-sm text-muted-foreground hover:text-foreground focus-visible:foco"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" /> Empresas
                </Link>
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
                                    className="size-6 text-muted-foreground/60"
                                    aria-hidden="true"
                                />
                            )}
                        </span>
                        <div className="min-w-0">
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
                            accion={empresa.activa ? 'Desactivar' : 'Activar'}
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
                    {pestanas.map(({ clave, titulo }) => (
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
                                'rounded-lg px-3.5 py-1.5 text-sm whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:foco-interno',
                                pestana === clave &&
                                    'bg-background font-medium text-foreground',
                            )}
                        >
                            {titulo}
                        </button>
                    ))}
                </div>
                <div
                    role="tabpanel"
                    id={`panel-${pestana}`}
                    aria-labelledby={`pestana-${pestana}`}
                    className="space-y-10"
                >
                    {pestana === 'datos' && (
                        <PestanaDatos
                            empresa={empresa}
                            sucursales={sucursales}
                            conexion={conexion}
                            puedeConexion={puedeConexion}
                            onIrAFacturacion={() => setPestana('facturacion')}
                        />
                    )}
                    {pestana === 'facturacion' && (
                        <PestanaFacturacion
                            empresa={empresa.id}
                            conexion={conexion}
                            cuenta={cuenta}
                            opciones={opciones}
                            puedeConexion={puedeConexion}
                            completa={completa}
                        />
                    )}
                    {pestana === 'tributacion' && (
                        <PestanaTributacion
                            empresa={empresa.id}
                            tributacion={tributacion}
                            boletas={boletas}
                            opciones={opciones}
                            conectada={conectada}
                        />
                    )}
                    {pestana === 'series' && (
                        <PestanaSeries
                            empresa={empresa.id}
                            series={series}
                            sucursales={sucursales}
                            opciones={opciones}
                            entorno={conexion?.entorno ?? 'beta'}
                            conectada={conectada}
                        />
                    )}
                    {pestana === 'impresos' && (
                        <PestanaImpresos
                            empresa={empresa.id}
                            cuenta={cuenta}
                            puedeConexion={puedeConexion}
                            conectada={conectada}
                        />
                    )}
                </div>
            </div>
        </>
    );
}

PaginaEmpresa.layout = {
    breadcrumbs: [{ title: 'Configuración', href: index() }],
};

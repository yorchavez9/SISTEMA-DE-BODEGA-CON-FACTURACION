import { Head, router, useForm } from '@inertiajs/react';
import {
    CloudUpload,
    FileText,
    Landmark,
    Plus,
    Send,
    TriangleAlert,
} from 'lucide-react';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { update as guardarBoletas } from '@/routes/configuracion/boletas';
import { index } from '@/routes/configuracion/comprobantes';
import { sincronizar, store, update } from '@/routes/configuracion/series';
import { update as guardarTributacion } from '@/routes/configuracion/tributacion';
import type { SucursalResumen } from '@/types/auth';

const NUEVO_RUS = 'rus';

type Tributacion = {
    regimen: string | null;
    regimen_nombre: string | null;
    nrus_categoria: number | null;
    igv_tasa: string;
    sincronizada: boolean;
};

type Boletas = { modo: string; hora: string };

type Serie = {
    id: number;
    sucursal_id: number;
    sucursal: string;
    tipo_comprobante: string;
    tipo: string;
    serie: string;
    ultimo_correlativo: number;
    entorno: string;
    entorno_nombre: string;
    activa: boolean;
    /** La API ya la conoce. */
    sincronizada: boolean;
    usada: boolean;
};

type Opciones = {
    regimenes: Opcion[];
    tasas: string[];
    modos: Opcion[];
    tipos: Opcion[];
    entornos: Opcion[];
    sucursales: SucursalResumen[];
};

type FormularioProps<Propios> = Propios & {
    opciones: Opciones;
    onCerrar: () => void;
};

const porcentaje = (tasa: string) => `${Number(tasa)} %`;

function FormularioTributacion({
    tributacion,
    opciones,
    onCerrar,
}: FormularioProps<{ tributacion: Tributacion }>) {
    const { data, setData, submit, processing, errors } = useForm({
        regimen: tributacion.regimen ?? '',
        nrus_categoria: String(tributacion.nrus_categoria ?? ''),
        igv_tasa: opciones.tasas.includes(tributacion.igv_tasa)
            ? tributacion.igv_tasa
            : opciones.tasas[0],
        confirmado: false,
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarTributacion(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Seleccion
                id="regimen"
                etiqueta="Régimen tributario"
                valor={data.regimen}
                opciones={opciones.regimenes}
                onCambiar={(regimen) => setData('regimen', regimen)}
                error={errors.regimen}
            />
            {data.regimen === NUEVO_RUS ? (
                <>
                    <Seleccion
                        id="nrus_categoria"
                        etiqueta="Categoría"
                        valor={data.nrus_categoria}
                        opciones={[
                            { valor: '1', etiqueta: 'Categoría 1' },
                            { valor: '2', etiqueta: 'Categoría 2' },
                        ]}
                        onCambiar={(valor) => setData('nrus_categoria', valor)}
                        error={errors.nrus_categoria}
                    />
                    <p className="text-sm text-muted-foreground">
                        Con Nuevo RUS el IGV es 0 % y solo se emiten boletas.
                    </p>
                </>
            ) : (
                <Seleccion
                    id="igv_tasa"
                    etiqueta="IGV"
                    valor={data.igv_tasa}
                    opciones={opciones.tasas.map((tasa) => ({
                        valor: tasa,
                        etiqueta: porcentaje(tasa),
                    }))}
                    onCambiar={(tasa) => setData('igv_tasa', tasa)}
                    error={errors.igv_tasa}
                    ayuda="La tasa general es 18 %. La reducida es solo para los negocios que señala la ley: consúltalo con tu contador."
                />
            )}
            <Alert>
                <TriangleAlert />
                <AlertDescription>
                    Esto no cambia tu régimen en SUNAT. Elige el que figura en
                    tu ficha RUC.
                </AlertDescription>
            </Alert>
            <Casilla
                id="confirmado"
                etiqueta="Confirmo que es mi régimen actual"
                ayuda="Se aplicará a las próximas ventas."
                marcada={data.confirmado}
                onCambiar={(valor) => setData('confirmado', valor)}
            />
            <InputError message={errors.confirmado} />
        </Formulario>
    );
}

function FormularioBoletas({
    boletas,
    opciones,
    onCerrar,
}: FormularioProps<{ boletas: Boletas }>) {
    const { data, setData, submit, processing, errors } = useForm({
        modo_envio_boletas: boletas.modo,
        hora_resumen: boletas.hora,
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarBoletas(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Seleccion
                id="modo_envio_boletas"
                etiqueta="Forma de envío"
                valor={data.modo_envio_boletas}
                opciones={opciones.modos}
                onCambiar={(modo) => setData('modo_envio_boletas', modo)}
                error={errors.modo_envio_boletas}
                ayuda="Es el valor inicial: se podrá cambiar en cada venta."
            />
            {data.modo_envio_boletas === 'resumen' && (
                <Campo
                    id="hora_resumen"
                    etiqueta="Hora del resumen"
                    error={errors.hora_resumen}
                    ayuda="A esa hora se enviarán juntas las boletas del día."
                >
                    <Input
                        id="hora_resumen"
                        type="time"
                        value={data.hora_resumen}
                        onChange={(e) =>
                            setData('hora_resumen', e.target.value)
                        }
                        required
                    />
                </Campo>
            )}
        </Formulario>
    );
}

function FormularioSerie({
    serie,
    opciones,
    onCerrar,
}: FormularioProps<{ serie: Serie | null }>) {
    const sucursales = opciones.sucursales.map(({ id, nombre }) => ({
        valor: String(id),
        etiqueta: nombre,
    }));
    // Con comprobantes emitidos solo se puede activar o desactivar.
    const usada = serie?.usada ?? false;
    const { data, setData, submit, processing, errors } = useForm({
        sucursal_id: String(
            serie?.sucursal_id ??
                (sucursales.length === 1 ? sucursales[0].valor : ''),
        ),
        tipo_comprobante: serie?.tipo_comprobante ?? '',
        serie: serie?.serie ?? '',
        ultimo_correlativo: String(serie?.ultimo_correlativo ?? 0),
        entorno: serie?.entorno ?? 'beta',
        activa: serie?.activa ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            accion={serie ? 'Guardar cambios' : 'Crear serie'}
            onGuardar={() =>
                submit(serie ? update(serie.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Seleccion
                    id="sucursal_id"
                    etiqueta="Sucursal"
                    valor={data.sucursal_id}
                    opciones={sucursales}
                    onCambiar={(valor) => setData('sucursal_id', valor)}
                    error={errors.sucursal_id}
                    disabled={usada}
                />
                <Seleccion
                    id="entorno"
                    etiqueta="Entorno"
                    valor={data.entorno}
                    opciones={opciones.entornos}
                    onCambiar={(valor) => setData('entorno', valor)}
                    error={errors.entorno}
                    disabled={usada}
                />
                <Seleccion
                    id="tipo_comprobante"
                    etiqueta="Comprobante"
                    valor={data.tipo_comprobante}
                    opciones={opciones.tipos}
                    onCambiar={(valor) => setData('tipo_comprobante', valor)}
                    error={errors.tipo_comprobante}
                    disabled={usada}
                />
                <Campo
                    id="serie"
                    etiqueta="Serie"
                    error={errors.serie}
                    ayuda="Por ejemplo F001, B001 o BC01."
                >
                    <Input
                        id="serie"
                        value={data.serie}
                        onChange={(e) =>
                            setData('serie', e.target.value.toUpperCase())
                        }
                        maxLength={4}
                        autoComplete="off"
                        disabled={usada}
                        required
                    />
                </Campo>
            </div>
            <Campo
                id="ultimo_correlativo"
                etiqueta="Último número usado"
                error={errors.ultimo_correlativo}
                ayuda={
                    usada
                        ? 'Ya tiene comprobantes: solo puedes activarla o desactivarla.'
                        : 'Deja 0 si la serie es nueva. Un número equivocado puede repetir comprobantes.'
                }
            >
                <Input
                    id="ultimo_correlativo"
                    type="number"
                    min={0}
                    max={99999999}
                    disabled={usada}
                    value={data.ultimo_correlativo}
                    onChange={(e) =>
                        setData('ultimo_correlativo', e.target.value)
                    }
                    required
                />
            </Campo>
            <Casilla
                id="activa"
                etiqueta="Serie activa"
                marcada={data.activa}
                onCambiar={(valor) => setData('activa', valor)}
            />
        </Formulario>
    );
}

type Props = {
    tributacion: Tributacion;
    conexionVerificada: boolean;
    boletas: Boletas;
    series: Serie[];
    opciones: Opciones;
};

export default function Comprobantes({
    tributacion,
    conexionVerificada,
    boletas,
    series,
    opciones,
}: Props) {
    const regimen = useModal();
    const envio = useModal();
    const serie = useModal<Serie>();

    const columnas: Columna<Serie>[] = [
        { clave: 'serie', titulo: 'Serie', celda: (fila) => fila.serie },
        { clave: 'tipo', titulo: 'Comprobante', celda: (fila) => fila.tipo },
        {
            clave: 'sucursal',
            titulo: 'Sucursal',
            celda: (fila) => fila.sucursal,
            secundaria: true,
        },
        {
            clave: 'entorno',
            titulo: 'Entorno',
            celda: (fila) => fila.entorno_nombre,
            secundaria: true,
        },
        {
            clave: 'correlativo',
            titulo: 'Último número',
            celda: (fila) => fila.ultimo_correlativo,
            numerica: true,
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <Estado
                    activo={fila.activa && fila.sincronizada}
                    si="Lista"
                    no={fila.activa ? 'Falta enviar a la API' : 'Inactiva'}
                />
            ),
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => serie.abrir(fila)}
                    aria-label={`Editar la serie ${fila.serie}`}
                >
                    Editar
                </Button>
            ),
        },
    ];

    const categoria = tributacion.nrus_categoria
        ? `, categoría ${tributacion.nrus_categoria}`
        : '';
    const modo = opciones.modos.find(({ valor }) => valor === boletas.modo);

    return (
        <>
            <Head title="Comprobantes" />
            <Seccion
                titulo="Régimen e IGV"
                descripcion="Con esto se calculan tus comprobantes"
                acciones={
                    <Button onClick={() => regimen.abrir()}>
                        {tributacion.regimen
                            ? 'Cambiar régimen'
                            : 'Elegir régimen'}
                    </Button>
                }
            >
                <Datos
                    filas={[
                        [
                            'Régimen',
                            tributacion.regimen
                                ? `${tributacion.regimen_nombre}${categoria}`
                                : 'Sin elegir',
                        ],
                        [
                            'IGV',
                            tributacion.regimen
                                ? porcentaje(tributacion.igv_tasa)
                                : 'Sin elegir',
                        ],
                        [
                            'API de facturación',
                            <Estado
                                key="api"
                                activo={tributacion.sincronizada}
                                si="Confirmado"
                                no="Pendiente de enviar"
                            />,
                        ],
                    ]}
                />
                {tributacion.regimen && !tributacion.sincronizada && (
                    <p className="text-sm text-muted-foreground">
                        {conexionVerificada
                            ? 'Abre "Cambiar régimen" y guarda para enviarlo a la API.'
                            : 'Se podrá enviar cuando verifiques la conexión en la pestaña Conexiones.'}
                    </p>
                )}
            </Seccion>
            <Seccion
                titulo="Envío de boletas a SUNAT"
                descripcion="Las facturas siempre se envían una por una"
                acciones={
                    <Button
                        variant="outline"
                        onClick={() => envio.abrir()}
                        aria-label="Editar envío de boletas"
                    >
                        Editar
                    </Button>
                }
            >
                <Datos
                    filas={[
                        ['Forma de envío', modo?.etiqueta],
                        [
                            'Hora del resumen',
                            boletas.modo === 'resumen'
                                ? boletas.hora
                                : 'No se usa',
                        ],
                    ]}
                />
            </Seccion>
            <Seccion
                titulo="Series"
                descripcion="Numeración de cada sucursal. No las uses en otro sistema."
                acciones={
                    <div className="flex flex-wrap gap-2">
                        {conexionVerificada && series.length > 0 && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.visit(sincronizar(), {
                                        preserveScroll: true,
                                        preserveState: true,
                                    })
                                }
                            >
                                <CloudUpload /> Enviar a la API
                            </Button>
                        )}
                        <Button variant="outline" onClick={() => serie.abrir()}>
                            <Plus /> Nueva serie
                        </Button>
                    </div>
                }
            >
                <DataTable
                    columnas={columnas}
                    filas={series}
                    claveFila={(fila) => fila.id}
                    vacio="Todavía no hay series."
                />
            </Seccion>
            <Modal
                abierto={regimen.abierto}
                onCerrar={regimen.cerrar}
                icono={Landmark}
                titulo="Régimen e IGV"
                descripcion="Revísalo con tu contador"
            >
                <FormularioTributacion
                    tributacion={tributacion}
                    opciones={opciones}
                    onCerrar={regimen.cerrar}
                />
            </Modal>
            <Modal
                abierto={envio.abierto}
                onCerrar={envio.cerrar}
                icono={Send}
                titulo="Envío de boletas"
                descripcion="Cómo llegan tus boletas a SUNAT"
            >
                <FormularioBoletas
                    boletas={boletas}
                    opciones={opciones}
                    onCerrar={envio.cerrar}
                />
            </Modal>
            <Modal
                abierto={serie.abierto}
                onCerrar={serie.cerrar}
                icono={FileText}
                titulo={serie.registro ? 'Editar serie' : 'Nueva serie'}
                descripcion={
                    serie.registro?.serie ??
                    'Cada sucursal necesita las suyas por tipo de comprobante'
                }
            >
                <FormularioSerie
                    serie={serie.registro}
                    opciones={opciones}
                    onCerrar={serie.cerrar}
                />
            </Modal>
        </>
    );
}

Comprobantes.layout = {
    breadcrumbs: [{ title: 'Configuración', href: index() }],
};

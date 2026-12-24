import { Head, useForm } from '@inertiajs/react';
import { CreditCard, Pencil, Plus, Wallet } from 'lucide-react';
import { FormularioAjustes } from '@/components/ajustes/formulario-ajustes';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { Numero } from '@/components/ajustes/numero';
import { Segmentado } from '@/components/ajustes/segmentado';
import { Switch } from '@/components/ui/switch';
import { Campo } from '@/components/shared/campo';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Estado } from '@/components/shared/estado';
import { Interruptor } from '@/components/shared/interruptor';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { configuracion } from '@/routes';
import {
    store as crearCaja,
    update as editarCaja,
} from '@/routes/configuracion/cajas';
import { update as guardarBalanza } from '@/routes/configuracion/balanza';
import { update as guardarDescuentos } from '@/routes/configuracion/descuentos';
import { store, update } from '@/routes/configuracion/metodos';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Metodo = {
    id: number;
    nombre: string;
    tipo: string;
    tipo_nombre: string;
    requiere_referencia: boolean;
    activo: boolean;
};

type Caja = {
    id: number;
    nombre: string;
    sucursal: string;
    activa: boolean;
};

type FormularioMetodoProps = {
    metodo: Metodo | null;
    tipos: Opcion[];
    onCerrar: () => void;
};

function FormularioMetodo({ metodo, tipos, onCerrar }: FormularioMetodoProps) {
    const { data, setData, submit, processing, errors } = useForm({
        nombre: metodo?.nombre ?? '',
        tipo: metodo?.tipo ?? '',
        requiere_referencia: metodo?.requiere_referencia ?? false,
        activo: metodo?.activo ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            accion={metodo ? 'Guardar cambios' : 'Crear método'}
            onGuardar={() =>
                submit(metodo ? update(metodo.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo id="nombre" etiqueta="Nombre" error={errors.nombre}>
                    <Input
                        id="nombre"
                        value={data.nombre}
                        onChange={(e) => setData('nombre', e.target.value)}
                        maxLength={50}
                        placeholder="Yape"
                        required
                    />
                </Campo>
                <Seleccion
                    id="tipo"
                    etiqueta="Tipo"
                    valor={data.tipo}
                    opciones={tipos}
                    onCambiar={(tipo) => setData('tipo', tipo)}
                    error={errors.tipo}
                    ayuda="Solo el efectivo cuenta en el arqueo de caja."
                />
            </div>
            <Interruptor
                id="requiere_referencia"
                etiqueta="Pedir número de operación"
                ayuda="El cajero deberá anotarlo al cobrar."
                activo={data.requiere_referencia}
                onCambiar={(valor) => setData('requiere_referencia', valor)}
            />
            <Interruptor
                id="activo"
                etiqueta="Disponible para cobrar"
                ayuda="Apagado, deja de aparecer al cobrar. Las ventas pasadas no cambian."
                activo={data.activo}
                onCambiar={(valor) => setData('activo', valor)}
            />
        </Formulario>
    );
}

function FormularioCaja({
    caja,
    sucursales,
    onCerrar,
}: {
    caja: Caja | null;
    sucursales: Opcion[];
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        sucursal_id: caja ? '' : (sucursales[0]?.valor ?? ''),
        nombre: caja?.nombre ?? '',
        activa: caja?.activa ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            accion={caja ? 'Guardar cambios' : 'Crear caja'}
            onGuardar={() =>
                submit(caja ? editarCaja(caja.id) : crearCaja(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                {!caja && (
                    <Seleccion
                        id="sucursal_id"
                        etiqueta="Sucursal"
                        valor={data.sucursal_id}
                        opciones={sucursales}
                        onCambiar={(valor) => setData('sucursal_id', valor)}
                        error={errors.sucursal_id}
                    />
                )}
                <Campo id="nombre" etiqueta="Nombre" error={errors.nombre}>
                    <Input
                        id="nombre"
                        value={data.nombre}
                        onChange={(e) => setData('nombre', e.target.value)}
                        maxLength={50}
                        placeholder="Caja 2"
                        required
                    />
                </Campo>
            </div>
            <Interruptor
                id="activa"
                etiqueta="Disponible para abrir"
                ayuda="Apagada, nadie puede abrir turno en ella."
                activo={data.activa}
                onCambiar={(valor) => setData('activa', valor)}
            />
        </Formulario>
    );
}

function Descuentos({
    maximo,
    predeterminado,
    egreso,
    egresoPredeterminado,
}: {
    maximo: string;
    predeterminado: string;
    egreso: string;
    egresoPredeterminado: string;
}) {
    const formulario = useForm({
        descuento_maximo: String(Number(maximo)),
        egreso_maximo: String(Number(egreso)),
    });
    const { data, setData, errors } = formulario;

    return (
        <Grupo
            titulo="Topes"
            descripcion="Hasta cuánto se rebaja un precio y cuánto saca un cajero de su caja."
        >
            <FormularioAjustes
                titulo="Topes"
                formulario={formulario}
                ruta={guardarDescuentos()}
                predeterminados={{
                    descuento_maximo: String(Number(predeterminado)),
                    egreso_maximo: String(Number(egresoPredeterminado)),
                }}
            >
                <Filas>
                    <Fila
                        etiqueta="Tope por producto"
                        descripcion="Vale para todos los usuarios, también para el administrador. Con 0 % no se permiten descuentos."
                        htmlFor="descuento_maximo"
                        error={errors.descuento_maximo}
                    >
                        <Numero
                            id="descuento_maximo"
                            valor={data.descuento_maximo}
                            onCambiar={(valor) =>
                                setData('descuento_maximo', valor)
                            }
                            unidad="%"
                            min={0}
                            max={100}
                            paso="0.01"
                        />
                    </Fila>
                    <Fila
                        etiqueta="Egreso por cajero"
                        descripcion="Lo máximo que un cajero saca de su caja en un solo egreso. Más que eso lo registra el administrador o un supervisor desde Caja."
                        htmlFor="egreso_maximo"
                        error={errors.egreso_maximo}
                    >
                        <Numero
                            id="egreso_maximo"
                            valor={data.egreso_maximo}
                            onCambiar={(valor) =>
                                setData('egreso_maximo', valor)
                            }
                            unidad="S/"
                            min={0}
                            max={999999}
                            paso="0.01"
                        />
                    </Fila>
                </Filas>
            </FormularioAjustes>
        </Grupo>
    );
}

type AjustesBalanza = {
    activa: boolean;
    prefijo: string;
    digitos_plu: number;
    valor: 'peso' | 'precio';
};

/** Un ejemplo de etiqueta con los ajustes elegidos: 1.250 kg o S/ 12.50. */
function ejemploBalanza({ prefijo, digitos_plu, valor }: AjustesBalanza) {
    const plu = '12'.padStart(digitos_plu, '0');
    const cifras = 12 - prefijo.length - digitos_plu;
    const dato = '1250'.padStart(cifras, '0');
    const doce = `${prefijo}${plu}${dato}`;
    const suma = [...doce].reduce(
        (total, digito, indice) =>
            total + Number(digito) * (indice % 2 === 0 ? 1 : 3),
        0,
    );

    return {
        codigo: `${doce}${(10 - (suma % 10)) % 10}`,
        plu,
        lectura: valor === 'peso' ? '1.250 kg' : 'S/ 12.50',
    };
}

function Balanza({
    ajustes,
    predeterminados,
}: {
    ajustes: AjustesBalanza;
    predeterminados: AjustesBalanza;
}) {
    const formulario = useForm<AjustesBalanza>({ ...ajustes });
    const { data, setData, errors } = formulario;
    const ejemplo = /^2\d$/.test(data.prefijo) ? ejemploBalanza(data) : null;

    return (
        <Grupo
            titulo="Balanza"
            descripcion="Al escanear la etiqueta que imprime la balanza, el producto entra con su peso."
        >
            <FormularioAjustes
                titulo="Balanza"
                formulario={formulario}
                ruta={guardarBalanza()}
                predeterminados={predeterminados}
            >
                <Filas>
                    <Fila
                        etiqueta="Leer etiquetas de la balanza"
                        descripcion="Actívalo solo si usas balanza: un código que empieza con ese prefijo se lee como etiqueta."
                        htmlFor="balanza_activa"
                        error={errors.activa}
                    >
                        <Switch
                            id="balanza_activa"
                            checked={data.activa}
                            onCheckedChange={(valor) =>
                                setData('activa', valor)
                            }
                        />
                    </Fila>
                    {data.activa && (
                        <>
                            <Fila
                                etiqueta="Prefijo"
                                descripcion="Los dos primeros dígitos de la etiqueta, del 20 al 29. Está en el manual de tu balanza."
                                htmlFor="balanza_prefijo"
                                error={errors.prefijo}
                            >
                                <Input
                                    id="balanza_prefijo"
                                    className="w-20 text-center tabular-nums"
                                    inputMode="numeric"
                                    maxLength={2}
                                    value={data.prefijo}
                                    onChange={(evento) =>
                                        setData('prefijo', evento.target.value)
                                    }
                                />
                            </Fila>
                            <Fila
                                etiqueta="Dígitos del código del producto"
                                descripcion="El código (PLU) con que la balanza conoce al producto. Regístralo como código del producto en Productos."
                                htmlFor="balanza_plu"
                                error={errors.digitos_plu}
                            >
                                <Segmentado
                                    id="balanza_plu"
                                    etiqueta="Dígitos del código del producto"
                                    valor={String(data.digitos_plu)}
                                    opciones={['4', '5', '6'].map((valor) => ({
                                        valor,
                                        etiqueta: valor,
                                    }))}
                                    onCambiar={(valor) =>
                                        setData('digitos_plu', Number(valor))
                                    }
                                />
                            </Fila>
                            <Fila
                                etiqueta="La etiqueta trae"
                                descripcion="Con el precio, el peso se calcula con el precio por kilo del sistema."
                                htmlFor="balanza_valor"
                                error={errors.valor}
                            >
                                <Segmentado
                                    id="balanza_valor"
                                    etiqueta="La etiqueta trae"
                                    valor={data.valor}
                                    opciones={[
                                        { valor: 'peso', etiqueta: 'Peso' },
                                        { valor: 'precio', etiqueta: 'Precio' },
                                    ]}
                                    onCambiar={(valor) =>
                                        setData(
                                            'valor',
                                            valor === 'precio'
                                                ? 'precio'
                                                : 'peso',
                                        )
                                    }
                                />
                            </Fila>
                            {ejemplo && (
                                <p className="px-1 text-sm text-muted-foreground">
                                    Ejemplo: la etiqueta{' '}
                                    <span className="font-mono text-foreground tabular-nums">
                                        {ejemplo.codigo}
                                    </span>{' '}
                                    se lee como el producto {ejemplo.plu} con{' '}
                                    {ejemplo.lectura}.
                                </p>
                            )}
                        </>
                    )}
                </Filas>
            </FormularioAjustes>
        </Grupo>
    );
}

type Props = {
    metodos: Metodo[];
    tipos: Opcion[];
    cajas: Caja[];
    sucursales: Opcion[];
    descuento_maximo: string;
    descuento_predeterminado: string;
    egreso_maximo: string;
    egreso_predeterminado: string;
    balanza: AjustesBalanza;
    balanza_predeterminada: AjustesBalanza;
};

export default function Cobro({
    metodos,
    tipos,
    cajas,
    sucursales,
    descuento_maximo,
    descuento_predeterminado,
    egreso_maximo,
    egreso_predeterminado,
    balanza,
    balanza_predeterminada,
}: Props) {
    const metodo = useModal<Metodo>();
    const caja = useModal<Caja>();

    const columnasMetodos: Columna<Metodo>[] = [
        {
            clave: 'nombre',
            valor: (fila) => fila.nombre,
            titulo: 'Método',
            celda: (fila) => <span className="font-medium">{fila.nombre}</span>,
        },
        {
            clave: 'tipo',
            valor: (fila) => fila.tipo_nombre,
            titulo: 'Tipo',
            celda: (fila) => fila.tipo_nombre,
            secundaria: true,
        },
        {
            clave: 'referencia',
            titulo: 'Número de operación',
            celda: (fila) => (fila.requiere_referencia ? 'Se pide' : 'No'),
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => <Estado activo={fila.activo} />,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    <AccionFila
                        etiqueta="Editar"
                        icono={Pencil}
                        onClick={() => metodo.abrir(fila)}
                        aria-label={`Editar ${fila.nombre}`}
                    />
                </AccionesFila>
            ),
        },
    ];

    const columnasCajas: Columna<Caja>[] = [
        {
            clave: 'nombre',
            valor: (fila) => fila.nombre,
            titulo: 'Caja',
            celda: (fila) => <span className="font-medium">{fila.nombre}</span>,
        },
        {
            clave: 'sucursal',
            valor: (fila) => fila.sucursal,
            titulo: 'Sucursal',
            celda: (fila) => fila.sucursal,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <Estado activo={fila.activa} si="Activa" no="Inactiva" />
            ),
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    <AccionFila
                        etiqueta="Editar"
                        icono={Pencil}
                        aria-label={`Editar ${fila.nombre} de ${fila.sucursal}`}
                        onClick={() => caja.abrir(fila)}
                    />
                </AccionesFila>
            ),
        },
    ];

    return (
        <>
            <Head title="Cobro y caja" />
            <Grupo
                titulo="Métodos de pago"
                descripcion="Las formas de pago que el cajero puede elegir al cobrar."
                acciones={
                    <Button variant="outline" onClick={() => metodo.abrir()}>
                        <Plus /> Nuevo método
                    </Button>
                }
            >
                <DataTable
                    columnas={columnasMetodos}
                    filas={metodos}
                    claveFila={(fila) => fila.id}
                />
            </Grupo>
            <Grupo
                titulo="Cajas"
                descripcion="Una por cada persona que cobra al mismo tiempo en una sucursal."
                acciones={
                    <Button variant="outline" onClick={() => caja.abrir()}>
                        <Plus /> Nueva caja
                    </Button>
                }
            >
                <DataTable
                    columnas={columnasCajas}
                    filas={cajas}
                    claveFila={(fila) => fila.id}
                />
            </Grupo>
            <Descuentos
                key={`${descuento_maximo}-${egreso_maximo}`}
                maximo={descuento_maximo}
                predeterminado={descuento_predeterminado}
                egreso={egreso_maximo}
                egresoPredeterminado={egreso_predeterminado}
            />
            <Balanza
                key={JSON.stringify(balanza)}
                ajustes={balanza}
                predeterminados={balanza_predeterminada}
            />
            <Modal
                abierto={metodo.abierto}
                onCerrar={metodo.cerrar}
                icono={CreditCard}
                titulo={
                    metodo.registro
                        ? 'Editar método de pago'
                        : 'Nuevo método de pago'
                }
                descripcion={
                    metodo.registro?.nombre ?? 'Aparecerá al cobrar una venta'
                }
            >
                <FormularioMetodo
                    metodo={metodo.registro}
                    tipos={tipos}
                    onCerrar={metodo.cerrar}
                />
            </Modal>
            <Modal
                abierto={caja.abierto}
                onCerrar={caja.cerrar}
                icono={Wallet}
                titulo={caja.registro ? 'Editar caja' : 'Nueva caja'}
                descripcion={
                    caja.registro?.sucursal ?? 'Donde se cobra y guarda dinero'
                }
            >
                <FormularioCaja
                    caja={caja.registro}
                    sucursales={sucursales}
                    onCerrar={caja.cerrar}
                />
            </Modal>
        </>
    );
}

Cobro.layout = {
    breadcrumbs: [{ title: 'Configuración', href: configuracion() }],
};

import { Head, useForm } from '@inertiajs/react';
import { CreditCard, Pencil, Plus, Wallet } from 'lucide-react';
import { FormularioAjustes } from '@/components/ajustes/formulario-ajustes';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { Numero } from '@/components/ajustes/numero';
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

type Props = {
    metodos: Metodo[];
    tipos: Opcion[];
    cajas: Caja[];
    sucursales: Opcion[];
    descuento_maximo: string;
    descuento_predeterminado: string;
    egreso_maximo: string;
    egreso_predeterminado: string;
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

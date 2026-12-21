import { useForm } from '@inertiajs/react';
import { Percent, Plus, Wallet } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { store, update } from '@/routes/configuracion/cajas';
import { update as guardarDescuentos } from '@/routes/configuracion/descuentos';

export type Caja = {
    id: number;
    nombre: string;
    sucursal: string;
    activa: boolean;
};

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
            onGuardar={() =>
                submit(caja ? update(caja.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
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
            <Casilla
                id="activa"
                etiqueta="Disponible para abrir"
                marcada={data.activa}
                onCambiar={(valor) => setData('activa', valor)}
            />
        </Formulario>
    );
}

function FormularioDescuento({
    maximo,
    onCerrar,
}: {
    maximo: string;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        descuento_maximo: maximo,
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarDescuentos(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="descuento_maximo"
                etiqueta="Tope por producto (%)"
                error={errors.descuento_maximo}
                ayuda="Vale para todos, también para el administrador. Con 0 no se dan descuentos."
            >
                <Input
                    id="descuento_maximo"
                    type="number"
                    min="0"
                    max="100"
                    step="0.01"
                    value={data.descuento_maximo}
                    onChange={(e) =>
                        setData('descuento_maximo', e.target.value)
                    }
                    required
                />
            </Campo>
        </Formulario>
    );
}

export function CajasYDescuentos({
    cajas,
    sucursales,
    descuentoMaximo,
}: {
    cajas: Caja[];
    sucursales: Opcion[];
    descuentoMaximo: string;
}) {
    const caja = useModal<Caja>();
    const descuento = useModal();
    const columnas: Columna<Caja>[] = [
        { clave: 'nombre', titulo: 'Caja', celda: (fila) => fila.nombre },
        {
            clave: 'sucursal',
            titulo: 'Sucursal',
            celda: (fila) => fila.sucursal,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => <Estado activo={fila.activa} />,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <Button
                    variant="ghost"
                    size="sm"
                    aria-label={`Editar ${fila.nombre} de ${fila.sucursal}`}
                    onClick={() => caja.abrir(fila)}
                >
                    Editar
                </Button>
            ),
        },
    ];

    return (
        <>
            <Seccion
                titulo="Cajas"
                descripcion="Una por cada persona que cobra a la vez"
                acciones={
                    <Button onClick={() => caja.abrir()}>
                        <Plus /> Nueva caja
                    </Button>
                }
            >
                <DataTable
                    columnas={columnas}
                    filas={cajas}
                    claveFila={(fila) => fila.id}
                />
            </Seccion>
            <Seccion
                titulo="Descuentos"
                acciones={
                    <Button
                        variant="outline"
                        aria-label="Editar descuentos"
                        onClick={() => descuento.abrir()}
                    >
                        Editar
                    </Button>
                }
            >
                <Datos
                    filas={[
                        ['Tope por producto', `${Number(descuentoMaximo)} %`],
                    ]}
                />
            </Seccion>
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
            <Modal
                abierto={descuento.abierto}
                onCerrar={descuento.cerrar}
                icono={Percent}
                titulo="Descuentos"
                descripcion="Hasta cuánto se puede rebajar al vender"
            >
                <FormularioDescuento
                    maximo={descuentoMaximo}
                    onCerrar={descuento.cerrar}
                />
            </Modal>
        </>
    );
}

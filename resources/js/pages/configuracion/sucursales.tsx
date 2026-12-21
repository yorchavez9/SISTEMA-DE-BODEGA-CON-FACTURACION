import { Head, useForm } from '@inertiajs/react';
import { Plus, Store } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Seccion } from '@/components/shared/seccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { index, store, update } from '@/routes/configuracion/sucursales';

type Sucursal = {
    id: number;
    nombre: string;
    cod_local: string;
    direccion: string | null;
    ubigeo: string | null;
    telefono: string | null;
    activa: boolean;
    principal: boolean;
};

type FormularioProps = { sucursal: Sucursal | null; onCerrar: () => void };

function FormularioSucursal({ sucursal, onCerrar }: FormularioProps) {
    const { data, setData, submit, processing, errors } = useForm({
        nombre: sucursal?.nombre ?? '',
        cod_local: sucursal?.cod_local ?? '',
        direccion: sucursal?.direccion ?? '',
        ubigeo: sucursal?.ubigeo ?? '',
        telefono: sucursal?.telefono ?? '',
        activa: sucursal?.activa ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            accion={sucursal ? 'Guardar cambios' : 'Crear sucursal'}
            onGuardar={() =>
                submit(sucursal ? update(sucursal.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo id="nombre" etiqueta="Nombre" error={errors.nombre}>
                <Input
                    id="nombre"
                    value={data.nombre}
                    onChange={(e) => setData('nombre', e.target.value)}
                    maxLength={100}
                    required
                />
            </Campo>
            <Campo
                id="cod_local"
                etiqueta="Código de establecimiento"
                error={errors.cod_local}
                ayuda={
                    sucursal?.principal
                        ? 'El domicilio fiscal siempre usa 0000.'
                        : 'Los 4 dígitos que SUNAT asignó a este local anexo.'
                }
            >
                <Input
                    id="cod_local"
                    value={data.cod_local}
                    onChange={(e) => setData('cod_local', e.target.value)}
                    inputMode="numeric"
                    maxLength={4}
                    readOnly={sucursal?.principal}
                    required
                />
            </Campo>
            <Campo id="direccion" etiqueta="Dirección" error={errors.direccion}>
                <Input
                    id="direccion"
                    value={data.direccion}
                    onChange={(e) => setData('direccion', e.target.value)}
                    required
                />
            </Campo>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="ubigeo"
                    etiqueta="Ubigeo"
                    error={errors.ubigeo}
                    ayuda="Código de 6 dígitos del distrito."
                >
                    <Input
                        id="ubigeo"
                        value={data.ubigeo}
                        onChange={(e) => setData('ubigeo', e.target.value)}
                        inputMode="numeric"
                        maxLength={6}
                        required
                    />
                </Campo>
                <Campo
                    id="telefono"
                    etiqueta="Teléfono (opcional)"
                    error={errors.telefono}
                >
                    <Input
                        id="telefono"
                        value={data.telefono}
                        onChange={(e) => setData('telefono', e.target.value)}
                        maxLength={30}
                    />
                </Campo>
            </div>
            {!sucursal?.principal && (
                <Casilla
                    id="activa"
                    etiqueta="Sucursal activa"
                    ayuda="Si la desactivas, nadie podrá trabajar en ella. Su historial se conserva."
                    marcada={data.activa}
                    onCambiar={(activa) => setData('activa', activa)}
                />
            )}
        </Formulario>
    );
}

export default function Sucursales({ sucursales }: { sucursales: Sucursal[] }) {
    const modal = useModal<Sucursal>();

    const columnas: Columna<Sucursal>[] = [
        {
            clave: 'nombre',
            titulo: 'Sucursal',
            celda: (fila) => (
                <>
                    {fila.nombre}
                    {fila.principal && (
                        <span className="text-muted-foreground">
                            {' '}
                            (domicilio fiscal)
                        </span>
                    )}
                </>
            ),
        },
        {
            clave: 'codigo',
            titulo: 'Código',
            celda: (fila) => fila.cod_local,
            secundaria: true,
        },
        {
            clave: 'direccion',
            titulo: 'Dirección',
            celda: (fila) => fila.direccion ?? 'Sin completar',
            secundaria: true,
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
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => modal.abrir(fila)}
                    aria-label={`Editar ${fila.nombre}`}
                >
                    Editar
                </Button>
            ),
        },
    ];

    return (
        <>
            <Head title="Sucursales" />
            <Seccion
                titulo="Sucursales"
                descripcion="Cada una tendrá su propio stock, sus cajas y sus series"
                acciones={
                    <Button onClick={() => modal.abrir()}>
                        <Plus /> Nueva sucursal
                    </Button>
                }
            >
                <DataTable
                    columnas={columnas}
                    filas={sucursales}
                    claveFila={(fila) => fila.id}
                />
            </Seccion>
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={Store}
                titulo={modal.registro ? 'Editar sucursal' : 'Nueva sucursal'}
                descripcion={
                    modal.registro?.nombre ??
                    'Debe estar declarada en tu ficha RUC'
                }
            >
                <FormularioSucursal
                    sucursal={modal.registro}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </>
    );
}

Sucursales.layout = {
    breadcrumbs: [{ title: 'Configuración', href: index() }],
};

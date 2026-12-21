import { router, useForm } from '@inertiajs/react';
import { Plus, Truck } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Paginacion } from '@/components/shared/paginacion';
import type { Opcion } from '@/components/shared/seleccion';
import { BarraTerceros, Identidad } from '@/components/terceros/barra-terceros';
import type { FiltrosTerceros } from '@/components/terceros/barra-terceros';
import { CampoDocumento } from '@/components/terceros/campo-documento';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { consultar, index, store, update } from '@/routes/proveedores';
import type { Paginado } from '@/types/paginacion';

type Proveedor = {
    id: number;
    tipo_doc: string | null;
    tipo_nombre: string | null;
    num_doc: string | null;
    nombre: string;
    contacto: string | null;
    telefono: string | null;
    activo: boolean;
};

type FormularioProveedorProps = {
    proveedor: Proveedor | null;
    tipos: Opcion[];
    onCerrar: () => void;
};

function FormularioProveedor({
    proveedor,
    tipos,
    onCerrar,
}: FormularioProveedorProps) {
    const { data, setData, submit, processing, errors } = useForm({
        tipo_doc: proveedor ? (proveedor.tipo_doc ?? '') : '6',
        num_doc: proveedor?.num_doc ?? '',
        nombre: proveedor?.nombre ?? '',
        contacto: proveedor?.contacto ?? '',
        telefono: proveedor?.telefono ?? '',
        activo: proveedor?.activo ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            accion={proveedor ? 'Guardar cambios' : 'Crear proveedor'}
            onGuardar={() =>
                submit(proveedor ? update(proveedor.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <CampoDocumento
                tipos={tipos}
                tipo={data.tipo_doc}
                numero={data.num_doc}
                consultar={consultar()}
                errores={errors}
                onCambiar={(documento) =>
                    setData((actual) => ({ ...actual, ...documento }))
                }
                onCompletar={({ nombre }) => setData('nombre', nombre)}
            />
            <Campo
                id="nombre"
                etiqueta="Razón social o nombre"
                error={errors.nombre}
            >
                <Input
                    id="nombre"
                    value={data.nombre}
                    onChange={(e) => setData('nombre', e.target.value)}
                    maxLength={200}
                    autoComplete="off"
                    required
                />
            </Campo>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="contacto"
                    etiqueta="Persona de contacto (opcional)"
                    error={errors.contacto}
                >
                    <Input
                        id="contacto"
                        value={data.contacto}
                        onChange={(e) => setData('contacto', e.target.value)}
                        maxLength={100}
                        autoComplete="off"
                    />
                </Campo>
                <Campo
                    id="telefono"
                    etiqueta="Teléfono (opcional)"
                    error={errors.telefono}
                >
                    <Input
                        id="telefono"
                        type="tel"
                        value={data.telefono}
                        onChange={(e) => setData('telefono', e.target.value)}
                        maxLength={30}
                        autoComplete="off"
                    />
                </Campo>
            </div>
            <Casilla
                id="activo"
                etiqueta="Proveedor activo"
                ayuda="Desactívalo para ocultarlo sin perder su historial."
                marcada={data.activo}
                onCambiar={(valor) => setData('activo', valor)}
            />
        </Formulario>
    );
}

const columnas = (
    editar: (proveedor: Proveedor) => void,
): Columna<Proveedor>[] => [
    {
        clave: 'nombre',
        titulo: 'Proveedor',
        celda: (fila) => <Identidad {...fila} />,
    },
    {
        clave: 'contacto',
        titulo: 'Contacto',
        celda: (fila) => fila.contacto ?? '—',
        secundaria: true,
    },
    {
        clave: 'telefono',
        titulo: 'Teléfono',
        celda: (fila) => fila.telefono ?? '—',
    },
    {
        clave: 'acciones',
        titulo: '',
        numerica: true,
        celda: (fila) => (
            <Button
                variant="ghost"
                size="sm"
                onClick={() => editar(fila)}
                aria-label={`Editar a ${fila.nombre}`}
            >
                Editar
            </Button>
        ),
    },
];

type Props = {
    proveedores: Paginado<Proveedor>;
    filtros: FiltrosTerceros;
    tipos: Opcion[];
};

export default function Proveedores({ proveedores, filtros, tipos }: Props) {
    const modal = useModal<Proveedor>();

    return (
        <Pagina
            titulo="Proveedores"
            descripcion="A quién le compras la mercadería"
            acciones={
                <Button onClick={() => modal.abrir()}>
                    <Plus /> Nuevo proveedor
                </Button>
            }
        >
            <BarraTerceros
                filtros={filtros}
                onFiltrar={(query) =>
                    router.visit(index({ query }), { preserveState: true })
                }
            />
            <DataTable
                columnas={columnas(modal.abrir)}
                filas={proveedores.data}
                claveFila={(fila) => fila.id}
                vacio="No se encontraron proveedores."
            />
            <Paginacion pagina={proveedores} />
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={Truck}
                titulo={modal.registro ? 'Editar proveedor' : 'Nuevo proveedor'}
                descripcion={
                    modal.registro?.nombre ??
                    'Con su RUC se completa la razón social'
                }
            >
                <FormularioProveedor
                    proveedor={modal.registro}
                    tipos={tipos}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </Pagina>
    );
}

Proveedores.layout = {
    breadcrumbs: [{ title: 'Proveedores', href: index() }],
};

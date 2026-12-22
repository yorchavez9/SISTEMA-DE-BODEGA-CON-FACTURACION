import { router } from '@inertiajs/react';
import { Pencil, Plus, Truck } from 'lucide-react';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Paginacion } from '@/components/shared/paginacion';
import type { Opcion } from '@/components/shared/seleccion';
import { BarraTerceros, Identidad } from '@/components/terceros/barra-terceros';
import type { FiltrosTerceros } from '@/components/terceros/barra-terceros';
import { FormularioProveedor } from '@/components/terceros/formulario-proveedor';
import type { Proveedor } from '@/components/terceros/formulario-proveedor';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { index } from '@/routes/proveedores';
import type { Paginado } from '@/types/paginacion';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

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
            <AccionesFila>
                <AccionFila
                    etiqueta="Editar"
                    icono={Pencil}
                    onClick={() => editar(fila)}
                    aria-label={`Editar a ${fila.nombre}`}
                />
            </AccionesFila>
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

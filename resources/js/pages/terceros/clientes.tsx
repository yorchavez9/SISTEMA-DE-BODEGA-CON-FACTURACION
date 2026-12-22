import { router } from '@inertiajs/react';
import {
    FileSpreadsheet,
    Pencil,
    Plus,
    UserPlus,
    UserRoundPen,
} from 'lucide-react';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { ImportarExcel } from '@/components/importar-excel';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Paginacion } from '@/components/shared/paginacion';
import type { Opcion } from '@/components/shared/seleccion';
import { BarraTerceros, Identidad } from '@/components/terceros/barra-terceros';
import type { FiltrosTerceros } from '@/components/terceros/barra-terceros';
import { FormularioCliente } from '@/components/terceros/formulario-cliente';
import type { Cliente } from '@/components/terceros/formulario-cliente';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { formatearSoles } from '@/lib/formato';
import { index } from '@/routes/clientes';
import type { Paginado } from '@/types/paginacion';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

const columnas = (editar: (cliente: Cliente) => void): Columna<Cliente>[] => [
    {
        clave: 'nombre',
        titulo: 'Cliente',
        celda: (fila) => <Identidad {...fila} />,
    },
    {
        clave: 'telefono',
        titulo: 'Teléfono',
        celda: (fila) => fila.telefono ?? '—',
        secundaria: true,
    },
    {
        clave: 'direccion',
        titulo: 'Dirección',
        celda: (fila) => (
            <span className="block max-w-64 truncate">
                {fila.direccion ?? '—'}
            </span>
        ),
        secundaria: true,
    },
    {
        clave: 'credito',
        titulo: 'Límite de crédito',
        celda: (fila) =>
            Number(fila.limite_credito) > 0
                ? formatearSoles(fila.limite_credito)
                : 'Al contado',
        numerica: true,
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
    clientes: Paginado<Cliente>;
    filtros: FiltrosTerceros;
    tipos: Opcion[];
};

export default function Clientes({ clientes, filtros, tipos }: Props) {
    const modal = useModal<Cliente>();
    const importacion = useModal();

    return (
        <Pagina
            titulo="Clientes"
            descripcion="A quién le vendes y a quién le fías"
            acciones={
                <>
                    <Button
                        variant="outline"
                        onClick={() => importacion.abrir()}
                    >
                        <FileSpreadsheet /> Cargar desde Excel
                    </Button>
                    <Button onClick={() => modal.abrir()}>
                        <Plus /> Nuevo cliente
                    </Button>
                </>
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
                filas={clientes.data}
                claveFila={(fila) => fila.id}
                vacio="No se encontraron clientes."
            />
            <Paginacion pagina={clientes} />
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={modal.registro ? UserRoundPen : UserPlus}
                titulo={modal.registro ? 'Editar cliente' : 'Nuevo cliente'}
                descripcion={
                    modal.registro?.nombre ??
                    'Con su DNI o RUC se completan sus datos'
                }
            >
                <FormularioCliente
                    cliente={modal.registro}
                    tipos={tipos}
                    onCerrar={modal.cerrar}
                />
            </Modal>
            <Modal
                abierto={importacion.abierto}
                onCerrar={importacion.cerrar}
                icono={FileSpreadsheet}
                amplio
                titulo="Cargar desde Excel"
                descripcion="Clientes nuevos y lo que ya te deben"
            >
                <ImportarExcel tipo="clientes" onCerrar={importacion.cerrar} />
            </Modal>
        </Pagina>
    );
}

Clientes.layout = {
    breadcrumbs: [{ title: 'Clientes', href: index() }],
};

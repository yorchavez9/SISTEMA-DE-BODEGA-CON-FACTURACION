import { router } from '@inertiajs/react';
import { Pencil, Plus, ShieldCheck, ShieldPlus, Trash2 } from 'lucide-react';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { destroy, index } from '@/routes/roles';
import { FormularioRol } from './formulario-rol';
import type { Grupos, Rol } from './formulario-rol';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Props = {
    roles: Rol[];
    totalPermisos: number;
    grupos: Grupos;
};

export default function Roles({ roles, totalPermisos, grupos }: Props) {
    const modal = useModal<Rol>();

    const columnas: Columna<Rol>[] = [
        {
            clave: 'nombre',
            valor: (rol) => rol.nombre,
            titulo: 'Rol',
            celda: (rol) => rol.nombre,
        },
        {
            clave: 'permisos',
            titulo: 'Permisos',
            numerica: true,
            celda: (rol) => `${rol.permisos.length} de ${totalPermisos}`,
        },
        {
            clave: 'usuarios',
            valor: (rol) => rol.usuarios,
            titulo: 'Usuarios',
            numerica: true,
            celda: (rol) => rol.usuarios,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (rol) => (
                <AccionesFila>
                    {rol.editable && (
                        <AccionFila
                            etiqueta="Editar"
                            icono={Pencil}
                            onClick={() => modal.abrir(rol)}
                            aria-label={`Editar el rol ${rol.nombre}`}
                        />
                    )}
                    {rol.eliminable && (
                        <Confirmar
                            titulo={`¿Eliminar el rol ${rol.nombre}?`}
                            detalle="Esta acción no se puede deshacer."
                            accion="Eliminar"
                            onConfirmar={() => router.visit(destroy(rol.id))}
                        >
                            <AccionFila
                                etiqueta="Eliminar"
                                icono={Trash2}
                                tono="peligro"
                                aria-label={`Eliminar el rol ${rol.nombre}`}
                            />
                        </Confirmar>
                    )}
                </AccionesFila>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Roles y permisos"
            descripcion="Qué puede hacer cada tipo de usuario. El Administrador siempre tiene acceso completo."
            acciones={
                <Button onClick={() => modal.abrir()}>
                    <Plus /> Nuevo rol
                </Button>
            }
        >
            <DataTable
                columnas={columnas}
                filas={roles}
                claveFila={(rol) => rol.id}
            />
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={modal.registro ? ShieldCheck : ShieldPlus}
                titulo={
                    modal.registro
                        ? `Editar rol ${modal.registro.nombre}`
                        : 'Nuevo rol'
                }
                descripcion="Elige qué podrán hacer los usuarios con este rol"
            >
                <FormularioRol
                    rol={modal.registro}
                    grupos={grupos}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </Pagina>
    );
}

Roles.layout = {
    breadcrumbs: [{ title: 'Roles y permisos', href: index() }],
};

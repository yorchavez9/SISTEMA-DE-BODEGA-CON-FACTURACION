import { Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
import { create, destroy, edit, index } from '@/routes/roles';

type Rol = {
    id: number;
    nombre: string;
    usuarios: number;
    permisos: number;
    editable: boolean;
    eliminable: boolean;
};

type Props = {
    roles: Rol[];
    totalPermisos: number;
};

export default function Roles({ roles, totalPermisos }: Props) {
    const columnas: Columna<Rol>[] = [
        { clave: 'nombre', titulo: 'Rol', celda: (rol) => rol.nombre },
        {
            clave: 'permisos',
            titulo: 'Permisos',
            numerica: true,
            celda: (rol) => `${rol.permisos} de ${totalPermisos}`,
        },
        {
            clave: 'usuarios',
            titulo: 'Usuarios',
            numerica: true,
            celda: (rol) => rol.usuarios,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (rol) => (
                <>
                    {rol.editable && (
                        <Button variant="ghost" size="sm" asChild>
                            <Link
                                href={edit(rol.id)}
                                aria-label={`Editar el rol ${rol.nombre}`}
                            >
                                Editar
                            </Link>
                        </Button>
                    )}
                    {rol.eliminable && (
                        <Confirmar
                            titulo={`¿Eliminar el rol ${rol.nombre}?`}
                            detalle="Esta acción no se puede deshacer."
                            accion="Eliminar"
                            onConfirmar={() => router.visit(destroy(rol.id))}
                        >
                            <Button
                                variant="ghost"
                                size="sm"
                                aria-label={`Eliminar el rol ${rol.nombre}`}
                            >
                                Eliminar
                            </Button>
                        </Confirmar>
                    )}
                </>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Roles y permisos"
            descripcion="Qué puede hacer cada tipo de usuario. El Administrador siempre tiene acceso completo."
            acciones={
                <Button asChild>
                    <Link href={create()}>
                        <Plus /> Nuevo rol
                    </Link>
                </Button>
            }
        >
            <DataTable
                columnas={columnas}
                filas={roles}
                claveFila={(rol) => rol.id}
            />
        </Pagina>
    );
}

Roles.layout = {
    breadcrumbs: [{ title: 'Roles y permisos', href: index() }],
};

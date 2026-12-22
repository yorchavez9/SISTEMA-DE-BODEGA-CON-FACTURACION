import { router } from '@inertiajs/react';
import { Pencil, Plus, UserPlus, UserRoundPen } from 'lucide-react';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { index } from '@/routes/usuarios';
import type { SucursalResumen } from '@/types/auth';
import type { Paginado } from '@/types/paginacion';
import { FormularioUsuario } from './formulario-usuario';
import type { Usuario } from './formulario-usuario';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Props = {
    usuarios: Paginado<Usuario>;
    filtros: { buscar: string };
    roles: string[];
    sucursales: SucursalResumen[];
    reglasContrasena: string;
};

const columnas = (editar: (usuario: Usuario) => void): Columna<Usuario>[] => [
    {
        clave: 'nombre',
        ordenable: true,
        titulo: 'Nombre',
        celda: (usuario) => usuario.nombre,
    },
    {
        clave: 'correo',
        ordenable: true,
        titulo: 'Correo',
        celda: (usuario) => usuario.correo,
        secundaria: true,
    },
    {
        clave: 'rol',
        titulo: 'Rol',
        celda: (usuario) => usuario.rol ?? '—',
        secundaria: true,
    },
    {
        clave: 'estado',
        titulo: 'Estado',
        celda: (usuario) => (
            <Badge variant={usuario.activo ? 'default' : 'secondary'}>
                {usuario.activo ? 'Activo' : 'Inactivo'}
            </Badge>
        ),
    },
    {
        clave: 'acciones',
        titulo: '',
        numerica: true,
        celda: (usuario) =>
            usuario.editable && (
                <AccionesFila>
                    <AccionFila
                        etiqueta="Editar"
                        icono={Pencil}
                        onClick={() => editar(usuario)}
                        aria-label={`Editar a ${usuario.nombre}`}
                    />
                </AccionesFila>
            ),
    },
];

export default function Usuarios({
    usuarios,
    filtros,
    roles,
    sucursales,
    reglasContrasena,
}: Props) {
    const modal = useModal<Usuario>();

    return (
        <Pagina
            titulo="Usuarios"
            descripcion="Quién puede entrar al sistema y con qué rol"
            acciones={
                <Button onClick={() => modal.abrir()}>
                    <Plus /> Nuevo usuario
                </Button>
            }
        >
            <DataTable
                columnas={columnas(modal.abrir)}
                filas={usuarios.data}
                claveFila={(usuario) => usuario.id}
                vacio="No se encontraron usuarios."
                pagina={usuarios}
                busqueda={{
                    etiqueta: 'Buscar por nombre o correo',
                    valor: filtros.buscar,
                    onBuscar: (buscar) =>
                        router.visit(
                            index({ query: { buscar, orden: ordenElegido() } }),
                            { preserveState: true },
                        ),
                }}
            />
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={modal.registro ? UserRoundPen : UserPlus}
                titulo={modal.registro ? 'Editar usuario' : 'Nuevo usuario'}
                descripcion={
                    modal.registro
                        ? modal.registro.nombre
                        : 'Crea una cuenta para alguien de tu equipo'
                }
            >
                <FormularioUsuario
                    usuario={modal.registro}
                    roles={roles}
                    sucursales={sucursales}
                    reglasContrasena={reglasContrasena}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </Pagina>
    );
}

Usuarios.layout = {
    breadcrumbs: [{ title: 'Usuarios', href: index() }],
};

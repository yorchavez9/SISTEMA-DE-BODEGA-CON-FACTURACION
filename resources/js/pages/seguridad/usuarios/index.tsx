import { Form, Link } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Pagina } from '@/components/shared/pagina';
import { Paginacion } from '@/components/shared/paginacion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, edit, index } from '@/routes/usuarios';
import type { Paginado } from '@/types/paginacion';

type Usuario = {
    id: number;
    nombre: string;
    correo: string;
    rol: string | null;
    activo: boolean;
    editable: boolean;
};

type Props = {
    usuarios: Paginado<Usuario>;
    filtros: { buscar: string };
};

const columnas: Columna<Usuario>[] = [
    {
        clave: 'nombre',
        titulo: 'Nombre',
        celda: (usuario) => usuario.nombre,
    },
    {
        clave: 'correo',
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
                <Button variant="ghost" size="sm" asChild>
                    <Link
                        href={edit(usuario.id)}
                        aria-label={`Editar a ${usuario.nombre}`}
                    >
                        Editar
                    </Link>
                </Button>
            ),
    },
];

export default function Usuarios({ usuarios, filtros }: Props) {
    return (
        <Pagina
            titulo="Usuarios"
            descripcion="Quién puede entrar al sistema y con qué rol"
            acciones={
                <Button asChild>
                    <Link href={create()}>
                        <Plus /> Nuevo usuario
                    </Link>
                </Button>
            }
        >
            <Form {...index.form()} className="mb-4 flex max-w-md gap-2">
                <Input
                    type="search"
                    name="buscar"
                    defaultValue={filtros.buscar}
                    placeholder="Buscar por nombre o correo"
                    aria-label="Buscar por nombre o correo"
                />
                <Button type="submit" variant="outline">
                    <Search /> Buscar
                </Button>
            </Form>
            <DataTable
                columnas={columnas}
                filas={usuarios.data}
                claveFila={(usuario) => usuario.id}
                vacio="No se encontraron usuarios."
            />
            <Paginacion pagina={usuarios} />
        </Pagina>
    );
}

Usuarios.layout = {
    breadcrumbs: [{ title: 'Usuarios', href: index() }],
};

import { Link, router } from '@inertiajs/react';
import { Campo } from '@/components/shared/campo';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatearFecha } from '@/lib/formato';
import { index } from '@/routes/actividad';
import type { Paginado } from '@/types/paginacion';

type Valores = Record<string, unknown> | null;

type Registro = {
    id: number;
    fecha: string;
    usuario: string | null;
    accion: string;
    sobre: string | null;
    antes: Valores;
    despues: Valores;
    ip: string | null;
};

type Filtros = {
    usuario?: string;
    accion?: string;
    desde?: string;
    hasta?: string;
};

type Props = {
    registros: Paginado<Registro>;
    filtros: Filtros;
    usuarios: { id: number; name: string }[];
    acciones: { valor: string; etiqueta: string }[];
};

const TODOS = 'todos';

function mostrar(valor: unknown): string {
    if (typeof valor === 'boolean') {
        return valor ? 'sí' : 'no';
    }

    if (Array.isArray(valor)) {
        return valor.length ? valor.join(', ') : 'ninguno';
    }

    if (typeof valor === 'object' && valor !== null) {
        return Object.values(valor).map(mostrar).join(', ');
    }

    return typeof valor === 'string' || typeof valor === 'number'
        ? String(valor)
        : '—';
}

function Cambios({ antes, despues }: { antes: Valores; despues: Valores }) {
    return (
        <ul className="space-y-0.5 text-muted-foreground">
            {Object.entries(despues ?? {}).map(([campo, valor]) => (
                <li key={campo}>
                    {campo.replaceAll('_', ' ')}:{' '}
                    {antes && `${mostrar(antes[campo])} → `}
                    <span className="text-foreground">{mostrar(valor)}</span>
                </li>
            ))}
        </ul>
    );
}

const columnas: Columna<Registro>[] = [
    {
        clave: 'fecha',
        ordenable: true,
        titulo: 'Fecha',
        celda: (registro) => (
            <span className="whitespace-nowrap">
                {formatearFecha(registro.fecha)}
            </span>
        ),
    },
    {
        clave: 'usuario',
        titulo: 'Usuario',
        celda: (registro) => registro.usuario ?? '—',
    },
    { clave: 'accion', titulo: 'Acción', celda: (registro) => registro.accion },
    {
        clave: 'sobre',
        anchoMaximo: 200,
        titulo: 'Sobre',
        celda: (registro) => registro.sobre ?? '—',
        secundaria: true,
    },
    {
        clave: 'cambios',
        anchoMaximo: 320,
        titulo: 'Cambios',
        celda: (registro) => (
            <Cambios antes={registro.antes} despues={registro.despues} />
        ),
        secundaria: true,
    },
    {
        clave: 'ip',
        titulo: 'IP',
        celda: (registro) => registro.ip ?? '—',
        secundaria: true,
    },
];

export default function Actividad({
    registros,
    filtros,
    usuarios,
    acciones,
}: Props) {
    const filtrar = (cambio: Filtros) => {
        const valores = Object.entries({ ...filtros, ...cambio }).filter(
            ([, valor]) => valor && valor !== TODOS,
        );

        router.get(
            index.url(),
            { ...Object.fromEntries(valores), orden: ordenElegido() },
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    return (
        <Pagina
            titulo="Historial de actividad"
            descripcion="Accesos y cambios de seguridad. No se puede modificar."
        >
            <div className="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                <Campo id="usuario" etiqueta="Usuario">
                    <Select
                        value={filtros.usuario ?? TODOS}
                        onValueChange={(usuario) => filtrar({ usuario })}
                    >
                        <SelectTrigger id="usuario" className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={TODOS}>Todos</SelectItem>
                            {usuarios.map((usuario) => (
                                <SelectItem
                                    key={usuario.id}
                                    value={String(usuario.id)}
                                >
                                    {usuario.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Campo>
                <Campo id="accion" etiqueta="Acción">
                    <Select
                        value={filtros.accion ?? TODOS}
                        onValueChange={(accion) => filtrar({ accion })}
                    >
                        <SelectTrigger id="accion" className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={TODOS}>Todas</SelectItem>
                            {acciones.map((accion) => (
                                <SelectItem
                                    key={accion.valor}
                                    value={accion.valor}
                                >
                                    {accion.etiqueta}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Campo>
                <Campo id="desde" etiqueta="Desde">
                    <Input
                        id="desde"
                        type="date"
                        key={filtros.desde}
                        defaultValue={filtros.desde}
                        onBlur={(e) =>
                            e.target.value !== (filtros.desde ?? '') &&
                            filtrar({ desde: e.target.value })
                        }
                    />
                </Campo>
                <Campo id="hasta" etiqueta="Hasta">
                    <Input
                        id="hasta"
                        type="date"
                        key={filtros.hasta}
                        defaultValue={filtros.hasta}
                        onBlur={(e) =>
                            e.target.value !== (filtros.hasta ?? '') &&
                            filtrar({ hasta: e.target.value })
                        }
                    />
                </Campo>
                <Button variant="outline" asChild>
                    <Link href={index()}>Limpiar</Link>
                </Button>
            </div>
            <DataTable
                columnas={columnas}
                filas={registros.data}
                claveFila={(registro) => registro.id}
                vacio="No hay actividad con esos filtros."
                pagina={registros}
            />
        </Pagina>
    );
}

Actividad.layout = {
    breadcrumbs: [{ title: 'Historial de actividad', href: index() }],
};

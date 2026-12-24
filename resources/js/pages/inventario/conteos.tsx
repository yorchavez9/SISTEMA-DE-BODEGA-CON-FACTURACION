import { useForm, usePage } from '@inertiajs/react';
import { ClipboardList, Eye, Plus } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { formatearFecha } from '@/lib/formato';
import { index as conteos, show, store } from '@/routes/conteos';
import { index as inventario } from '@/routes/inventario';
import type { Paginado } from '@/types/paginacion';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Conteo = {
    id: number;
    nombre: string;
    alcance: string;
    estado: 'abierto' | 'aplicado' | 'cancelado';
    estado_nombre: string;
    usuario: string;
    fecha: string;
    contados: number;
};

const VARIANTES = {
    abierto: 'outline',
    aplicado: 'default',
    cancelado: 'secondary',
} as const;

const TODO = '0';

function FormularioConteo({
    categorias,
    onCerrar,
}: {
    categorias: Opcion[];
    onCerrar: () => void;
}) {
    const sucursal = usePage().props.acceso_sucursales?.activa ?? 0;
    const form = useForm({ categoria: TODO, nota: '' });

    return (
        <Formulario
            procesando={form.processing}
            accion="Empezar a contar"
            onGuardar={() => {
                form.transform(({ categoria, nota }) => ({
                    sucursal_id: sucursal,
                    categoria_id: categoria === TODO ? null : Number(categoria),
                    nota: nota || null,
                }));
                form.submit(store(), { onSuccess: alGuardar(onCerrar) });
            }}
        >
            <Seleccion
                id="categoria"
                etiqueta="Qué vas a contar"
                valor={form.data.categoria}
                opciones={[
                    { valor: TODO, etiqueta: 'Todo el inventario' },
                    ...categorias,
                ]}
                onCambiar={(categoria) => form.setData('categoria', categoria)}
                // El servidor responde por el campo que recibe, no por el del formulario.
                error={
                    (form.errors as Record<string, string | undefined>)
                        .categoria_id
                }
                ayuda="Una categoría incluye sus subcategorías. Puedes contar por partes, un conteo cada vez."
            />
            <Campo
                id="nota"
                etiqueta="Nota (opcional)"
                error={form.errors.nota}
            >
                <Input
                    id="nota"
                    value={form.data.nota}
                    onChange={(e) => form.setData('nota', e.target.value)}
                    maxLength={255}
                    placeholder="Conteo de fin de mes"
                />
            </Campo>
            <p className="rounded-xl bg-muted/50 p-4 text-sm text-muted-foreground">
                Puedes seguir vendiendo mientras cuentas. Al aplicar el conteo
                solo se corrige la diferencia de cada producto contado.
            </p>
        </Formulario>
    );
}

type Props = {
    conteos: Paginado<Conteo>;
    categorias: Opcion[];
    sucursal: string;
};

export default function Conteos({
    conteos: lista,
    categorias,
    sucursal,
}: Props) {
    const modal = useModal();
    const enCurso = lista.data.find(({ estado }) => estado === 'abierto');

    const columnas: Columna<Conteo>[] = [
        {
            clave: 'conteo',
            ordenable: true,
            titulo: 'Conteo',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.nombre}</span>
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {formatearFecha(fila.fecha)} · {fila.usuario}
                    </span>
                </>
            ),
        },
        {
            clave: 'alcance',
            titulo: 'Qué se contó',
            celda: (fila) => fila.alcance,
        },
        {
            clave: 'contados',
            ordenable: true,
            titulo: 'Contados',
            celda: (fila) => fila.contados,
            numerica: true,
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <Badge variant={VARIANTES[fila.estado]}>
                    {fila.estado_nombre}
                </Badge>
            ),
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    {fila.estado === 'abierto' ? (
                        <AccionFila
                            etiqueta="Seguir contando"
                            icono={ClipboardList}
                            tono="principal"
                            href={show(fila.id)}
                            aria-label={`Seguir contando ${fila.nombre}`}
                        />
                    ) : (
                        <AccionFila
                            etiqueta="Ver conteo"
                            icono={Eye}
                            href={show(fila.id)}
                            aria-label={`Ver ${fila.nombre}`}
                        />
                    )}
                </AccionesFila>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Conteo físico"
            descripcion={`Cuenta lo que hay en ${sucursal} y corrige el stock de una vez`}
            acciones={
                <Button onClick={() => modal.abrir()} disabled={!!enCurso}>
                    <Plus /> Nuevo conteo
                </Button>
            }
        >
            {enCurso && (
                <p className="mb-4 panel p-4 text-sm">
                    {enCurso.nombre} está en curso. Termínalo o cancélalo antes
                    de empezar otro.
                </p>
            )}
            <DataTable
                columnas={columnas}
                filas={lista.data}
                claveFila={(fila) => fila.id}
                vacio="Todavía no hay conteos."
                pagina={lista}
            />
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={ClipboardList}
                titulo="Nuevo conteo"
                descripcion={`Inventario de ${sucursal}`}
            >
                <FormularioConteo
                    categorias={categorias}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </Pagina>
    );
}

Conteos.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventario() },
        { title: 'Conteo físico', href: conteos() },
    ],
};

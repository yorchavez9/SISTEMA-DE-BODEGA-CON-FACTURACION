import { useForm } from '@inertiajs/react';
import { Pencil, Plus, Tag, Tags } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { DataTable } from '@/components/shared/data-table';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Seccion } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { index, store, update } from '@/routes/categorias';
import { store as crearMarca, update as guardarMarca } from '@/routes/marcas';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Categoria = {
    id: number;
    parent_id: number | null;
    nombre: string;
    completo: string;
    activo: boolean;
};

type Marca = { id: number; nombre: string };

const NINGUNA = '0';

function FormularioCategoria({
    categoria,
    superiores,
    onCerrar,
}: {
    categoria: Categoria | null;
    superiores: Categoria[];
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        nombre: categoria?.nombre ?? '',
        parent_id: String(categoria?.parent_id ?? ''),
        activo: categoria?.activo ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(categoria ? update(categoria.id) : store(), {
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
                    autoFocus
                    required
                />
            </Campo>
            <Seleccion
                id="parent_id"
                etiqueta="Dentro de"
                valor={data.parent_id || NINGUNA}
                opciones={[
                    { valor: NINGUNA, etiqueta: 'Ninguna: es principal' },
                    ...superiores
                        .filter(({ id }) => id !== categoria?.id)
                        .map(({ id, nombre }) => ({
                            valor: String(id),
                            etiqueta: nombre,
                        })),
                ]}
                onCambiar={(valor) =>
                    setData('parent_id', valor === NINGUNA ? '' : valor)
                }
                error={errors.parent_id}
            />
            <Casilla
                id="activo"
                etiqueta="Categoría activa"
                ayuda="Inactiva, deja de ofrecerse en los productos."
                marcada={data.activo}
                onCambiar={(valor) => setData('activo', valor)}
            />
        </Formulario>
    );
}

function FormularioMarca({
    marca,
    onCerrar,
}: {
    marca: Marca | null;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        nombre: marca?.nombre ?? '',
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(marca ? guardarMarca(marca.id) : crearMarca(), {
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
                    autoFocus
                    required
                />
            </Campo>
        </Formulario>
    );
}

type Props = { categorias: Categoria[]; marcas: Marca[] };

export default function Categorias({ categorias, marcas }: Props) {
    const categoria = useModal<Categoria>();
    const marca = useModal<Marca>();

    return (
        <Pagina
            titulo="Categorías y marcas"
            descripcion="Para ordenar y encontrar tus productos"
        >
            <div className="grid items-start gap-8 lg:grid-cols-2">
                <Seccion
                    titulo="Categorías"
                    acciones={
                        <Button onClick={() => categoria.abrir()}>
                            <Plus /> Nueva categoría
                        </Button>
                    }
                >
                    <DataTable
                        columnas={[
                            {
                                clave: 'nombre',
                                valor: (fila) => fila.completo,
                                titulo: 'Categoría',
                                celda: (fila) => fila.completo,
                            },
                            {
                                clave: 'estado',
                                titulo: 'Estado',
                                celda: (fila) => (
                                    <Estado
                                        activo={fila.activo}
                                        si="Activa"
                                        no="Inactiva"
                                    />
                                ),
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
                                            aria-label={`Editar ${fila.completo}`}
                                            onClick={() =>
                                                categoria.abrir(fila)
                                            }
                                        />
                                    </AccionesFila>
                                ),
                            },
                        ]}
                        filas={categorias}
                        busqueda={{ etiqueta: 'Buscar categoría' }}
                        claveFila={(fila) => fila.id}
                        vacio="Todavía no hay categorías."
                    />
                </Seccion>
                <Seccion
                    titulo="Marcas"
                    acciones={
                        <Button variant="outline" onClick={() => marca.abrir()}>
                            <Plus /> Nueva marca
                        </Button>
                    }
                >
                    <DataTable
                        columnas={[
                            {
                                clave: 'nombre',
                                valor: (fila) => fila.nombre,
                                titulo: 'Marca',
                                celda: (fila) => fila.nombre,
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
                                            aria-label={`Editar ${fila.nombre}`}
                                            onClick={() => marca.abrir(fila)}
                                        />
                                    </AccionesFila>
                                ),
                            },
                        ]}
                        filas={marcas}
                        busqueda={{ etiqueta: 'Buscar marca' }}
                        claveFila={(fila) => fila.id}
                        vacio="Todavía no hay marcas."
                    />
                </Seccion>
            </div>
            <Modal
                abierto={categoria.abierto}
                onCerrar={categoria.cerrar}
                icono={Tags}
                titulo={
                    categoria.registro ? 'Editar categoría' : 'Nueva categoría'
                }
                descripcion="Puede tener un nivel de subcategorías"
            >
                <FormularioCategoria
                    categoria={categoria.registro}
                    superiores={categorias.filter(
                        ({ parent_id }) => parent_id === null,
                    )}
                    onCerrar={categoria.cerrar}
                />
            </Modal>
            <Modal
                abierto={marca.abierto}
                onCerrar={marca.cerrar}
                icono={Tag}
                titulo={marca.registro ? 'Editar marca' : 'Nueva marca'}
                descripcion="El cambio se verá en todos sus productos"
            >
                <FormularioMarca
                    marca={marca.registro}
                    onCerrar={marca.cerrar}
                />
            </Modal>
        </Pagina>
    );
}

Categorias.layout = {
    breadcrumbs: [{ title: 'Categorías y marcas', href: index() }],
};

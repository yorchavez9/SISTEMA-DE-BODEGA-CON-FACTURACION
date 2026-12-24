import { router } from '@inertiajs/react';
import {
    Camera,
    FileSpreadsheet,
    Package,
    Pencil,
    Plus,
    Store,
    Tag,
} from 'lucide-react';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';
import { ImportarExcel } from '@/components/importar-excel';
import { PreciosSucursal } from '@/components/productos/precios-sucursal';
import {
    FormularioFoto,
    ImagenProducto,
} from '@/components/productos/imagen-producto';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearCantidad, formatearSoles } from '@/lib/formato';
import { index } from '@/routes/productos';
import type { Paginado } from '@/types/paginacion';
import { FormularioEtiquetas } from './formulario-etiquetas';
import type { ProductoEtiqueta } from './formulario-etiquetas';
import { FormularioProducto } from './formulario-producto';
import type { OpcionesProducto, Producto } from './formulario-producto';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Filtros = { buscar: string; categoria: string; estado: string };

type Props = OpcionesProducto & {
    productos: Paginado<Producto>;
    filtros: Filtros;
};

export default function Productos({ productos, filtros, ...opciones }: Props) {
    const modal = useModal<Producto>();
    const importacion = useModal();
    const etiquetas = useModal<ProductoEtiqueta[]>();
    const foto = useModal<Producto>();
    const precios = useModal<Producto>();
    const gestiona = usePermisos()('productos.gestionar');

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(
            index({ query: { ...filtros, ...cambio, orden: ordenElegido() } }),
            {
                preserveState: true,
            },
        );

    const columnas: Columna<Producto>[] = [
        {
            clave: 'nombre',
            ordenable: true,
            titulo: 'Producto',
            celda: (fila) => (
                <div className="flex items-center gap-3">
                    {gestiona ? (
                        <button
                            type="button"
                            className="group relative shrink-0 rounded-lg focus-visible:foco"
                            aria-label={`Foto de ${fila.nombre}`}
                            onClick={() => foto.abrir(fila)}
                        >
                            <ImagenProducto
                                src={fila.imagen}
                                nombre=""
                                className="size-11 rounded-lg"
                                icono="size-5"
                            />
                            <span className="absolute inset-0 flex items-center justify-center rounded-lg bg-foreground/50 text-background opacity-0 transition-opacity group-hover:opacity-100">
                                <Camera className="size-4" aria-hidden="true" />
                            </span>
                        </button>
                    ) : (
                        <ImagenProducto
                            src={fila.imagen}
                            nombre=""
                            className="size-11 rounded-lg"
                            icono="size-5"
                        />
                    )}
                    <div className="min-w-0">
                        <span className="font-medium">{fila.nombre}</span>
                        <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                            {[fila.codigo_interno, fila.marca]
                                .filter(Boolean)
                                .join(' · ')}
                        </span>
                    </div>
                </div>
            ),
        },
        {
            clave: 'categoria',
            titulo: 'Categoría',
            celda: (fila) => fila.categoria ?? '—',
            secundaria: true,
        },
        {
            clave: 'unidad',
            titulo: 'Unidad',
            celda: (fila) => fila.unidad,
            secundaria: true,
        },
        {
            clave: 'presentaciones',
            titulo: 'Presentaciones',
            celda: (fila) =>
                fila.presentaciones.map(({ nombre }) => nombre).join(', ') ||
                '—',
            secundaria: true,
        },
        {
            clave: 'precio',
            ordenable: true,
            titulo: 'Precio',
            celda: (fila) => (
                <>
                    {formatearSoles(fila.precio_venta)}
                    {fila.precios_sucursal > 0 && (
                        <span className="block text-xs font-semibold text-primary-texto">
                            Varía por sucursal
                        </span>
                    )}
                    {fila.escalas.map(({ desde, precio }) => (
                        <span
                            key={desde}
                            className="block text-xs text-muted-foreground"
                        >
                            {formatearCantidad(desde)}+ a{' '}
                            {formatearSoles(precio)}
                        </span>
                    ))}
                </>
            ),
            numerica: true,
        },
    ];

    columnas.push({
        clave: 'acciones',
        titulo: '',
        numerica: true,
        celda: (fila) => (
            <AccionesFila>
                {!fila.es_servicio && (
                    <AccionFila
                        etiqueta="Imprimir etiquetas"
                        icono={Tag}
                        onClick={() => etiquetas.abrir([fila])}
                        aria-label={`Etiquetas de ${fila.nombre}`}
                    />
                )}
                {gestiona && (
                    <AccionFila
                        etiqueta="Cambiar foto"
                        icono={Camera}
                        onClick={() => foto.abrir(fila)}
                        aria-label={`Foto de ${fila.nombre}`}
                    />
                )}
                {gestiona && opciones.variasSucursales && (
                    <AccionFila
                        etiqueta="Precios por sucursal"
                        icono={Store}
                        onClick={() => precios.abrir(fila)}
                        aria-label={`Precios por sucursal de ${fila.nombre}`}
                    />
                )}
                {gestiona && (
                    <AccionFila
                        etiqueta="Editar"
                        icono={Pencil}
                        onClick={() => modal.abrir(fila)}
                        aria-label={`Editar ${fila.nombre}`}
                    />
                )}
            </AccionesFila>
        ),
    });

    return (
        <Pagina
            titulo="Productos"
            descripcion={
                opciones.variasSucursales
                    ? 'Catálogo común; cada sucursal puede tener sus precios'
                    : 'Catálogo y precios de venta'
            }
            acciones={
                <>
                    <Button
                        variant="outline"
                        onClick={() => etiquetas.abrir([])}
                    >
                        <Tag /> Imprimir etiquetas
                    </Button>
                    {gestiona && (
                        <>
                            <Button
                                variant="outline"
                                onClick={() => importacion.abrir()}
                            >
                                <FileSpreadsheet /> Cargar desde Excel
                            </Button>
                            <Button onClick={() => modal.abrir()}>
                                <Plus /> Nuevo producto
                            </Button>
                        </>
                    )}
                </>
            }
        >
            <DataTable
                columnas={columnas}
                filas={productos.data}
                claveFila={(fila) => fila.id}
                vacio="No se encontraron productos."
                pagina={productos}

                busqueda={{
                    etiqueta: 'Buscar por nombre o código',
                    valor: filtros.buscar,
                    onBuscar: (buscar) => filtrar({ buscar }),
                }}
                herramientas={
                    <>
                        {' '}
                        <Filtro
                            etiqueta="Categoría"
                            valor={filtros.categoria}
                            opciones={[
                                {
                                    valor: '0',
                                    etiqueta: 'Todas las categorías',
                                },
                                ...opciones.categorias,
                            ]}
                            onCambiar={(categoria) => filtrar({ categoria })}
                        />
                        <Filtro
                            etiqueta="Estado"
                            valor={filtros.estado}
                            opciones={[
                                { valor: 'activos', etiqueta: 'Activos' },
                                { valor: 'inactivos', etiqueta: 'Inactivos' },
                            ]}
                            onCambiar={(estado) => filtrar({ estado })}
                        />
                    </>
                }
            />
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={Package}
                amplio
                titulo={modal.registro ? 'Editar producto' : 'Nuevo producto'}
                descripcion={
                    modal.registro?.nombre ??
                    'Después registra su stock en Inventario'
                }
            >
                <FormularioProducto
                    producto={modal.registro}
                    opciones={opciones}
                    onCerrar={modal.cerrar}
                />
            </Modal>
            <Modal
                abierto={precios.abierto}
                onCerrar={precios.cerrar}
                icono={Store}
                amplio
                titulo="Precios por sucursal"
                descripcion={precios.registro?.nombre ?? ''}
            >
                {precios.registro && (
                    <PreciosSucursal
                        producto={precios.registro.id}
                        onCerrar={precios.cerrar}
                    />
                )}
            </Modal>
            <Modal
                abierto={foto.abierto}
                onCerrar={foto.cerrar}
                icono={Camera}
                titulo="Foto del producto"
                descripcion={foto.registro?.nombre ?? ''}
            >
                {foto.registro && (
                    <FormularioFoto
                        producto={foto.registro}
                        onCerrar={foto.cerrar}
                    />
                )}
            </Modal>
            <Modal
                abierto={importacion.abierto}
                onCerrar={importacion.cerrar}
                icono={FileSpreadsheet}
                amplio
                titulo="Cargar desde Excel"
                descripcion="Productos nuevos, con su stock y su costo"
            >
                <ImportarExcel tipo="productos" onCerrar={importacion.cerrar} />
            </Modal>
            <Modal
                abierto={etiquetas.abierto}
                onCerrar={etiquetas.cerrar}
                icono={Tag}
                amplio
                titulo="Imprimir etiquetas"
                descripcion="Con código de barras, para los productos que no lo traen o para poner el precio"
            >
                <FormularioEtiquetas
                    key={etiquetas.registro?.map(({ id }) => id).join() ?? ''}
                    iniciales={etiquetas.registro ?? []}
                    onCerrar={etiquetas.cerrar}
                />
            </Modal>
        </Pagina>
    );
}

Productos.layout = {
    breadcrumbs: [{ title: 'Productos', href: index() }],
};

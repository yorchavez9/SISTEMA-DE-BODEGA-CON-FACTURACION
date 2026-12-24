import { Link, router, usePoll } from '@inertiajs/react';
import {
    CheckCheck,
    Eye,
    FileCheck2,
    FilePen,
    Send,
    TriangleAlert,
} from 'lucide-react';
import { Vacio } from '@/components/shared/vacio';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import { Filtro } from '@/components/shared/filtros';
import { Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import type { Opcion } from '@/components/shared/seleccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearDia, formatearFecha, formatearSoles } from '@/lib/formato';
import { index, nota, resumen } from '@/routes/comprobantes';
import { index as conexiones } from '@/routes/conexiones';
import type { Paginado } from '@/types/paginacion';
import { DetalleComprobante, FormularioCorreccion } from './detalle';
import type { Comprobante } from './detalle';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

const CADA_MS = 5000;

const EN_CURSO = ['por_emitir', 'emitiendo', 'incierto', 'enviado', 'anulando'];

type Filtros = { buscar: string; filtro: string; fecha: string };

type Resumen = {
    id: number;
    fecha: string;
    creado: string;
    identificador: string | null;
    mensaje: string | null;
    usuario: string | null;
    boletas: number;
    estado: string;
    estado_nombre: string;
};

type Props = {
    comprobantes: Paginado<Comprobante>;
    filtros: Filtros;
    avisos: {
        verificada: boolean;
        pausa: string | null;
        problemas: number;
        demorados: number;
    };
    devoluciones: {
        id: number;
        total: string;
        comprobante: string | null;
        mensaje: string | null;
        puede_emitir: boolean;
    }[];
    por_resumir: { fecha: string; boletas: number; dias: number }[];
    resumenes: Resumen[];
    tipos_doc: Opcion[];
};

export default function Comprobantes({
    comprobantes,
    filtros,
    avisos,
    devoluciones,
    por_resumir,
    resumenes,
    tipos_doc,
}: Props) {
    const conecta = usePermisos()('conexiones.gestionar');
    const detalle = useModal<Comprobante>();
    const correccion = useModal<Comprobante>();
    const resumir = useModal();
    // El detalle abierto sigue los cambios que llegan de SUNAT.
    const abierto =
        comprobantes.data.find(({ id }) => id === detalle.registro?.id) ??
        detalle.registro;

    usePoll(CADA_MS, {
        only: ['comprobantes', 'avisos', 'por_resumir', 'resumenes'],
    });

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(
            index({ query: { ...filtros, ...cambio, orden: ordenElegido() } }),
            {
                preserveState: true,
            },
        );

    const columnas: Columna<Comprobante>[] = [
        {
            clave: 'numero',
            ordenable: true,
            titulo: 'Comprobante',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.nombre}</span>
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {formatearFecha(fila.fecha)}
                    </span>
                </>
            ),
        },
        {
            clave: 'cliente',
            titulo: 'Cliente',
            celda: (fila) => fila.cliente.razon_social,
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <EstadoComprobante
                    estado={fila.estado}
                    nombre={fila.estado_nombre}
                    tono={fila.tono}
                />
            ),
        },
        {
            clave: 'total',
            ordenable: true,
            titulo: 'Total',
            celda: (fila) => formatearSoles(fila.total),
            numerica: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    {fila.acciones.corregir && (
                        <AccionFila
                            etiqueta="Corregir y reenviar"
                            icono={FilePen}
                            tono="principal"
                            aria-label={`Corregir ${fila.nombre}`}
                            onClick={() => correccion.abrir(fila)}
                        />
                    )}
                    <AccionFila
                        etiqueta="Ver detalle"
                        icono={Eye}
                        aria-label={`Ver ${fila.nombre}`}
                        onClick={() => detalle.abrir(fila)}
                    />
                </AccionesFila>
            ),
        },
    ];

    const columnasResumen: Columna<Resumen>[] = [
        {
            clave: 'fecha',
            titulo: 'Boletas del',
            celda: (fila) => (
                <>
                    {formatearDia(fila.fecha)}
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {fila.usuario ?? 'Automático'} ·{' '}
                        {formatearFecha(fila.creado)}
                    </span>
                </>
            ),
        },
        {
            clave: 'boletas',
            titulo: 'Boletas',
            celda: (fila) => fila.boletas,
            numerica: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <span className="whitespace-normal">
                    <EstadoComprobante
                        estado={
                            fila.estado === 'error' ? 'rechazado' : fila.estado
                        }
                        nombre={fila.estado_nombre}
                    />
                    {fila.mensaje && (
                        <span className="mt-0.5 mt-1 block text-[13px] leading-5 text-muted-foreground">
                            {fila.mensaje}
                        </span>
                    )}
                </span>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Comprobantes"
            descripcion="Boletas, facturas y notas de crédito de esta sucursal"
            acciones={
                <Button variant="outline" onClick={() => resumir.abrir()}>
                    <Send /> Resumen diario
                </Button>
            }
        >
            <div className="mb-4 space-y-3 empty:hidden">
                {!avisos.verificada && (
                    <Alert>
                        <TriangleAlert />
                        <AlertDescription>
                            <p>
                                La emisión no está activa: falta verificar la
                                conexión con la API de facturación.{' '}
                                {conecta && (
                                    <Link
                                        href={conexiones()}
                                        className="underline"
                                    >
                                        Ir a Conexiones
                                    </Link>
                                )}
                            </p>
                        </AlertDescription>
                    </Alert>
                )}
                {avisos.pausa && (
                    <Alert variant="destructive">
                        <TriangleAlert />
                        <AlertDescription>
                            Los envíos están en pausa. {avisos.pausa} Se
                            reintenta cada hora, o al probar la conexión en
                            Configuración.
                        </AlertDescription>
                    </Alert>
                )}
                {avisos.problemas > 0 && filtros.filtro !== 'problemas' && (
                    <Alert variant="destructive">
                        <TriangleAlert />
                        <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                            {avisos.problemas === 1
                                ? 'Un comprobante necesita corrección.'
                                : `${avisos.problemas} comprobantes necesitan corrección.`}
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => filtrar({ filtro: 'problemas' })}
                            >
                                Revisar
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}
                {avisos.demorados > 0 && (
                    <Alert variant="destructive">
                        <TriangleAlert />
                        <AlertDescription>
                            {avisos.demorados === 1
                                ? 'Un comprobante lleva'
                                : `${avisos.demorados} comprobantes llevan`}{' '}
                            más de un día sin respuesta de SUNAT.
                        </AlertDescription>
                    </Alert>
                )}
                {por_resumir
                    .filter(({ dias }) => dias < 6)
                    .map(({ fecha, boletas, dias }) => (
                        <Alert key={fecha} variant="destructive">
                            <TriangleAlert />
                            <AlertDescription>
                                {boletas} del {formatearDia(fecha)} sin resumen.{' '}
                                {dias < 0
                                    ? 'El plazo de SUNAT ya venció: consulta con tu contador.'
                                    : `Quedan ${dias} días de plazo.`}
                            </AlertDescription>
                        </Alert>
                    ))}
                {devoluciones.map((devolucion) => (
                    <Alert key={devolucion.id}>
                        <TriangleAlert />
                        <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                            <span>
                                Devolución de {formatearSoles(devolucion.total)}{' '}
                                en {devolucion.comprobante}, sin informar a
                                SUNAT. {devolucion.mensaje}
                            </span>
                            {devolucion.puede_emitir && (
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        router.visit(nota(devolucion.id), {
                                            preserveScroll: true,
                                            preserveState: true,
                                        })
                                    }
                                >
                                    Emitir nota de crédito
                                </Button>
                            )}
                        </AlertDescription>
                    </Alert>
                ))}
            </div>
            <DataTable
                columnas={columnas}
                filas={comprobantes.data}
                claveFila={(fila) => fila.id}
                vacio="No se encontraron comprobantes."
                pagina={comprobantes}

                busqueda={{
                    etiqueta: 'Buscar por número, cliente o venta',
                    valor: filtros.buscar,
                    onBuscar: (buscar) => filtrar({ buscar }),
                }}
                herramientas={
                    <>
                        {' '}
                        <Input
                            type="date"
                            className="w-auto"
                            aria-label="Fecha"
                            value={filtros.fecha}
                            onChange={(e) => filtrar({ fecha: e.target.value })}
                        />
                        <Filtro
                            etiqueta="Estado"
                            valor={filtros.filtro}
                            opciones={[
                                { valor: 'todos', etiqueta: 'Todos' },
                                {
                                    valor: 'problemas',
                                    etiqueta: 'Por corregir',
                                },
                                { valor: 'proceso', etiqueta: 'En proceso' },
                                {
                                    valor: 'resumen',
                                    etiqueta: 'Esperan resumen',
                                },
                                { valor: 'aceptados', etiqueta: 'Aceptados' },
                                { valor: 'anulados', etiqueta: 'Anulados' },
                            ]}
                            onCambiar={(filtro) => filtrar({ filtro })}
                        />
                    </>
                }
            />
            {abierto && (
                <Modal
                    abierto={detalle.abierto}
                    onCerrar={detalle.cerrar}
                    icono={FileCheck2}
                    amplio
                    titulo={abierto.nombre}
                    descripcion={
                        EN_CURSO.includes(abierto.estado)
                            ? 'Se actualiza solo'
                            : abierto.estado_nombre
                    }
                >
                    <DetalleComprobante
                        comprobante={abierto}
                        onCorregir={() => {
                            detalle.cerrar();
                            correccion.abrir(abierto);
                        }}
                    />
                </Modal>
            )}
            {correccion.registro && (
                <Modal
                    abierto={correccion.abierto}
                    onCerrar={correccion.cerrar}
                    icono={FilePen}
                    titulo="Corregir y reintentar"
                    descripcion={correccion.registro.nombre}
                >
                    <FormularioCorreccion
                        comprobante={correccion.registro}
                        tiposDoc={tipos_doc}
                        onCerrar={correccion.cerrar}
                    />
                </Modal>
            )}
            <Modal
                abierto={resumir.abierto}
                onCerrar={resumir.cerrar}
                icono={Send}
                amplio
                titulo="Resumen diario"
                descripcion="Envía juntas las boletas de un día, de todas las sucursales"
            >
                <div className="space-y-5 overflow-y-auto px-6 py-5">
                    {por_resumir.length === 0 ? (
                        <Vacio icono={CheckCheck}>
                            No hay boletas esperando un resumen.
                        </Vacio>
                    ) : (
                        <ul className="divide-y divide-background panel">
                            {por_resumir.map(({ fecha, boletas, dias }) => (
                                <li
                                    key={fecha}
                                    className="flex items-center justify-between gap-4 p-4"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {formatearDia(fecha)}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {boletas === 1
                                                ? 'Una boleta'
                                                : `${boletas} boletas`}
                                        </p>
                                    </div>
                                    <Button
                                        disabled={dias < 0}
                                        aria-label={`Enviar el resumen del ${formatearDia(fecha)}`}
                                        onClick={() =>
                                            router.visit(resumen(), {
                                                data: { fecha },
                                                preserveScroll: true,
                                                preserveState: true,
                                            })
                                        }
                                    >
                                        <Send /> Enviar resumen
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <DataTable
                        columnas={columnasResumen}
                        filas={resumenes}
                        claveFila={(fila) => fila.id}
                        vacio="Todavía no se envió ningún resumen."
                    />
                </div>
            </Modal>
        </Pagina>
    );
}

Comprobantes.layout = {
    breadcrumbs: [{ title: 'Comprobantes', href: index() }],
};

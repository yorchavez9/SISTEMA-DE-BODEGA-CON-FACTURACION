import { router, useForm } from '@inertiajs/react';
import { CalendarX2, PackageX } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearCantidad, formatearDia, formatearSoles } from '@/lib/formato';
import { index as inventario } from '@/routes/inventario';
import { baja } from '@/routes/lotes';
import { index } from '@/routes/vencimientos';
import type { Paginado } from '@/types/paginacion';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Lote = {
    id: number;
    producto: string;
    codigo_interno: string;
    unidad: string;
    decimales: boolean;
    lote: string | null;
    vence_el: string;
    dias: number;
    cantidad: string;
    valor: string | null;
};

type Filtros = { buscar: string; ver: string };

type Resumen = {
    vencidos: number;
    proximos: number;
    valor_vencido: string | null;
    valor_proximo: string | null;
    sin_fecha: number;
};

function Plazo({ dias, aviso }: { dias: number; aviso: number }) {
    if (dias < 0) {
        return (
            <Badge variant="destructive">
                Venció hace {-dias} {-dias === 1 ? 'día' : 'días'}
            </Badge>
        );
    }

    if (dias === 0) {
        return <Badge variant="destructive">Vence hoy</Badge>;
    }

    return (
        <Badge variant={dias <= aviso ? 'aviso' : 'secondary'}>
            En {dias} {dias === 1 ? 'día' : 'días'}
        </Badge>
    );
}

function FormularioBaja({
    lote,
    onCerrar,
}: {
    lote: Lote;
    onCerrar: () => void;
}) {
    const form = useForm({
        cantidad: String(Number(lote.cantidad)),
        motivo: lote.dias < 0 ? 'Vencido' : '',
    });

    return (
        <Formulario
            procesando={form.processing}
            accion="Dar de baja"
            onGuardar={() =>
                form.submit(baja(lote.id), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <dl className="grid grid-cols-2 gap-4 rounded-xl bg-muted/50 p-4 text-sm">
                <div>
                    <dt className="text-muted-foreground">Vence el</dt>
                    <dd className="text-lg font-semibold">
                        {formatearDia(lote.vence_el)}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Quedan en el lote</dt>
                    <dd className="text-lg font-semibold tabular-nums">
                        {formatearCantidad(lote.cantidad)}
                    </dd>
                </div>
            </dl>
            <Campo
                id="cantidad"
                etiqueta={`Cantidad que se retira (${lote.unidad.toLowerCase()})`}
                error={form.errors.cantidad}
            >
                <Input
                    id="cantidad"
                    type="number"
                    min={lote.decimales ? '0.001' : '1'}
                    max={lote.cantidad}
                    step={lote.decimales ? '0.001' : '1'}
                    value={form.data.cantidad}
                    onChange={(e) => form.setData('cantidad', e.target.value)}
                    required
                />
            </Campo>
            <Campo id="motivo" etiqueta="Motivo" error={form.errors.motivo}>
                <Input
                    id="motivo"
                    list="motivos-baja"
                    value={form.data.motivo}
                    onChange={(e) => form.setData('motivo', e.target.value)}
                    maxLength={255}
                    placeholder="Vencido"
                    autoComplete="off"
                    required
                />
                <datalist id="motivos-baja">
                    {['Vencido', 'Dañado', 'Devuelto al proveedor'].map(
                        (motivo) => (
                            <option key={motivo} value={motivo} />
                        ),
                    )}
                </datalist>
            </Campo>
            <p className="text-sm text-muted-foreground">
                Sale del stock solo lo de este lote. Queda en el kardex como una
                salida.
            </p>
        </Formulario>
    );
}

type Props = {
    lotes: Paginado<Lote>;
    filtros: Filtros;
    resumen: Resumen;
    dias: number;
};

export default function Vencimientos({ lotes, filtros, resumen, dias }: Props) {
    const modal = useModal<Lote>();
    const mueve = usePermisos()('inventario.mover');

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(
            index({ query: { ...filtros, ...cambio, orden: ordenElegido() } }),
            {
                preserveState: true,
            },
        );

    const columnas: Columna<Lote>[] = [
        {
            clave: 'producto',
            ordenable: true,
            titulo: 'Producto',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.producto}</span>
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {fila.codigo_interno}
                        {fila.lote && ` · lote ${fila.lote}`}
                    </span>
                </>
            ),
        },
        {
            clave: 'vence',
            ordenable: true,
            titulo: 'Vence el',
            celda: (fila) => (
                <div className="flex flex-wrap items-center gap-2">
                    <span className="tabular-nums">
                        {formatearDia(fila.vence_el)}
                    </span>
                    <Plazo dias={fila.dias} aviso={dias} />
                </div>
            ),
        },
        {
            clave: 'cantidad',
            ordenable: true,
            titulo: 'Quedan',
            celda: (fila) => formatearCantidad(fila.cantidad),
            numerica: true,
        },
    ];

    if (resumen.valor_vencido !== null) {
        columnas.push({
            clave: 'valor',
            ordenable: true,
            titulo: 'Valor al costo',
            celda: (fila) => formatearSoles(fila.valor ?? 0),
            numerica: true,
            secundaria: true,
        });
    }

    if (mueve) {
        columnas.push({
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    <AccionFila
                        etiqueta="Dar de baja"
                        icono={PackageX}
                        tono={fila.dias < 0 ? 'principal' : 'normal'}
                        onClick={() => modal.abrir(fila)}
                        aria-label={`Dar de baja ${fila.producto}, vence el ${formatearDia(fila.vence_el)}`}
                    />
                </AccionesFila>
            ),
        });
    }

    return (
        <Pagina
            titulo="Vencimientos"
            descripcion="Lo que vence en esta sucursal, de lo más próximo a lo más lejano"
        >
            <dl className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                {[
                    ['Vencidos', resumen.vencidos, resumen.valor_vencido],
                    [
                        `Vencen en ${dias} días`,
                        resumen.proximos,
                        resumen.valor_proximo,
                    ],
                ].map(([titulo, cantidad, valor]) => (
                    <div key={String(titulo)} className="panel p-4">
                        <dt className="text-sm text-muted-foreground">
                            {titulo}
                        </dt>
                        <dd className="text-xl font-semibold tabular-nums sm:text-2xl">
                            {cantidad} {cantidad === 1 ? 'lote' : 'lotes'}
                        </dd>
                        {valor !== null && (
                            <dd className="text-sm text-muted-foreground">
                                {formatearSoles(String(valor))} al costo
                            </dd>
                        )}
                    </div>
                ))}
            </dl>
            {resumen.sin_fecha > 0 && (
                <p className="mb-4 panel p-4 text-sm">
                    {resumen.sin_fecha === 1
                        ? '1 producto que controla vencimiento tiene stock sin fecha'
                        : `${resumen.sin_fecha} productos que controlan vencimiento tienen stock sin fecha`}
                    , de antes de activar el control o devuelto. Se vende
                    primero.
                </p>
            )}
            <DataTable
                columnas={columnas}
                filas={lotes.data}
                claveFila={(fila) => fila.id}
                vacio={
                    filtros.ver === 'todos'
                        ? 'No hay lotes con stock. Activa "Controlar vencimiento" en los productos que lo necesiten.'
                        : 'Nada vencido ni por vencer.'
                }
                pagina={lotes}

                busqueda={{
                    etiqueta: 'Buscar por nombre o código',
                    valor: filtros.buscar,
                    onBuscar: (buscar) => filtrar({ buscar }),
                }}
                herramientas={
                    <>
                        {' '}
                        <Filtro
                            etiqueta="Mostrar"
                            valor={filtros.ver}
                            opciones={[
                                {
                                    valor: 'proximos',
                                    etiqueta: `Vencidos y próximos ${dias} días`,
                                },
                                {
                                    valor: 'vencidos',
                                    etiqueta: 'Solo vencidos',
                                },
                                { valor: 'todos', etiqueta: 'Todos los lotes' },
                            ]}
                            onCambiar={(ver) => filtrar({ ver })}
                        />
                    </>
                }
            />
            {modal.registro && (
                <Modal
                    abierto={modal.abierto}
                    onCerrar={modal.cerrar}
                    icono={CalendarX2}
                    titulo="Dar de baja"
                    descripcion={modal.registro.producto}
                >
                    <FormularioBaja
                        key={modal.registro.id}
                        lote={modal.registro}
                        onCerrar={modal.cerrar}
                    />
                </Modal>
            )}
        </Pagina>
    );
}

Vencimientos.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventario() },
        { title: 'Vencimientos', href: index() },
    ],
};

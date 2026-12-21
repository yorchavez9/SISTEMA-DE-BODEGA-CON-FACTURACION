import { Link, usePage } from '@inertiajs/react';
import { CircleDollarSign, TriangleAlert } from 'lucide-react';
import { GraficoColumnas } from '@/components/shared/grafico-columnas';
import { Indicador } from '@/components/shared/indicador';
import { Pagina } from '@/components/shared/pagina';
import { Seccion } from '@/components/shared/seccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { usePermisos } from '@/hooks/use-permisos';
import {
    formatearCantidad,
    formatearDia,
    formatearFecha,
    formatearSoles,
} from '@/lib/formato';
import { dashboard } from '@/routes';
import { index as caja } from '@/routes/caja';
import { index as comprobantes } from '@/routes/comprobantes';
import { index as inventario } from '@/routes/inventario';
import { index as fiados } from '@/routes/fiados';
import { index as vencimientos } from '@/routes/vencimientos';
import { index as vender } from '@/routes/pos';
import { index as reportes } from '@/routes/reportes';

type Panel = {
    ventas: {
        propias: boolean;
        hoy: string;
        cantidad: number;
        mes: string;
    } | null;
    negocio: {
        ingresos: string;
        egresos: string;
        dias: { etiqueta: string; valor: string }[];
        mas_vendidos: { nombre: string; total: string }[];
    } | null;
    cajas:
        | { id: number; nombre: string; usuario: string; desde: string }[]
        | null;
    stock: {
        cantidad: number;
        productos: {
            id: number;
            nombre: string;
            cantidad: string;
            minimo: string;
        }[];
    } | null;
    vencimientos: {
        cantidad: number;
        lotes: {
            id: number;
            producto: string;
            vence_el: string;
            dias: number;
            cantidad: string;
        }[];
    } | null;
    fiados: { clientes: number; monto: string } | null;
    comprobantes: number | null;
};

type DashboardProps = {
    cola: { activa: boolean; ultimo_latido: string | null } | null;
    panel: Panel | null;
    sin_respaldo: boolean;
};

function Aviso({
    texto,
    enlace,
    accion,
}: {
    texto: string;
    enlace?: Parameters<typeof Link>[0]['href'];
    accion?: string;
}) {
    return (
        <Alert variant="destructive">
            <TriangleAlert />
            <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                {texto}
                {enlace && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={enlace}>{accion}</Link>
                    </Button>
                )}
            </AlertDescription>
        </Alert>
    );
}

function MasVendidos({
    productos,
}: {
    productos: { nombre: string; total: string }[];
}) {
    const mayor = Math.max(...productos.map(({ total }) => Number(total)));

    return (
        <ul className="space-y-3">
            {productos.map(({ nombre, total }, posicion) => (
                <li key={posicion}>
                    <div className="flex justify-between gap-3 text-sm">
                        <span className="min-w-0 truncate" title={nombre}>
                            {nombre}
                        </span>
                        <span className="tabular-nums">
                            {formatearSoles(total)}
                        </span>
                    </div>
                    <div
                        className="mt-1 h-2 rounded-r bg-primary"
                        style={{ width: `${(Number(total) / mayor) * 100}%` }}
                    />
                </li>
            ))}
        </ul>
    );
}

export default function Dashboard({
    cola,
    panel,
    sin_respaldo,
}: DashboardProps) {
    const { user } = usePage().props.auth;
    const puede = usePermisos();
    const vacio = 'text-sm text-muted-foreground';

    return (
        <Pagina
            titulo="Inicio"
            descripcion={`Hola, ${user.name}`}
            acciones={
                puede('pos.usar') && (
                    <Button asChild>
                        <Link href={vender()}>
                            <CircleDollarSign /> Vender
                        </Link>
                    </Button>
                )
            }
        >
            <div className="space-y-6">
                {!panel && (
                    <p className={vacio}>
                        Aún no tienes una sucursal asignada. Pide al
                        administrador que te asigne una.
                    </p>
                )}
                <div className="space-y-3 empty:hidden">
                    {cola && !cola.activa && (
                        <Aviso
                            texto={`Los procesos en segundo plano están detenidos: no se envían comprobantes. ${cola.ultimo_latido ? `Última actividad: ${formatearFecha(cola.ultimo_latido)}.` : ''}`}
                        />
                    )}
                    {sin_respaldo && (
                        <Aviso texto="No hay una copia de seguridad reciente. Avisa a quien administra el servidor." />
                    )}
                    {panel?.fiados && (
                        <Aviso
                            texto={
                                panel.fiados.clientes === 1
                                    ? `Un cliente tiene fiados vencidos por ${formatearSoles(panel.fiados.monto)}.`
                                    : `${panel.fiados.clientes} clientes tienen fiados vencidos por ${formatearSoles(panel.fiados.monto)}.`
                            }
                            enlace={fiados({ query: { ver: 'vencidos' } })}
                            accion="Recordar"
                        />
                    )}
                    {!!panel?.comprobantes && (
                        <Aviso
                            texto={
                                panel.comprobantes === 1
                                    ? 'Un comprobante necesita corrección.'
                                    : `${panel.comprobantes} comprobantes necesitan corrección.`
                            }
                            enlace={comprobantes({
                                query: { filtro: 'problemas' },
                            })}
                            accion="Revisar"
                        />
                    )}
                </div>

                {panel?.ventas && (
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <Indicador
                            titulo={
                                panel.ventas.propias
                                    ? 'Mis ventas de hoy'
                                    : 'Ventas de hoy'
                            }
                            valor={formatearSoles(panel.ventas.hoy)}
                            detalle={
                                panel.ventas.cantidad === 1
                                    ? '1 venta'
                                    : `${panel.ventas.cantidad} ventas`
                            }
                        />
                        <Indicador
                            titulo={
                                panel.ventas.propias
                                    ? 'Mis ventas del mes'
                                    : 'Ventas del mes'
                            }
                            valor={formatearSoles(panel.ventas.mes)}
                        />
                        {panel.negocio && (
                            <>
                                <Indicador
                                    titulo="Ingresos de caja hoy"
                                    valor={formatearSoles(
                                        panel.negocio.ingresos,
                                    )}
                                />
                                <Indicador
                                    titulo="Egresos de caja hoy"
                                    valor={formatearSoles(
                                        panel.negocio.egresos,
                                    )}
                                />
                            </>
                        )}
                    </div>
                )}

                {panel?.negocio && (
                    <GraficoColumnas
                        titulo="Ventas de los últimos 14 días"
                        formatear={formatearSoles}
                        puntos={panel.negocio.dias.map((dia) => ({
                            etiqueta: formatearDia(dia.etiqueta),
                            corta: formatearDia(dia.etiqueta).slice(0, 5),
                            valor: dia.valor,
                        }))}
                    />
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    {panel?.negocio && (
                        <div className="rounded-xl border p-4">
                            <Seccion
                                titulo="Más vendidos del mes"
                                acciones={
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link
                                            href={reportes('ventas', {
                                                query: { agrupar: 'producto' },
                                            })}
                                        >
                                            Ver reporte
                                        </Link>
                                    </Button>
                                }
                            >
                                {panel.negocio.mas_vendidos.length > 0 ? (
                                    <MasVendidos
                                        productos={panel.negocio.mas_vendidos}
                                    />
                                ) : (
                                    <p className={vacio}>
                                        Todavía no hay ventas este mes.
                                    </p>
                                )}
                            </Seccion>
                        </div>
                    )}
                    {panel?.stock && (
                        <div className="rounded-xl border p-4">
                            <Seccion
                                titulo={`Por reponer (${panel.stock.cantidad})`}
                                acciones={
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link href={inventario()}>
                                            Ver inventario
                                        </Link>
                                    </Button>
                                }
                            >
                                {panel.stock.productos.length > 0 ? (
                                    <ul className="space-y-2 text-sm">
                                        {panel.stock.productos.map(
                                            (producto) => (
                                                <li
                                                    key={producto.id}
                                                    className="flex justify-between gap-3"
                                                >
                                                    <span className="min-w-0 truncate">
                                                        {producto.nombre}
                                                    </span>
                                                    <span className="shrink-0 text-muted-foreground">
                                                        {Number(
                                                            producto.cantidad,
                                                        ) === 0
                                                            ? 'Agotado'
                                                            : `Quedan ${formatearCantidad(producto.cantidad)}`}{' '}
                                                        · mín.{' '}
                                                        {formatearCantidad(
                                                            producto.minimo,
                                                        )}
                                                    </span>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                ) : (
                                    <p className={vacio}>
                                        Ningún producto está por debajo de su
                                        stock mínimo.
                                    </p>
                                )}
                            </Seccion>
                        </div>
                    )}
                    {panel?.vencimientos && (
                        <div className="rounded-xl border p-4">
                            <Seccion
                                titulo={`Por vencer (${panel.vencimientos.cantidad})`}
                                acciones={
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link href={vencimientos()}>
                                            Ver vencimientos
                                        </Link>
                                    </Button>
                                }
                            >
                                <ul className="space-y-2 text-sm">
                                    {panel.vencimientos.lotes.map((lote) => (
                                        <li
                                            key={lote.id}
                                            className="flex justify-between gap-3"
                                        >
                                            <span className="min-w-0 truncate">
                                                {lote.producto} ·{' '}
                                                {formatearCantidad(
                                                    lote.cantidad,
                                                )}
                                            </span>
                                            <span
                                                className={
                                                    lote.dias <= 0
                                                        ? 'shrink-0 font-medium text-destructive'
                                                        : 'shrink-0 text-muted-foreground'
                                                }
                                            >
                                                {lote.dias < 0
                                                    ? 'Vencido'
                                                    : lote.dias === 0
                                                      ? 'Vence hoy'
                                                      : `En ${lote.dias} ${lote.dias === 1 ? 'día' : 'días'}`}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </Seccion>
                        </div>
                    )}
                    {panel?.cajas && (
                        <div className="rounded-xl border p-4">
                            <Seccion
                                titulo="Cajas abiertas"
                                acciones={
                                    puede('ventas.cobrar') && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            asChild
                                        >
                                            <Link href={caja()}>Ir a Caja</Link>
                                        </Button>
                                    )
                                }
                            >
                                {panel.cajas.length > 0 ? (
                                    <ul className="space-y-2 text-sm">
                                        {panel.cajas.map((abierta) => (
                                            <li key={abierta.id}>
                                                {abierta.nombre} ·{' '}
                                                {abierta.usuario}
                                                <span className="block text-muted-foreground">
                                                    Desde{' '}
                                                    {formatearFecha(
                                                        abierta.desde,
                                                    )}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className={vacio}>
                                        No hay cajas abiertas.
                                    </p>
                                )}
                            </Seccion>
                        </div>
                    )}
                </div>
            </div>
        </Pagina>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Inicio', href: dashboard() }],
};

import type { EstadoGuia } from '@/components/inventario/guia-remision';
import { Ban } from 'lucide-react';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Datos } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    formatearCantidad,
    formatearDia,
    formatearFecha,
    formatearSoles,
} from '@/lib/formato';
import { anular as anularAbono } from '@/routes/abonos';
import { devolver } from '@/routes/ventas';
import type { ComprobanteVenta } from './cobro';
import { AccionFila } from '@/components/shared/accion-fila';

type Detalle = {
    id: number;
    descripcion: string;
    presentacion: string;
    cantidad: string;
    devuelta: string;
    precio_unitario: string;
    descuento: string;
    total: string;
    es_servicio: boolean;
};

type Pago = {
    id: number;
    metodo: string;
    monto: string;
    vuelto: string;
    referencia: string | null;
};

type Abono = {
    id: number;
    metodo: string;
    monto: string;
    referencia: string | null;
    usuario: string;
    fecha: string;
    anulado: boolean;
};

type Devolucion = {
    id: number;
    motivo: string;
    total: string;
    reembolso: string;
    metodo: string | null;
    usuario: string;
    fecha: string;
};

export type Venta = {
    id: number;
    nombre: string;
    es_deuda_anterior: boolean;
    documento: string;
    sin_emitir: boolean;
    comprobante: ComprobanteVenta | null;
    modo_envio: string | null;
    cliente: string | null;
    /** La última guía de remisión del reparto. */
    guia: { nombre: string; estado: EstadoGuia; estado_nombre: string } | null;
    usuario: string;
    fecha: string;
    vence_el: string | null;
    /** La que declara la factura: el cliente la deposita en el Banco de la Nación. */
    detraccion?: {
        codigo: string;
        porcentaje: string;
        monto: string;
        cuenta: string;
    } | null;
    estado: 'pagada' | 'fiada' | 'devuelta' | 'devuelta_parcial' | 'anulada';
    subtotal: string;
    descuento: string;
    impuestos: string;
    icbper: string;
    total: string;
    redondeo: string;
    saldo: string;
    devuelto: string;
    detalles: Detalle[];
    pagos: Pago[];
    abonos: Abono[];
    devoluciones: Devolucion[];
};

const columnasDetalle: Columna<Detalle>[] = [
    {
        clave: 'producto',
        titulo: 'Producto',
        celda: (fila) => (
            <>
                {fila.descripcion}
                <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                    {formatearCantidad(fila.cantidad)} × {fila.presentacion} a{' '}
                    {formatearSoles(fila.precio_unitario)}
                    {Number(fila.descuento) > 0 &&
                        ` · descuento ${formatearSoles(fila.descuento)}`}
                </span>
            </>
        ),
    },
    {
        clave: 'devuelta',
        titulo: 'Devuelto',
        celda: (fila) =>
            Number(fila.devuelta) > 0 ? formatearCantidad(fila.devuelta) : '—',
        numerica: true,
        secundaria: true,
    },
    {
        clave: 'total',
        titulo: 'Total',
        celda: (fila) => formatearSoles(fila.total),
        numerica: true,
    },
];

type Movimiento = {
    clave: string;
    titulo: string;
    detalle: string;
    monto: string;
    abono?: Abono;
};

function movimientosDe(venta: Venta): Movimiento[] {
    return [
        ...venta.pagos.map((pago) => ({
            clave: `pago-${pago.id}`,
            titulo: `Pago en ${pago.metodo}`,
            detalle:
                pago.referencia ??
                (Number(pago.vuelto) > 0
                    ? `Vuelto ${formatearSoles(pago.vuelto)}`
                    : 'Al vender'),
            monto: pago.monto,
        })),
        ...venta.abonos.map((abono) => ({
            clave: `abono-${abono.id}`,
            titulo: `Abono en ${abono.metodo}`,
            detalle: `${formatearFecha(abono.fecha)} · ${abono.usuario}`,
            monto: abono.monto,
            abono,
        })),
        ...venta.devoluciones.map((devolucion) => ({
            clave: `devolucion-${devolucion.id}`,
            titulo: `Devolución: ${devolucion.motivo}`,
            detalle: `${formatearFecha(devolucion.fecha)} · ${devolucion.usuario} · ${
                Number(devolucion.reembolso) > 0
                    ? `se entregó ${formatearSoles(devolucion.reembolso)} en ${devolucion.metodo}`
                    : 'sin entregar dinero'
            }`,
            monto: `-${devolucion.total}`,
        })),
    ];
}

export function DetalleVenta({
    venta,
    puedeAnular,
}: {
    venta: Venta;
    puedeAnular: boolean;
}) {
    const columnas: Columna<Movimiento>[] = [
        {
            clave: 'titulo',
            titulo: 'Movimiento',
            celda: (fila) => (
                <span className="whitespace-normal">
                    {fila.titulo}
                    <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                        {fila.detalle}
                    </span>
                </span>
            ),
        },
        {
            clave: 'monto',
            titulo: 'Monto',
            celda: (fila) => formatearSoles(fila.monto),
            numerica: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: ({ abono }) =>
                abono?.anulado
                    ? 'Anulado'
                    : abono &&
                      puedeAnular &&
                      Number(venta.devuelto) === 0 && (
                          <Confirmar
                              titulo="¿Anular el abono?"
                              detalle={`${formatearSoles(abono.monto)} saldrán de tu caja y ${venta.cliente ?? 'el cliente'} los volverá a deber.`}
                              accion="Anular abono"
                              onConfirmar={() =>
                                  router.visit(anularAbono(abono.id), {
                                      preserveScroll: true,
                                      preserveState: true,
                                  })
                              }
                          >
                              <AccionFila
                                  etiqueta="Anular abono"
                                  icono={Ban}
                                  tono="peligro"
                              />
                          </Confirmar>
                      ),
        },
    ];
    const opcional = (etiqueta: string, monto: string): [string, string][] =>
        Number(monto) > 0 ? [[etiqueta, formatearSoles(monto)]] : [];

    return (
        <div className="space-y-5 overflow-y-auto p-6">
            <Datos
                filas={[
                    ['Fecha', formatearFecha(venta.fecha)],
                    ['Atendió', venta.usuario],
                    ['Cliente', venta.cliente ?? 'Sin cliente'],
                    [
                        'Documento',
                        venta.comprobante
                            ? `${venta.comprobante.nombre} · ${venta.comprobante.estado_nombre}`
                            : venta.sin_emitir
                              ? `${venta.documento}, sin emitir`
                              : venta.documento,
                    ],
                    ...(venta.modo_envio
                        ? [['Envío', venta.modo_envio] as [string, string]]
                        : []),
                    ...(venta.es_deuda_anterior
                        ? []
                        : ([
                              ['Subtotal', formatearSoles(venta.subtotal)],
                              ['Impuestos', formatearSoles(venta.impuestos)],
                          ] as [string, string][])),
                    ...opcional('ICBPER', venta.icbper),
                    ...opcional('Descuento incluido', venta.descuento),
                    ['Total', formatearSoles(venta.total)],
                    ...opcional('Redondeo a su favor', venta.redondeo),
                    ...(venta.detraccion
                        ? [
                              [
                                  `Detracción ${Number(venta.detraccion.porcentaje)} %`,
                                  `${formatearSoles(venta.detraccion.monto)}, a la cuenta ${venta.detraccion.cuenta}`,
                              ] as [string, string],
                          ]
                        : []),
                    ...opcional(
                        venta.es_deuda_anterior ? 'Anulado' : 'Devuelto',
                        venta.devuelto,
                    ),
                    ...opcional('Falta pagar', venta.saldo),
                    ...(venta.vence_el && Number(venta.saldo) > 0
                        ? [
                              ['Vence', formatearDia(venta.vence_el)] as [
                                  string,
                                  string,
                              ],
                          ]
                        : []),
                ]}
            />
            {!venta.es_deuda_anterior && (
                <DataTable
                    columnas={columnasDetalle}
                    filas={venta.detalles}
                    claveFila={(fila) => fila.id}
                />
            )}
            <DataTable
                columnas={columnas}
                filas={movimientosDe(venta)}
                claveFila={(fila) => fila.clave}
                vacio="Todavía no hay pagos."
            />
        </div>
    );
}

export function FormularioDevolucion({
    venta,
    metodos,
    onCerrar,
}: {
    venta: Venta;
    metodos: { id: number; nombre: string }[];
    onCerrar: () => void;
}) {
    const pendientes = venta.detalles
        .map((detalle) => ({
            ...detalle,
            // En milésimas: la resta de decimales dejaría residuos.
            quedan:
                Math.round(
                    (Number(detalle.cantidad) - Number(detalle.devuelta)) *
                        1000,
                ) / 1000,
        }))
        .filter(({ quedan }) => quedan > 0);
    const [cantidades, setCantidades] = useState<Record<number, string>>({});
    const [malogrado, setMalogrado] = useState(false);
    // Si entró por un solo medio, por ahí mismo se devuelve: se propone.
    const medios = new Set([
        ...venta.pagos.map(({ metodo }) => metodo),
        ...venta.abonos.map(({ metodo }) => metodo),
    ]);
    const unico =
        medios.size === 1
            ? metodos.find(({ nombre }) => medios.has(nombre))
            : undefined;
    const form = useForm({
        motivo: '',
        metodo_pago_id: unico ? String(unico.id) : '',
    });
    const errores = form.errors as Record<string, string | undefined>;

    const valor = pendientes.reduce(
        (suma, { id, total, cantidad }) =>
            suma +
            (Number(total) * Number(cantidades[id] || 0)) / Number(cantidad),
        0,
    );
    // Primero baja la deuda; solo el resto se entrega.
    const hayReembolso = valor > Number(venta.saldo);

    const guardar = () => {
        form.transform((datos) => ({
            ...datos,
            lineas: pendientes
                .filter(({ id }) => Number(cantidades[id] || 0) > 0)
                .map(({ id }) => ({
                    detalle_id: id,
                    cantidad: cantidades[id],
                    reingresa: !malogrado,
                })),
        }));
        form.submit(devolver(venta.id), {
            preserveScroll: true,
            onSuccess: alGuardar(onCerrar),
        });
    };

    return (
        <Formulario
            procesando={form.processing}
            accion="Registrar devolución"
            onGuardar={guardar}
        >
            <div className="flex items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">
                    ¿Cuánto devuelve de cada producto?
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        setCantidades(
                            Object.fromEntries(
                                pendientes.map(({ id, quedan }) => [
                                    id,
                                    String(quedan),
                                ]),
                            ),
                        )
                    }
                >
                    Devolver todo
                </Button>
            </div>
            <ul className="divide-y divide-background panel">
                {pendientes.map(({ id, descripcion, presentacion, quedan }) => (
                    <li
                        key={id}
                        className="flex items-center justify-between gap-4 p-3"
                    >
                        <div className="min-w-0">
                            <p className="truncate font-medium">
                                {descripcion}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Hasta {formatearCantidad(quedan)} ·{' '}
                                {presentacion}
                            </p>
                        </div>
                        <Input
                            type="number"
                            className="w-28 text-right"
                            aria-label={`Cantidad devuelta de ${descripcion}`}
                            min="0"
                            max={quedan}
                            step="any"
                            value={cantidades[id] ?? ''}
                            onChange={(e) =>
                                setCantidades({
                                    ...cantidades,
                                    [id]: e.target.value,
                                })
                            }
                        />
                    </li>
                ))}
            </ul>
            <InputError message={errores.lineas} />
            <Casilla
                id="malogrado"
                etiqueta="Los productos volvieron malogrados"
                ayuda="No regresarán al stock."
                marcada={malogrado}
                onCambiar={setMalogrado}
            />
            <Campo id="motivo" etiqueta="Motivo" error={errores.motivo}>
                <Input
                    id="motivo"
                    value={form.data.motivo}
                    onChange={(e) => form.setData('motivo', e.target.value)}
                    maxLength={255}
                    placeholder="Producto vencido"
                    required
                />
            </Campo>
            {hayReembolso && (
                <Seleccion
                    id="metodo_pago_id"
                    etiqueta="Cómo se devuelve el dinero"
                    valor={form.data.metodo_pago_id}
                    opciones={metodos.map(({ id, nombre }) => ({
                        valor: String(id),
                        etiqueta: nombre,
                    }))}
                    onCambiar={(id) => form.setData('metodo_pago_id', id)}
                    error={errores.metodo_pago_id}
                    ayuda="Sale de tu caja o, si no tienes una abierta, de la que cobró."
                />
            )}
            <p className="flex items-end justify-between rounded-xl bg-muted/50 p-4">
                <span className="text-sm text-muted-foreground">
                    Valor devuelto
                    {Number(venta.saldo) > 0 &&
                        `, primero contra la deuda de ${formatearSoles(venta.saldo)}`}
                </span>
                <span className="text-2xl font-semibold tabular-nums">
                    {formatearSoles(valor)}
                </span>
            </p>
        </Formulario>
    );
}

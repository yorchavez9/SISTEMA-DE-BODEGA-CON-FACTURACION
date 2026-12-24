import { router, useForm } from '@inertiajs/react';
import { Eye, HandCoins, MessageCircle, NotebookText } from 'lucide-react';
import { CamposPago } from '@/components/campos-pago';
import type { Metodo } from '@/components/campos-pago';
import { Campo } from '@/components/shared/campo';
import { DataTable, ordenElegido } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Pagina } from '@/components/shared/pagina';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { formatearDia, formatearFecha, formatearSoles } from '@/lib/formato';
import { abonar, index } from '@/routes/fiados';
import type { Paginado } from '@/types/paginacion';
import { Recordatorio } from './recordatorio';
import type { DeudorRecordable } from './recordatorio';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Deuda = {
    id: number;
    nombre: string;
    sucursal: string;
    fecha: string;
    total: string;
    saldo: string;
    vence_el: string | null;
    vencida: boolean;
};

type Deudor = DeudorRecordable & {
    limite_credito: string;
    ventas: Deuda[];
    recordado: { fecha: string; canal: string } | null;
};

const columnasDeuda: Columna<Deuda>[] = [
    {
        clave: 'venta',
        titulo: 'Venta',
        celda: (fila) => (
            <>
                {fila.nombre}
                <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                    {fila.sucursal} · {formatearFecha(fila.fecha)}
                </span>
            </>
        ),
    },
    {
        clave: 'vence',
        titulo: 'Vence',
        celda: (fila) => (
            <>
                {fila.vence_el && formatearDia(fila.vence_el)}
                {fila.vencida && (
                    <Badge variant="destructive" className="ml-2">
                        Vencida
                    </Badge>
                )}
            </>
        ),
    },
    {
        clave: 'total',
        titulo: 'Total',
        celda: (fila) => formatearSoles(fila.total),
        numerica: true,
        secundaria: true,
    },
    {
        clave: 'saldo',
        titulo: 'Debe',
        celda: (fila) => formatearSoles(fila.saldo),
        numerica: true,
    },
];

function FormularioAbono({
    cliente,
    metodos,
    onCerrar,
}: {
    cliente: Deudor;
    metodos: Metodo[];
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        monto: cliente.deuda,
        // Casi todos los abonos llegan en efectivo, como en el punto de venta.
        metodo_pago_id: String(
            metodos.find(({ efectivo }) => efectivo)?.id ?? '',
        ),
        referencia: '',
    });

    return (
        <Formulario
            procesando={processing}
            accion="Registrar abono"
            onGuardar={() =>
                submit(abonar(cliente.id), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="monto"
                etiqueta="Monto (S/)"
                error={errors.monto}
                ayuda={`Debe ${formatearSoles(cliente.deuda)}. Se paga primero lo más antiguo.`}
            >
                <Input
                    id="monto"
                    type="number"
                    min="0.01"
                    max={cliente.deuda}
                    step="0.01"
                    value={data.monto}
                    onChange={(e) => setData('monto', e.target.value)}
                    autoFocus
                    required
                />
            </Campo>
            <CamposPago
                metodos={metodos}
                metodo={data.metodo_pago_id}
                referencia={data.referencia}
                errores={errors}
                onCambiar={(cambio) =>
                    setData((actual) => ({ ...actual, ...cambio }))
                }
            />
        </Formulario>
    );
}

type Filtros = { buscar: string; ver: string };

/** Hace cuánto, en palabras: "hoy", "ayer", "hace 3 días". */
function haceCuanto(fecha: string): string {
    const dias = Math.floor(
        (new Date().setHours(0, 0, 0, 0) -
            new Date(fecha).setHours(0, 0, 0, 0)) /
            86_400_000,
    );

    return dias <= 0 ? 'hoy' : dias === 1 ? 'ayer' : `hace ${dias} días`;
}

type Props = {
    clientes: Paginado<Deudor>;
    filtros: Filtros;
    negocio: string;
    plantilla: string;
    resumen: { deuda: string; vencido: string };
    metodos: Metodo[];
};

export default function Fiados({
    clientes,
    filtros,
    resumen,
    metodos,
    negocio,
    plantilla,
}: Props) {
    const detalle = useModal<Deudor>();
    const abono = useModal<Deudor>();
    const recordatorio = useModal<Deudor>();

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(
            index({ query: { ...filtros, ...cambio, orden: ordenElegido() } }),
            {
                preserveState: true,
            },
        );

    const columnas: Columna<Deudor>[] = [
        {
            clave: 'cliente',
            ordenable: true,
            titulo: 'Cliente',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.nombre}</span>
                    {fila.telefono && (
                        <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                            {fila.telefono}
                        </span>
                    )}
                </>
            ),
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <>
                    {fila.ventas.some(({ vencida }) => vencida) ? (
                        <Badge variant="destructive">Vencido</Badge>
                    ) : (
                        <Badge variant="outline">Al día</Badge>
                    )}
                    {fila.recordado && (
                        <span className="block text-xs text-muted-foreground">
                            Recordado {haceCuanto(fila.recordado.fecha)},{' '}
                            {fila.recordado.canal}
                        </span>
                    )}
                </>
            ),
        },
        {
            clave: 'limite',
            ordenable: true,
            titulo: 'Límite',
            celda: (fila) => formatearSoles(fila.limite_credito),
            numerica: true,
            secundaria: true,
        },
        {
            clave: 'deuda',
            ordenable: true,
            titulo: 'Debe',
            celda: (fila) => formatearSoles(fila.deuda),
            numerica: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    <AccionFila
                        etiqueta="Abonar"
                        icono={HandCoins}
                        tono="principal"
                        aria-label={`Abonar a la deuda de ${fila.nombre}`}
                        onClick={() => abono.abrir(fila)}
                    />
                    <AccionFila
                        etiqueta="Recordar por WhatsApp"
                        icono={MessageCircle}
                        aria-label={`Recordar a ${fila.nombre}`}
                        onClick={() => recordatorio.abrir(fila)}
                    />
                    <AccionFila
                        etiqueta="Ver deudas"
                        icono={Eye}
                        aria-label={`Ver deudas de ${fila.nombre}`}
                        onClick={() => detalle.abrir(fila)}
                    />
                </AccionesFila>
            ),
        },
    ];

    return (
        <Pagina
            titulo="Fiados"
            descripcion="Lo que deben tus clientes en todas las sucursales"
        >
            <dl className="mb-6 grid gap-3 sm:grid-cols-2">
                {[
                    ['Por cobrar', resumen.deuda],
                    ['Vencido', resumen.vencido],
                ].map(([titulo, valor]) => (
                    <div key={titulo} className="panel p-4">
                        <dt className="text-sm text-muted-foreground">
                            {titulo}
                        </dt>
                        <dd className="text-2xl font-semibold tabular-nums">
                            {formatearSoles(valor)}
                        </dd>
                    </div>
                ))}
            </dl>
            <DataTable
                columnas={columnas}
                filas={clientes.data}
                claveFila={(fila) => fila.id}
                vacio={
                    filtros.ver === 'todos'
                        ? 'Nadie debe nada.'
                        : 'Nadie con ese filtro.'
                }
                pagina={clientes}

                busqueda={{
                    etiqueta: 'Buscar cliente',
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
                                    valor: 'todos',
                                    etiqueta: 'Todos los que deben',
                                },
                                {
                                    valor: 'vencidos',
                                    etiqueta: 'Con deuda vencida',
                                },
                                {
                                    valor: 'por_vencer',
                                    etiqueta: 'Vencen esta semana',
                                },
                            ]}
                            onCambiar={(ver) => filtrar({ ver })}
                        />
                    </>
                }
            />
            {detalle.registro && (
                <Modal
                    abierto={detalle.abierto}
                    onCerrar={detalle.cerrar}
                    icono={NotebookText}
                    amplio
                    titulo={detalle.registro.nombre}
                    descripcion={`Debe ${formatearSoles(detalle.registro.deuda)}`}
                >
                    <div className="overflow-y-auto p-6">
                        <DataTable
                            columnas={columnasDeuda}
                            filas={detalle.registro.ventas}
                            claveFila={(fila) => fila.id}
                        />
                    </div>
                </Modal>
            )}
            {abono.registro && (
                <Modal
                    abierto={abono.abierto}
                    onCerrar={abono.cerrar}
                    icono={HandCoins}
                    titulo="Registrar abono"
                    descripcion={abono.registro.nombre}
                >
                    <FormularioAbono
                        cliente={abono.registro}
                        metodos={metodos}
                        onCerrar={abono.cerrar}
                    />
                </Modal>
            )}
            {recordatorio.registro && (
                <Modal
                    abierto={recordatorio.abierto}
                    onCerrar={recordatorio.cerrar}
                    icono={MessageCircle}
                    titulo="Recordar el pago"
                    descripcion={`${recordatorio.registro.nombre} · debe ${formatearSoles(recordatorio.registro.deuda)}`}
                >
                    <Recordatorio
                        key={recordatorio.registro.id}
                        cliente={recordatorio.registro}
                        negocio={negocio}
                        plantilla={plantilla}
                    />
                </Modal>
            )}
        </Pagina>
    );
}

Fiados.layout = {
    breadcrumbs: [{ title: 'Fiados', href: index() }],
};

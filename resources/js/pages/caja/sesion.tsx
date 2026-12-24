import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Diferencia } from '@/components/caja/diferencia';
import type { Turno } from '@/components/caja/formularios';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Pagina } from '@/components/shared/pagina';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Button } from '@/components/ui/button';
import { formatearFecha, formatearSoles } from '@/lib/formato';
import { index } from '@/routes/caja';
import type { Paginado } from '@/types/paginacion';

type Total = { nombre: string; monto: string };

type Movimiento = {
    id: number;
    tipo: string;
    metodo: string;
    concepto: string;
    usuario: string;
    fecha: string;
    /** Null mientras la caja está abierta y quien la ve es quien la cuenta. */
    monto: string | null;
};

type Props = {
    sesion: Turno & {
        arqueo: Record<string, number> | null;
        motivo_diferencia: string | null;
        cerrada_por: string | null;
    };
    denominaciones: string[];
    totales: { efectivo: Total[]; otros: Total[] } | null;
    movimientos: Paginado<Movimiento>;
};

const columnas: Columna<Movimiento>[] = [
    {
        clave: 'concepto',
        ordenable: true,
        titulo: 'Movimiento',
        celda: (fila) => (
            <span className="whitespace-normal">
                {fila.concepto}
                <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                    {fila.tipo} · {formatearFecha(fila.fecha)} · {fila.usuario}
                </span>
            </span>
        ),
    },
    {
        clave: 'metodo',
        titulo: 'Método',
        celda: (fila) => fila.metodo,
        secundaria: true,
    },
    {
        clave: 'monto',
        ordenable: true,
        titulo: 'Monto',
        celda: (fila) =>
            fila.monto === null ? (
                <span
                    className="text-muted-foreground"
                    title="Se ve al cerrar la caja"
                >
                    —
                </span>
            ) : (
                formatearSoles(fila.monto)
            ),
        numerica: true,
    },
];

function Cuenta({ filas, total }: { filas: Total[]; total?: Total }) {
    return (
        <dl className="panel">
            {filas.map(({ nombre, monto }) => (
                <div
                    key={nombre}
                    className="flex justify-between gap-4 border-b border-background px-4 py-2.5 last:border-b-0"
                >
                    <dt className="text-muted-foreground">{nombre}</dt>
                    <dd className="tabular-nums">{formatearSoles(monto)}</dd>
                </div>
            ))}
            {total && (
                <div className="flex justify-between gap-4 rounded-b-xl bg-muted/50 px-4 py-3 font-semibold">
                    <dt>{total.nombre}</dt>
                    <dd className="tabular-nums">
                        {formatearSoles(total.monto)}
                    </dd>
                </div>
            )}
        </dl>
    );
}

export default function SesionDeCaja({
    sesion,
    denominaciones,
    totales,
    movimientos,
}: Props) {
    const arqueo = denominaciones
        .filter((valor) => sesion.arqueo?.[valor])
        .map((valor) => {
            const cantidad = sesion.arqueo?.[valor] ?? 0;

            return {
                nombre: `${cantidad} × S/ ${valor}`,
                monto: String(
                    (Math.round(Number(valor) * 100) * cantidad) / 100,
                ),
            };
        });

    return (
        <Pagina
            titulo={sesion.caja}
            descripcion={`Turno de ${sesion.usuario}`}
            acciones={
                <Button variant="outline" asChild>
                    <Link href={index()}>
                        <ArrowLeft /> Volver a Caja
                    </Link>
                </Button>
            }
        >
            <div className="space-y-8">
                <Datos
                    filas={[
                        ['Abierta', formatearFecha(sesion.abierta_at)],
                        [
                            'Cerrada',
                            sesion.cerrada_at
                                ? `${formatearFecha(sesion.cerrada_at)}, por ${sesion.cerrada_por}`
                                : 'Sigue abierta',
                        ],
                        ...(sesion.diferencia === null
                            ? []
                            : [
                                  [
                                      'Resultado',
                                      <Diferencia
                                          key="diferencia"
                                          monto={sesion.diferencia}
                                      />,
                                  ] as [string, React.ReactNode],
                              ]),
                        ...(sesion.motivo_diferencia
                            ? [
                                  ['Motivo', sesion.motivo_diferencia] as [
                                      string,
                                      string,
                                  ],
                              ]
                            : []),
                    ]}
                />
                {totales && (
                    <div className="grid items-start gap-8 lg:grid-cols-3">
                        <Seccion titulo="Efectivo">
                            <Cuenta
                                filas={[
                                    {
                                        nombre: 'Efectivo inicial',
                                        monto: sesion.monto_apertura,
                                    },
                                    ...totales.efectivo,
                                ]}
                                total={{
                                    nombre: 'Debe haber',
                                    monto: sesion.esperado ?? '0',
                                }}
                            />
                        </Seccion>
                        {sesion.efectivo_contado !== null && (
                            <Seccion titulo="Conteo">
                                <Cuenta
                                    filas={arqueo}
                                    total={{
                                        nombre: 'Contado',
                                        monto: sesion.efectivo_contado,
                                    }}
                                />
                            </Seccion>
                        )}
                        {totales.otros.length > 0 && (
                            <Seccion titulo="Otros métodos">
                                <Cuenta filas={totales.otros} />
                            </Seccion>
                        )}
                    </div>
                )}
                <Seccion titulo="Movimientos">
                    <DataTable
                        columnas={columnas}
                        filas={movimientos.data}
                        claveFila={(fila) => fila.id}
                        vacio="Todavía no hay movimientos."
                        pagina={movimientos}
                    />
                </Seccion>
            </div>
        </Pagina>
    );
}

SesionDeCaja.layout = {
    breadcrumbs: [{ title: 'Caja', href: index() }],
};

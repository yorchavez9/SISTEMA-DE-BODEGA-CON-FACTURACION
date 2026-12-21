import { Check, FileText, Plus, Printer, UserX } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Campo } from '@/components/shared/campo';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import { Formulario } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    formatearCantidad,
    formatearFecha,
    formatearSoles,
} from '@/lib/formato';
import { ErrorHttp, pedir } from '@/lib/http';
import { clientes as buscarClientes } from '@/routes/pos';
import { comprobante as consultarComprobante, pdf } from '@/routes/ventas';
import { aCentimos, brutoDe, presentacionDe, totalDe } from './carrito';
import type { ClientePos, Linea } from './carrito';
import type { ComprobanteVenta, VentaHecha } from './cobro';

const UNIDAD = '0';

export function ElegirCliente({
    elegido,
    creaClientes,
    onNuevo,
    onElegir,
}: {
    elegido: ClientePos | null;
    creaClientes: boolean;
    onNuevo: () => void;
    onElegir: (cliente: ClientePos | null) => void;
}) {
    const [texto, setTexto] = useState('');
    const [clientes, setClientes] = useState<ClientePos[] | null>(null);
    const [fallo, setFallo] = useState('');

    useEffect(() => {
        const control = new AbortController();
        const espera = setTimeout(() => {
            pedir<ClientePos[]>(
                buscarClientes({ query: { texto: texto.trim() } }),
                undefined,
                control.signal,
            )
                .then((encontrados) => {
                    setClientes(encontrados);
                    setFallo('');
                })
                .catch((error: unknown) => {
                    if (!control.signal.aborted) {
                        setFallo(
                            error instanceof ErrorHttp
                                ? error.message
                                : 'No se pudo buscar.',
                        );
                    }
                });
        }, 200);

        return () => {
            clearTimeout(espera);
            control.abort();
        };
    }, [texto]);

    return (
        <div className="flex min-h-0 flex-col gap-4 p-6">
            <div className="flex gap-2">
                <Input
                    type="search"
                    aria-label="Buscar cliente"
                    placeholder="Nombre, documento o teléfono"
                    value={texto}
                    onChange={(e) => setTexto(e.target.value)}
                    autoComplete="off"
                    autoFocus
                />
                {creaClientes && (
                    <Button type="button" variant="outline" onClick={onNuevo}>
                        <Plus /> Nuevo cliente
                    </Button>
                )}
            </div>
            {fallo && (
                <p role="alert" className="text-sm text-destructive">
                    {fallo}
                </p>
            )}
            <ul className="min-h-0 divide-y overflow-y-auto rounded-xl border">
                {elegido && (
                    <li>
                        <button
                            type="button"
                            className="flex w-full items-center gap-2 p-3 text-left hover:bg-accent focus-visible:bg-accent"
                            onClick={() => onElegir(null)}
                        >
                            <UserX className="size-4" /> Vender sin cliente
                        </button>
                    </li>
                )}
                {clientes === null && !fallo && (
                    <li className="flex justify-center p-6">
                        <Spinner />
                    </li>
                )}
                {clientes?.length === 0 && (
                    <li className="p-6 text-center text-sm text-muted-foreground">
                        Ningún cliente coincide.
                    </li>
                )}
                {clientes?.map((cliente) => (
                    <li key={cliente.id}>
                        <button
                            type="button"
                            className="flex w-full items-center justify-between gap-4 p-3 text-left hover:bg-accent focus-visible:bg-accent"
                            onClick={() => onElegir(cliente)}
                        >
                            <span>
                                {cliente.nombre}
                                <span className="block text-sm text-muted-foreground">
                                    {cliente.num_doc
                                        ? `${cliente.tipo_nombre} ${cliente.num_doc}`
                                        : 'Sin documento'}
                                </span>
                            </span>
                            {Number(cliente.credito) > 0 && (
                                <span className="shrink-0 text-sm text-muted-foreground tabular-nums">
                                    Crédito {formatearSoles(cliente.credito)}
                                </span>
                            )}
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export function FormularioLinea({
    linea,
    descuentoMaximo,
    onGuardar,
    onQuitar,
}: {
    linea: Linea;
    /** Nulo si el usuario no puede dar descuentos. */
    descuentoMaximo: string | null;
    onGuardar: (linea: Linea) => void;
    onQuitar: () => void;
}) {
    const [datos, setDatos] = useState(linea);
    const { producto } = datos;
    const entera = !producto.decimales || datos.presentacion_id !== null;
    const maximo =
        Math.floor((brutoDe(datos) * Number(descuentoMaximo ?? 0)) / 100) / 100;

    return (
        <Formulario
            procesando={false}
            accion="Aplicar"
            onGuardar={() =>
                onGuardar({ ...datos, descuento: datos.descuento || '0' })
            }
        >
            {producto.presentaciones.length > 0 && (
                <Seleccion
                    id="presentacion"
                    etiqueta="Presentación"
                    valor={String(datos.presentacion_id ?? UNIDAD)}
                    opciones={[
                        {
                            valor: UNIDAD,
                            etiqueta: `${producto.unidad} · ${formatearSoles(producto.precio)}`,
                        },
                        ...producto.presentaciones.map(
                            ({ id, nombre, precio }) => ({
                                valor: String(id),
                                etiqueta: `${nombre} · ${formatearSoles(precio)}`,
                            }),
                        ),
                    ]}
                    onCambiar={(valor) =>
                        setDatos({
                            ...datos,
                            presentacion_id:
                                valor === UNIDAD ? null : Number(valor),
                        })
                    }
                />
            )}
            <Campo
                id="cantidad"
                etiqueta={`Cantidad (${(presentacionDe(datos)?.nombre ?? producto.unidad).toLowerCase()})`}
                ayuda={
                    producto.es_servicio
                        ? undefined
                        : `Hay ${formatearCantidad(producto.disponible)} en esta sucursal.`
                }
            >
                <Input
                    id="cantidad"
                    type="number"
                    min={entera ? '1' : '0.001'}
                    step={entera ? '1' : '0.001'}
                    value={datos.cantidad}
                    onChange={(e) =>
                        setDatos({ ...datos, cantidad: e.target.value })
                    }
                    onFocus={(e) => e.target.select()}
                    autoFocus
                    required
                />
            </Campo>
            {descuentoMaximo !== null && (
                <Campo
                    id="descuento"
                    etiqueta="Descuento (S/)"
                    ayuda={`De toda la línea. Máximo ${formatearSoles(maximo)}.`}
                >
                    <Input
                        id="descuento"
                        type="number"
                        min="0"
                        max={maximo.toFixed(2)}
                        step="0.01"
                        value={datos.descuento}
                        onChange={(e) =>
                            setDatos({ ...datos, descuento: e.target.value })
                        }
                        onFocus={(e) => e.target.select()}
                    />
                </Campo>
            )}
            <div className="flex items-center justify-between">
                <Button type="button" variant="outline" onClick={onQuitar}>
                    Quitar del carrito
                </Button>
                <p className="text-xl font-semibold tabular-nums">
                    {formatearSoles(totalDe(datos) / 100)}
                </p>
            </div>
        </Formulario>
    );
}

export type Espera = {
    id: number;
    nota: string | null;
    cliente: string | null;
    usuario: string;
    productos: number;
    fecha: string;
};

export function ListaEsperas({
    esperas,
    bloqueada,
    onRecuperar,
    onQuitar,
}: {
    esperas: Espera[];
    /** Hay un carrito a medias que se perdería. */
    bloqueada: boolean;
    onRecuperar: (id: number) => void;
    onQuitar: (id: number) => void;
}) {
    return (
        <div className="space-y-4 overflow-y-auto p-6">
            {bloqueada && (
                <p className="text-sm text-muted-foreground">
                    Cobra o pon en espera el carrito actual para recuperar otra
                    venta.
                </p>
            )}
            <ul className="divide-y rounded-xl border">
                {esperas.length === 0 && (
                    <li className="p-6 text-center text-sm text-muted-foreground">
                        No hay ventas en espera.
                    </li>
                )}
                {esperas.map((espera) => (
                    <li
                        key={espera.id}
                        className="flex flex-wrap items-center justify-between gap-2 p-3"
                    >
                        <div>
                            <p className="font-medium">
                                {espera.nota ??
                                    espera.cliente ??
                                    `Venta ${espera.id}`}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {espera.productos}{' '}
                                {espera.productos === 1
                                    ? 'producto'
                                    : 'productos'}{' '}
                                · {espera.usuario} ·{' '}
                                {formatearFecha(espera.fecha)}
                            </p>
                        </div>
                        <div className="flex gap-1">
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => onQuitar(espera.id)}
                            >
                                Descartar
                            </Button>
                            <Button
                                size="sm"
                                disabled={bloqueada}
                                onClick={() => onRecuperar(espera.id)}
                            >
                                Recuperar
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export function FormularioEspera({
    procesando,
    onGuardar,
}: {
    procesando: boolean;
    onGuardar: (nota: string) => void;
}) {
    const [nota, setNota] = useState('');

    return (
        <Formulario
            procesando={procesando}
            accion="Poner en espera"
            onGuardar={() => onGuardar(nota.trim())}
        >
            <Campo
                id="nota"
                etiqueta="Nota para reconocerla (opcional)"
                ayuda="No aparta el stock ni los precios: se revisan al cobrar."
            >
                <Input
                    id="nota"
                    value={nota}
                    onChange={(e) => setNota(e.target.value)}
                    maxLength={100}
                    placeholder="Señora de polo rojo"
                    autoComplete="off"
                    autoFocus
                />
            </Campo>
        </Formulario>
    );
}

const CONSULTAS = 15;
const CADA_MS = 2000;

/** Sigue el comprobante medio minuto; después continúa solo en segundo plano. */
function useComprobante(venta: VentaHecha): ComprobanteVenta | null {
    const [actual, setActual] = useState(venta.comprobante);
    const [consultas, setConsultas] = useState(0);
    const enCurso =
        actual !== null &&
        ['por_emitir', 'emitiendo', 'incierto', 'enviado'].includes(
            actual.estado,
        ) &&
        consultas < CONSULTAS;

    useEffect(() => {
        if (!enCurso) {
            return;
        }

        const espera = setTimeout(() => {
            pedir<ComprobanteVenta>(consultarComprobante(venta.id))
                .then(setActual)
                .catch(() => undefined)
                .finally(() => setConsultas((hechas) => hechas + 1));
        }, CADA_MS);

        return () => clearTimeout(espera);
    }, [enCurso, consultas, venta.id]);

    return actual;
}

export function VentaLista({
    venta,
    onImprimir,
    onCerrar,
}: {
    venta: VentaHecha;
    onImprimir: () => void;
    onCerrar: () => void;
}) {
    const fiada = Number(venta.saldo) > 0;
    const comprobante = useComprobante(venta);

    return (
        <div className="space-y-6 p-6 text-center">
            {venta.repetida && (
                <p className="rounded-lg border p-3 text-sm">
                    Esta venta ya se había registrado en el primer intento. No
                    se cobró dos veces.
                </p>
            )}
            <div>
                <p className="text-muted-foreground">
                    {fiada ? 'Queda debiendo' : 'Vuelto'}
                </p>
                <p className="text-5xl font-semibold tabular-nums">
                    {formatearSoles(fiada ? venta.saldo : venta.vuelto)}
                </p>
                <p className="mt-2 text-sm text-muted-foreground">
                    Total {formatearSoles(venta.total)}
                    {aCentimos(venta.redondeo) > 0 &&
                        ` · redondeo ${formatearSoles(venta.redondeo)}`}
                </p>
            </div>
            {comprobante && (
                <div
                    className="space-y-2 rounded-xl border p-4"
                    aria-live="polite"
                >
                    <p className="font-medium">{comprobante.nombre}</p>
                    <EstadoComprobante
                        estado={comprobante.estado}
                        nombre={comprobante.estado_nombre}
                    />
                    {comprobante.pdf && (
                        <p>
                            <Button variant="link" asChild>
                                <a
                                    href={pdf.url(venta.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <FileText /> Abrir comprobante
                                </a>
                            </Button>
                        </p>
                    )}
                </div>
            )}
            <div className="flex justify-center gap-2">
                <Button variant="outline" size="lg" onClick={onImprimir}>
                    <Printer /> Imprimir ticket
                </Button>
                <Button size="lg" onClick={onCerrar} autoFocus>
                    <Check /> Nueva venta
                </Button>
            </div>
        </div>
    );
}

import {
    Banknote,
    ChevronRight,
    CirclePause,
    ClipboardList,
    Minus,
    Plus,
    ScanBarcode,
    Trash2,
    UserRound,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Segmentado } from '@/components/ajustes/segmentado';
import { ImagenProducto } from '@/components/productos/imagen-producto';
import { Confirmar } from '@/components/shared/confirmar';
import type { Opcion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { formatearCantidad, formatearSoles } from '@/lib/formato';
import { pedir } from '@/lib/http';
import { cn } from '@/lib/utils';
import { importes as calcularImportes } from '@/routes/pos';
import {
    escalaDe,
    paraEnviar,
    precioDe,
    presentacionDe,
    siguienteEscala,
    totalCarrito,
    totalDe,
} from './carrito';
import type { ClientePos, CotizacionEnCarrito, Linea } from './carrito';

export const RUC = '6';
export const FACTURA = '01';

type Importes = {
    bruto: string;
    descuento: string;
    base: string;
    impuesto: string;
    icbper: string;
    total: string;
    igv_tasa: string;
    igv: string;
    ivap: string;
    ivap_tasa: string;
    /** El carrito junta IVAP con otros productos: con boleta o factura no se cobra. */
    aviso_ivap: string | null;
    separa_igv: boolean;
};

/**
 * Desglose con la misma cuenta que al cobrar, calculado en el servidor: el
 * navegador no repite reglas tributarias. Se pide al dejar de tocar el carrito.
 */
function useImportes(lineas: Linea[]): Importes | null {
    const [importes, setImportes] = useState<Importes | null>(null);
    const firma = JSON.stringify(paraEnviar(lineas));

    useEffect(() => {
        const enviadas = JSON.parse(firma) as ReturnType<typeof paraEnviar>;

        if (enviadas.length === 0) {
            return;
        }

        const control = new AbortController();
        const espera = setTimeout(() => {
            pedir<Importes>(
                calcularImportes(),
                { lineas: enviadas },
                control.signal,
            )
                .then(setImportes)
                .catch(() => undefined);
        }, 250);

        return () => {
            clearTimeout(espera);
            control.abort();
        };
    }, [firma]);

    return importes;
}

export type PanelCarritoProps = {
    lineas: Linea[];
    cliente: ClientePos | null;
    cotizacion: CotizacionEnCarrito | null;
    onQuitarCotizacion: () => void;
    documento: string;
    documentos: Opcion[];
    problema: string | null;
    /** El usuario puede cobrar (no solo armar pedidos). */
    cobra: boolean;
    cobrable: boolean;
    onDocumento: (documento: string) => void;
    onCliente: () => void;
    onEditar: (linea: Linea) => void;
    onCantidad: (linea: Linea, paso: number) => void;
    onQuitar: (linea: Linea) => void;
    onVaciar: () => void;
    onEspera: () => void;
    onCotizar: () => void;
    onCobrar: () => void;
    /** Dentro del panel móvil: deja sitio al botón de cerrar. */
    enPanel?: boolean;
};

/** Nombres cortos: el selector debe caber en el ancho del carrito. */
const corto = (opcion: Opcion): Opcion => ({
    ...opcion,
    etiqueta: opcion.etiqueta.replace(' (interna)', ''),
});

export function PanelCarrito({
    lineas,
    cliente,
    cotizacion,
    onQuitarCotizacion,
    documento,
    documentos,
    problema,
    cobra,
    cobrable,
    onDocumento,
    onCliente,
    onEditar,
    onCantidad,
    onQuitar,
    onVaciar,
    onEspera,
    onCotizar,
    onCobrar,
    enPanel = false,
}: PanelCarritoProps) {
    const total = totalCarrito(lineas);
    const importes = useImportes(lineas);
    // Mientras llega el desglose del último cambio, se atenúa.
    const vigente =
        importes !== null && Math.round(Number(importes.total) * 100) === total;
    const unidades = lineas.length;
    const sinRuc =
        documento === FACTURA && cliente !== null && cliente.tipo_doc !== RUC;

    return (
        <div className="flex h-full min-h-0 flex-col">
            <div
                className={cn(
                    'flex shrink-0 items-center justify-between gap-2 px-4 pt-4 pb-2',
                    enPanel && 'pt-2 pr-12',
                )}
            >
                <h2 className="flex items-center gap-2 font-semibold">
                    Venta actual
                    {unidades > 0 && (
                        <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-primary-texto tabular-nums">
                            {unidades}{' '}
                            {unidades === 1 ? 'producto' : 'productos'}
                        </span>
                    )}
                </h2>
                {unidades > 0 && (
                    <Confirmar
                        titulo="¿Vaciar el carrito?"
                        detalle="Se quitan todos los productos y el cliente de esta venta."
                        accion="Vaciar"
                        onConfirmar={onVaciar}
                    >
                        <Button
                            variant="ghost"
                            size="sm"
                            className="text-muted-foreground"
                        >
                            <Trash2 /> Vaciar
                        </Button>
                    </Confirmar>
                )}
            </div>

            <div className="shrink-0 space-y-2 px-4 pb-3">
                {cotizacion && (
                    <Cotizada
                        cotizacion={cotizacion}
                        total={total}
                        onQuitar={onQuitarCotizacion}
                    />
                )}
                <button
                    type="button"
                    className="flex w-full items-center gap-3 rounded-xl bg-background/70 p-2.5 text-left transition-colors hover:bg-background focus-visible:foco"
                    onClick={onCliente}
                >
                    <span
                        className={cn(
                            'flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                            cliente
                                ? 'bg-muted text-primary-texto'
                                : 'bg-muted text-muted-foreground',
                        )}
                        aria-hidden="true"
                    >
                        {cliente ? (
                            cliente.nombre.charAt(0).toUpperCase()
                        ) : (
                            <UserRound className="size-4" />
                        )}
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="block truncate text-sm font-medium">
                            {cliente?.nombre ?? 'Cliente varios'}
                        </span>
                        <span className="block truncate text-xs text-muted-foreground">
                            {cliente
                                ? cliente.num_doc
                                    ? `${cliente.tipo_nombre} ${cliente.num_doc}`
                                    : 'Sin documento'
                                : 'Elegir cliente · F4'}
                        </span>
                    </span>
                    <ChevronRight
                        className="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                </button>
                {documentos.length > 1 && (
                    <Segmentado
                        etiqueta="Comprobante"
                        valor={documento}
                        opciones={documentos.map(corto)}
                        onCambiar={onDocumento}
                        lleno
                    />
                )}
                {sinRuc && (
                    <p className="text-xs text-aviso-foreground">
                        La factura necesita un cliente con RUC.
                    </p>
                )}
            </div>

            <ul
                aria-label="Productos en el carrito"
                className="min-h-0 flex-1 space-y-1 overflow-y-auto px-2"
            >
                {unidades === 0 && (
                    <li className="flex h-full min-h-48 flex-col items-center justify-center gap-3 p-8 text-center">
                        <span className="flex size-14 items-center justify-center rounded-2xl bg-background/70">
                            <ScanBarcode
                                className="size-6 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </span>
                        <span className="font-medium">
                            El carrito está vacío
                        </span>
                        <span className="max-w-56 text-sm text-muted-foreground">
                            Escanea un código o toca un producto para empezar.
                        </span>
                    </li>
                )}
                {lineas.map((linea) => (
                    <LineaCarrito
                        key={linea.clave}
                        linea={linea}
                        onEditar={onEditar}
                        onCantidad={onCantidad}
                        onQuitar={onQuitar}
                    />
                ))}
            </ul>

            <div className="shrink-0 space-y-3 p-4">
                {problema && (
                    <p
                        role="alert"
                        className="rounded-lg bg-destructive/10 px-3 py-2 text-sm text-destructive-foreground"
                    >
                        {problema}
                    </p>
                )}
                {importes?.aviso_ivap && (
                    <p className="rounded-lg bg-aviso/15 px-3 py-2 text-sm text-aviso-foreground">
                        {importes.aviso_ivap}
                    </p>
                )}
                {unidades > 0 && importes && (
                    <dl
                        className={cn(
                            'space-y-1 text-sm transition-opacity',
                            !vigente && 'opacity-50',
                        )}
                        aria-busy={!vigente}
                    >
                        {importes.separa_igv && (
                            <>
                                <Importe
                                    etiqueta={
                                        Number(importes.ivap) > 0
                                            ? 'Subtotal sin impuestos'
                                            : 'Subtotal sin IGV'
                                    }
                                    valor={importes.base}
                                />
                                {(Number(importes.igv) > 0 ||
                                    Number(importes.ivap) === 0) && (
                                    <Importe
                                        etiqueta={`IGV ${formatearCantidad(importes.igv_tasa)} %`}
                                        valor={importes.igv}
                                    />
                                )}
                                {Number(importes.ivap) > 0 && (
                                    <Importe
                                        etiqueta={`IVAP ${formatearCantidad(importes.ivap_tasa)} %`}
                                        valor={importes.ivap}
                                    />
                                )}
                            </>
                        )}
                        {Number(importes.icbper) > 0 && (
                            <Importe
                                etiqueta="ICBPER"
                                valor={importes.icbper}
                            />
                        )}
                        {Number(importes.descuento) > 0 && (
                            <Importe
                                etiqueta="Descuentos aplicados"
                                valor={`-${importes.descuento}`}
                                resaltado
                            />
                        )}
                    </dl>
                )}
                <p className="flex items-end justify-between gap-4">
                    <span className="text-sm text-muted-foreground">Total</span>
                    <span
                        className="text-3xl font-semibold tracking-tight tabular-nums"
                        aria-live="polite"
                    >
                        {formatearSoles(total / 100)}
                    </span>
                </p>
                <div className="flex gap-2">
                    {cobra && (
                        <Button
                            variant="secondary"
                            size="lg"
                            className="h-14 w-14 shrink-0 rounded-xl"
                            aria-label="Poner en espera (F8)"
                            title="Poner en espera (F8)"
                            disabled={unidades === 0}
                            onClick={onEspera}
                        >
                            <CirclePause className="size-5" />
                        </Button>
                    )}
                    <Button
                        variant="secondary"
                        size="lg"
                        className="h-14 w-14 shrink-0 rounded-xl"
                        aria-label="Guardar como cotización"
                        title="Guardar como cotización"
                        disabled={unidades === 0}
                        onClick={onCotizar}
                    >
                        <ClipboardList className="size-5" />
                    </Button>
                    {!cobra && (
                        // Quien solo arma pedidos los deja para que la caja los cobre.
                        <Button
                            size="lg"
                            className="h-14 flex-1 justify-between rounded-xl px-5 text-base"
                            disabled={unidades === 0}
                            onClick={onEspera}
                        >
                            <span className="flex items-center gap-2">
                                <CirclePause className="size-5" /> Enviar a caja
                            </span>
                            <kbd className="hidden rounded-md bg-primary-foreground/20 px-1.5 py-0.5 font-sans text-xs font-medium md:inline">
                                F8
                            </kbd>
                        </Button>
                    )}
                    {cobra && (
                        <Button
                            size="lg"
                            className="h-14 flex-1 justify-between rounded-xl px-5 text-base"
                            disabled={!cobrable}
                            onClick={onCobrar}
                        >
                            <span className="flex items-center gap-2">
                                <Banknote className="size-5" /> Cobrar
                            </span>
                            <kbd className="hidden rounded-md bg-primary-foreground/20 px-1.5 py-0.5 font-sans text-xs font-medium md:inline">
                                F9
                            </kbd>
                        </Button>
                    )}
                </div>
            </div>
        </div>
    );
}

/** La cotización que se cobra, y si los precios cambiaron desde que se hizo. */
function Cotizada({
    cotizacion,
    total,
    onQuitar,
}: {
    cotizacion: CotizacionEnCarrito;
    total: number;
    onQuitar: () => void;
}) {
    const cotizado = Math.round(Number(cotizacion.total) * 100);
    // Mientras se cargan los productos el total es cero: aún no hay qué comparar.
    const cambio = total > 0 && total !== cotizado;

    return (
        <div
            className={cn(
                'flex items-start gap-3 rounded-xl p-2.5 text-sm',
                cambio ? 'bg-aviso/20' : 'bg-background/70',
            )}
        >
            <ClipboardList
                className="mt-0.5 size-4 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div className="min-w-0 flex-1">
                <p className="font-medium">Cotización {cotizacion.numero}</p>
                <p className="text-xs text-muted-foreground">
                    {cambio
                        ? `Cotizada en ${formatearSoles(cotizacion.total)}: el total cambió con los precios o productos de hoy.`
                        : 'Al cobrar quedará como vendida.'}
                </p>
            </div>
            <Button
                variant="ghost"
                size="icon"
                className="size-7 shrink-0 text-muted-foreground"
                aria-label={`Quitar la cotización ${cotizacion.numero} de esta venta`}
                title="Quitar la cotización"
                onClick={onQuitar}
            >
                <X />
            </Button>
        </div>
    );
}

function Importe({
    etiqueta,
    valor,
    resaltado = false,
}: {
    etiqueta: string;
    valor: string;
    resaltado?: boolean;
}) {
    return (
        <div className="flex justify-between gap-4">
            <dt className="text-muted-foreground">{etiqueta}</dt>
            <dd
                className={cn(
                    'tabular-nums',
                    resaltado && 'font-medium text-primary-texto',
                )}
            >
                {valor.startsWith('-')
                    ? `−${formatearSoles(valor.slice(1))}`
                    : formatearSoles(valor)}
            </dd>
        </div>
    );
}

function LineaCarrito({
    linea,
    onEditar,
    onCantidad,
    onQuitar,
}: {
    linea: Linea;
    onEditar: (linea: Linea) => void;
    onCantidad: (linea: Linea, paso: number) => void;
    onQuitar: (linea: Linea) => void;
}) {
    const { producto } = linea;
    const escala = siguienteEscala(linea);
    const descuento = Number(linea.descuento) > 0;

    return (
        <li className="group/linea flex animate-in gap-3 rounded-xl p-2 transition-colors duration-200 fade-in-0 slide-in-from-top-1 hover:bg-background/60">
            <button
                type="button"
                className="shrink-0 rounded-lg focus-visible:foco"
                aria-label={`Editar ${producto.nombre}`}
                onClick={() => onEditar(linea)}
            >
                <ImagenProducto
                    src={producto.imagen}
                    nombre=""
                    className="size-14 rounded-lg bg-background/70"
                    icono="size-6"
                />
            </button>
            <div className="min-w-0 flex-1 space-y-1.5">
                <div className="flex items-start gap-2">
                    <button
                        type="button"
                        className="min-w-0 flex-1 rounded text-left focus-visible:foco"
                        onClick={() => onEditar(linea)}
                    >
                        <span className="line-clamp-2 text-sm leading-5 font-medium">
                            {producto.nombre}
                        </span>
                        <span className="block truncate text-xs text-muted-foreground">
                            {presentacionDe(linea)?.nombre ?? producto.unidad} ·{' '}
                            {formatearSoles(precioDe(linea))}
                            {escalaDe(linea) && ' · precio por cantidad'}
                        </span>
                    </button>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="-mt-1 -mr-1 size-7 shrink-0 text-muted-foreground opacity-100 transition-opacity hover:text-destructive-foreground lg:opacity-0 lg:group-focus-within/linea:opacity-100 lg:group-hover/linea:opacity-100"
                        aria-label={`Quitar ${producto.nombre}`}
                        onClick={() => onQuitar(linea)}
                    >
                        <Trash2 className="size-3.5" />
                    </Button>
                </div>
                {(escala || descuento) && (
                    <div className="flex flex-wrap gap-1">
                        {descuento && (
                            <span className="rounded-md bg-muted px-1.5 py-0.5 text-[0.7rem] font-medium text-primary-texto">
                                −{formatearSoles(linea.descuento)}
                            </span>
                        )}
                        {escala && (
                            <span className="text-[0.7rem] font-medium text-primary-texto">
                                Desde {formatearCantidad(escala.desde)}:{' '}
                                {formatearSoles(escala.precio)} c/u
                            </span>
                        )}
                    </div>
                )}
                <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center rounded-lg bg-background/80">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8 rounded-lg"
                            aria-label={`Menos ${producto.nombre}`}
                            onClick={() => onCantidad(linea, -1)}
                        >
                            <Minus className="size-3.5" />
                        </Button>
                        <button
                            type="button"
                            className="min-w-9 rounded px-1 text-center text-sm font-semibold tabular-nums focus-visible:foco"
                            aria-label={`Cantidad de ${producto.nombre}: ${linea.cantidad}. Cambiar`}
                            onClick={() => onEditar(linea)}
                        >
                            {formatearCantidad(linea.cantidad)}
                        </button>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-8 rounded-lg"
                            aria-label={`Más ${producto.nombre}`}
                            onClick={() => onCantidad(linea, 1)}
                        >
                            <Plus className="size-3.5" />
                        </Button>
                    </div>
                    <span className="text-sm font-semibold tabular-nums">
                        {formatearSoles(totalDe(linea) / 100)}
                    </span>
                </div>
            </div>
        </li>
    );
}

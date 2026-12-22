import {
    Check,
    Download,
    FileCode2,
    FileText,
    FileWarning,
    Maximize2,
    Minimize2,
    Plus,
    Printer,
    RefreshCw,
    ScanSearch,
    ShieldCheck,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatearSoles } from '@/lib/formato';
import { guardarArchivo, pedir, pedirArchivo } from '@/lib/http';
import { cn } from '@/lib/utils';
import {
    archivo as rutaArchivo,
    comprobante as rutaComprobante,
    consultar as rutaConsultar,
    pdf as rutaPdf,
} from '@/routes/ventas';
import { aCentimos } from './carrito';
import type { ComprobanteVenta, VentaHecha } from './cobro';

type Formato = 'a4' | 'ticket';

const FORMATO = 'pos.visor.formato';
const CONSULTAS = 20;
const CADA_MS = 2500;

const avisar = (error: unknown) =>
    toast.error(
        error instanceof Error ? error.message : 'No se pudo completar.',
    );

/**
 * Sigue el comprobante mientras la API o SUNAT trabajan. Pasado un minuto
 * sigue solo en segundo plano; actualizar o consultar vuelve a seguirlo.
 */
function useComprobante(venta: VentaHecha) {
    const [actual, setActual] = useState(venta.comprobante);
    const [consultas, setConsultas] = useState(0);
    const [ocupado, setOcupado] = useState<'actualizar' | 'consultar' | null>(
        null,
    );
    const siguiendo = actual?.en_curso === true && consultas < CONSULTAS;

    useEffect(() => {
        if (!siguiendo) {
            return;
        }

        const espera = setTimeout(() => {
            pedir<ComprobanteVenta>(rutaComprobante(venta.id))
                .then(setActual)
                .catch(() => undefined)
                .finally(() => setConsultas((hechas) => hechas + 1));
        }, CADA_MS);

        return () => clearTimeout(espera);
    }, [siguiendo, consultas, venta.id]);

    const traer = useCallback(
        async (accion: 'actualizar' | 'consultar') => {
            setOcupado(accion);

            try {
                setActual(
                    await pedir<ComprobanteVenta>(
                        accion === 'consultar'
                            ? rutaConsultar(venta.id)
                            : rutaComprobante(venta.id),
                    ),
                );
                setConsultas(0);

                if (accion === 'consultar') {
                    toast.info(
                        'Consultando a SUNAT. El estado cambia aquí en cuanto responda.',
                    );
                }
            } catch (error) {
                avisar(error);
            } finally {
                setOcupado(null);
            }
        },
        [venta.id],
    );

    return { comprobante: actual, siguiendo, ocupado, traer };
}

type Pdf =
    | { para: string; objeto: string; archivo: Blob; nombre: string }
    | { para: string; error: string };

/** El PDF de la API, descargado una vez y mostrado desde la memoria del navegador. */
function usePdf(url: string | null, nombre: string) {
    const [intento, setIntento] = useState(0);
    const [resultado, setResultado] = useState<Pdf | null>(null);
    const clave = url === null ? null : `${url}#${intento}`;

    useEffect(() => {
        if (clave === null || url === null) {
            return;
        }

        const control = new AbortController();
        let objeto: string | null = null;

        pedirArchivo(url, control.signal)
            .then(({ archivo }) => {
                if (archivo.type !== 'application/pdf') {
                    throw new Error('La API no devolvió un PDF.');
                }

                objeto = URL.createObjectURL(archivo);
                setResultado({
                    para: clave,
                    objeto,
                    archivo,
                    nombre: `${nombre}.pdf`,
                });
            })
            .catch((error: unknown) => {
                if (!control.signal.aborted) {
                    setResultado({
                        para: clave,
                        error:
                            error instanceof Error
                                ? error.message
                                : 'No se pudo cargar el PDF.',
                    });
                }
            });

        return () => {
            control.abort();

            if (objeto) {
                URL.revokeObjectURL(objeto);
            }
        };
    }, [clave, url, nombre]);

    const vigente = resultado?.para === clave ? resultado : null;

    return {
        pdf: vigente && 'objeto' in vigente ? vigente : null,
        error: vigente && 'error' in vigente ? vigente.error : null,
        cargando: clave !== null && vigente === null,
        reintentar: () => setIntento((actual) => actual + 1),
    };
}

function formatoGuardado(): Formato {
    try {
        return localStorage.getItem(FORMATO) === 'ticket' ? 'ticket' : 'a4';
    } catch {
        return 'a4';
    }
}

/** Algunos celulares no muestran un PDF dentro de la página. */
const muestraPdf = () =>
    typeof navigator === 'undefined' || navigator.pdfViewerEnabled !== false;

type ResultadoVentaProps = {
    venta: VentaHecha;
    /** El PDF a la vista; con él cerrado queda el resumen de la venta. */
    visor: boolean;
    completo: boolean;
    onVisor: (visor: boolean) => void;
    onCompleto: (completo: boolean) => void;
    onImprimirTicket: () => void;
    onNuevaVenta: () => void;
};

/** Lo que ve quien vende al terminar: el vuelto, el comprobante y su estado ante SUNAT. */
export function ResultadoVenta({
    venta,
    visor,
    completo,
    onVisor,
    onCompleto,
    onImprimirTicket,
    onNuevaVenta,
}: ResultadoVentaProps) {
    const { comprobante, siguiendo, ocupado, traer } = useComprobante(venta);

    if (comprobante === null || !visor) {
        return (
            <div className="space-y-5 overflow-y-auto px-6 pt-2 pb-6">
                <Avisos venta={venta} />
                <Vuelto venta={venta} />
                {comprobante && (
                    <div
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-muted/70 p-4"
                        aria-live="polite"
                    >
                        <div className="min-w-0 space-y-1">
                            <p className="font-medium">{comprobante.nombre}</p>
                            <EstadoComprobante
                                estado={comprobante.estado}
                                nombre={comprobante.estado_nombre}
                                tono={comprobante.tono}
                            />
                        </div>
                        <Button
                            variant="secondary"
                            size="sm"
                            onClick={() => onVisor(true)}
                        >
                            <FileText /> Ver comprobante
                        </Button>
                    </div>
                )}
                <div className="grid gap-2 sm:grid-cols-2">
                    <Button
                        variant="secondary"
                        size="lg"
                        className="h-12"
                        onClick={onImprimirTicket}
                    >
                        <Printer /> Imprimir ticket
                    </Button>
                    <Button
                        size="lg"
                        className="h-12"
                        onClick={onNuevaVenta}
                        autoFocus
                    >
                        <Plus /> Nueva venta
                        <kbd className="ml-1 rounded-md bg-primary-foreground/20 px-1.5 py-0.5 font-sans text-xs">
                            Enter
                        </kbd>
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-3 px-3 pb-3 sm:gap-4 sm:px-6 sm:pb-6 lg:flex-row">
            <Visor
                venta={venta}
                comprobante={comprobante}
                siguiendo={siguiendo}
                ocupado={ocupado}
                completo={completo}
                onTraer={(accion) => void traer(accion)}
                onCompleto={onCompleto}
                onCerrarVista={() => {
                    onCompleto(false);
                    onVisor(false);
                }}
                onImprimirTicket={onImprimirTicket}
                onNuevaVenta={onNuevaVenta}
            />
            <aside
                className={cn(
                    'order-first scrollbar-none shrink-0 space-y-3 overflow-y-auto max-lg:max-h-[38dvh] lg:order-last lg:w-80',
                    // A pantalla completa manda el documento.
                    completo && 'hidden lg:hidden',
                )}
                aria-label="Resumen de la venta"
            >
                <Avisos venta={venta} />
                <Vuelto venta={venta} compacto />
                <EstadoSunat
                    comprobante={comprobante}
                    fiada={Number(venta.saldo) > 0}
                    siguiendo={siguiendo}
                />
                <Button
                    variant="secondary"
                    className="hidden w-full lg:flex"
                    onClick={onImprimirTicket}
                >
                    <Printer /> Imprimir ticket de venta
                </Button>
            </aside>
        </div>
    );
}

function Avisos({ venta }: { venta: VentaHecha }) {
    return venta.repetida ? (
        <p className="rounded-xl bg-muted/70 p-3 text-sm">
            Esta venta ya se había registrado en el primer intento. No se cobró
            dos veces.
        </p>
    ) : null;
}

function Vuelto({
    venta,
    compacto = false,
}: {
    venta: VentaHecha;
    compacto?: boolean;
}) {
    const fiada = Number(venta.saldo) > 0;

    return (
        <div
            className={cn(
                'flex items-center gap-4 rounded-2xl bg-primary/8 text-center',
                compacto
                    ? 'px-4 py-3 text-left lg:flex-col lg:items-center lg:gap-1 lg:py-5 lg:text-center'
                    : 'flex-col gap-1 px-4 py-6',
            )}
        >
            <span
                className={cn(
                    'flex shrink-0 animate-in items-center justify-center rounded-full bg-primary text-primary-foreground duration-300 zoom-in-50',
                    compacto ? 'size-9 lg:mb-2 lg:size-11' : 'mb-2 size-12',
                )}
            >
                <Check
                    className={compacto ? 'size-5' : 'size-6'}
                    strokeWidth={2.5}
                    aria-hidden="true"
                />
            </span>
            <div className="min-w-0 flex-1 lg:flex-none">
                <p className="text-sm text-muted-foreground">
                    {fiada ? 'Queda debiendo' : 'Vuelto'}
                </p>
                <p
                    className={cn(
                        'font-semibold tracking-tight tabular-nums',
                        compacto ? 'text-2xl lg:text-4xl' : 'text-5xl',
                    )}
                >
                    {formatearSoles(fiada ? venta.saldo : venta.vuelto)}
                </p>
                <p className="mt-0.5 text-sm text-muted-foreground">
                    Total {formatearSoles(venta.total)}
                    {aCentimos(venta.redondeo) > 0 &&
                        ` · redondeo ${formatearSoles(venta.redondeo)}`}
                </p>
            </div>
        </div>
    );
}

/** El estado tributario va aparte del comercial: la venta ya está cobrada. */
function EstadoSunat({
    comprobante,
    fiada,
    siguiendo,
}: {
    comprobante: ComprobanteVenta;
    fiada: boolean;
    siguiendo: boolean;
}) {
    return (
        <div
            className="space-y-3 rounded-2xl bg-muted/60 p-4 text-sm"
            aria-live="polite"
        >
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-medium">{comprobante.nombre}</p>
                    <p className="text-xs text-muted-foreground">
                        {[comprobante.modo_envio, comprobante.entorno]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>
                <ShieldCheck
                    className="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
            </div>
            <dl className="grid grid-cols-[auto_1fr] items-center gap-x-3 gap-y-2">
                <dt className="text-muted-foreground">Venta</dt>
                <dd className="justify-self-end font-medium">
                    {fiada ? 'Fiada' : 'Pagada'}
                </dd>
                <dt className="text-muted-foreground">SUNAT</dt>
                <dd className="flex items-center gap-2 justify-self-end">
                    {siguiendo && (
                        <Spinner
                            className="size-3.5 text-muted-foreground"
                            aria-label="Esperando respuesta"
                        />
                    )}
                    <EstadoComprobante
                        estado={comprobante.estado}
                        nombre={comprobante.estado_nombre}
                        tono={comprobante.tono}
                    />
                </dd>
            </dl>
            {comprobante.situacion === 'resumen' && (
                <p className="text-xs text-muted-foreground">
                    SUNAT la recibe con el resumen diario. Hasta su respuesta
                    sigue pendiente, aunque el PDF ya vale para el cliente.
                </p>
            )}
            {comprobante.mensaje && (
                <p
                    className={cn(
                        'text-xs',
                        comprobante.tono === 'peligro'
                            ? 'text-destructive-foreground'
                            : 'text-muted-foreground',
                    )}
                >
                    {comprobante.codigo && comprobante.codigo !== '0' && (
                        <span className="font-medium">
                            Código {comprobante.codigo}:{' '}
                        </span>
                    )}
                    {comprobante.mensaje}
                </p>
            )}
            {comprobante.observaciones.length > 0 && (
                <div className="space-y-1 rounded-xl bg-aviso/15 p-3 text-xs">
                    <p className="font-medium text-aviso-foreground">
                        Observaciones de SUNAT
                    </p>
                    <ul className="list-disc space-y-0.5 pl-4">
                        {comprobante.observaciones.map((nota) => (
                            <li key={nota}>{nota}</li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}

type VisorProps = {
    venta: VentaHecha;
    comprobante: ComprobanteVenta;
    siguiendo: boolean;
    ocupado: 'actualizar' | 'consultar' | null;
    completo: boolean;
    onTraer: (accion: 'actualizar' | 'consultar') => void;
    onCompleto: (completo: boolean) => void;
    onCerrarVista: () => void;
    onImprimirTicket: () => void;
    onNuevaVenta: () => void;
};

function Visor({
    venta,
    comprobante,
    siguiendo,
    ocupado,
    completo,
    onTraer,
    onCompleto,
    onCerrarVista,
    onImprimirTicket,
    onNuevaVenta,
}: VisorProps) {
    const [formato, setFormato] = useState<Formato>(formatoGuardado);
    const [visible, setVisible] = useState<string | null>(null);
    const [bajando, setBajando] = useState<'xml' | 'cdr' | null>(null);
    const marco = useRef<HTMLIFrameElement>(null);
    const { pdf, error, cargando, reintentar } = usePdf(
        comprobante.pdf ? rutaPdf.url(venta.id, { query: { formato } }) : null,
        `${comprobante.numero}${formato === 'ticket' ? '-ticket' : ''}`,
    );
    const enPagina = muestraPdf();

    const elegirFormato = (nuevo: string) => {
        if (nuevo === 'a4' || nuevo === 'ticket') {
            setFormato(nuevo);

            try {
                localStorage.setItem(FORMATO, nuevo);
            } catch {
                // Sin almacenamiento solo se pierde la preferencia.
            }
        }
    };

    const bajar = async (tipo: 'xml' | 'cdr') => {
        setBajando(tipo);

        try {
            const { archivo, nombre } = await pedirArchivo(
                rutaArchivo.url([venta.id, tipo]),
            );
            guardarArchivo(
                archivo,
                nombre ??
                    `${tipo === 'cdr' ? 'R-' : ''}${comprobante.numero}.${tipo === 'xml' ? 'xml' : 'zip'}`,
            );
        } catch (falla) {
            avisar(falla);
        } finally {
            setBajando(null);
        }
    };

    const imprimirPdf = () => {
        const ventana = marco.current?.contentWindow;

        if (!pdf || !enPagina || !ventana) {
            onImprimirTicket();

            return;
        }

        try {
            ventana.focus();
            ventana.print();
        } catch {
            onImprimirTicket();
        }
    };

    const sinPdf = 'El PDF estará listo cuando la API registre el comprobante.';
    const listo = pdf !== null && visible === pdf.objeto;

    return (
        <section
            className="relative isolate flex min-h-64 flex-1 flex-col overflow-hidden rounded-2xl bg-muted/60 lg:min-h-0"
            aria-label={`Vista previa de ${comprobante.nombre}`}
        >
            <ToggleGroup
                type="single"
                aria-label="Formato del PDF"
                value={formato}
                onValueChange={elegirFormato}
                className="absolute top-3 left-3 z-10 rounded-lg bg-background/90 p-1 backdrop-blur"
            >
                {(
                    [
                        ['a4', 'A4'],
                        ['ticket', 'Ticket'],
                    ] as const
                ).map(([valor, texto]) => (
                    <ToggleGroupItem
                        key={valor}
                        value={valor}
                        className="h-7 rounded-md px-3 text-xs data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                    >
                        {texto}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>

            <div className="flex min-h-0 flex-1 items-center justify-center">
                {pdf && enPagina ? (
                    <iframe
                        ref={marco}
                        key={pdf.objeto}
                        title={`PDF de ${comprobante.nombre}`}
                        src={`${pdf.objeto}#view=FitH&toolbar=0&navpanes=0`}
                        onLoad={() => setVisible(pdf.objeto)}
                        className={cn(
                            'size-full bg-background transition-opacity duration-300',
                            listo ? 'opacity-100' : 'opacity-0',
                        )}
                    />
                ) : pdf ? (
                    <Estado
                        icono={FileText}
                        titulo="Tu PDF está listo"
                        detalle="Este dispositivo no muestra PDF dentro de la página. Descárgalo para verlo o compartirlo."
                    >
                        <Button
                            onClick={() =>
                                guardarArchivo(pdf.archivo, pdf.nombre)
                            }
                        >
                            <Download /> Descargar PDF
                        </Button>
                    </Estado>
                ) : error ? (
                    <Estado
                        icono={FileWarning}
                        titulo="No se pudo mostrar el PDF"
                        detalle={error}
                    >
                        <Button variant="secondary" onClick={reintentar}>
                            <RefreshCw /> Reintentar
                        </Button>
                    </Estado>
                ) : comprobante.pdf || siguiendo ? (
                    <Estado
                        icono={null}
                        titulo={
                            cargando
                                ? 'Cargando el PDF…'
                                : 'Generando el comprobante…'
                        }
                        detalle={
                            cargando
                                ? 'Lo trae la API de facturación.'
                                : `La API está registrando ${comprobante.nombre}.`
                        }
                    />
                ) : (
                    <Estado
                        icono={FileWarning}
                        titulo="El PDF no está disponible"
                        detalle={
                            comprobante.mensaje ??
                            'La API aún no registra este comprobante. Actualiza el estado en unos segundos.'
                        }
                    />
                )}
                {pdf && enPagina && !listo && (
                    <div className="absolute inset-0 flex items-center justify-center">
                        <Spinner className="size-6 text-muted-foreground" />
                    </div>
                )}
            </div>

            <div
                role="toolbar"
                aria-label="Acciones del comprobante"
                className="absolute bottom-3 left-1/2 z-10 scrollbar-none flex max-w-[calc(100%-1.5rem)] -translate-x-1/2 animate-in items-center gap-0.5 overflow-x-auto rounded-2xl flotante bg-popover/95 p-1.5 backdrop-blur duration-300 fade-in-0 slide-in-from-bottom-4"
            >
                <Accion
                    icono={Download}
                    etiqueta="Descargar PDF"
                    motivo={pdf ? null : sinPdf}
                    onClick={() =>
                        pdf && guardarArchivo(pdf.archivo, pdf.nombre)
                    }
                />
                <Accion
                    icono={FileCode2}
                    etiqueta="Descargar XML"
                    motivo={
                        comprobante.xml
                            ? null
                            : 'El XML estará listo cuando la API registre el comprobante.'
                    }
                    cargando={bajando === 'xml'}
                    onClick={() => void bajar('xml')}
                />
                <Accion
                    icono={ShieldCheck}
                    etiqueta="Descargar CDR"
                    motivo={comprobante.cdr ? null : comprobante.sin_cdr}
                    cargando={bajando === 'cdr'}
                    onClick={() => void bajar('cdr')}
                />
                <Separador />
                <Accion
                    icono={Printer}
                    etiqueta={
                        pdf && enPagina
                            ? 'Imprimir comprobante'
                            : 'Imprimir ticket'
                    }
                    onClick={imprimirPdf}
                />
                <Separador />
                <Accion
                    icono={ScanSearch}
                    etiqueta="Consultar estado ante SUNAT"
                    motivo={
                        comprobante.consultable
                            ? null
                            : comprobante.situacion === 'resumen'
                              ? 'Se consulta con el resumen diario, en Comprobantes.'
                              : 'No hay nada que consultar: SUNAT ya dio su respuesta final.'
                    }
                    cargando={ocupado === 'consultar'}
                    onClick={() => onTraer('consultar')}
                />
                <Accion
                    icono={RefreshCw}
                    etiqueta="Actualizar estado"
                    cargando={ocupado === 'actualizar'}
                    onClick={() => onTraer('actualizar')}
                />
                <Separador />
                <Accion
                    icono={completo ? Minimize2 : Maximize2}
                    etiqueta={
                        completo
                            ? 'Salir de pantalla completa'
                            : 'Pantalla completa'
                    }
                    className="max-sm:hidden"
                    onClick={() => onCompleto(!completo)}
                />
                <Accion
                    icono={X}
                    etiqueta="Cerrar la vista previa"
                    onClick={onCerrarVista}
                />
                <Tooltip>
                    <TooltipTrigger asChild>
                        <Button
                            size="sm"
                            className="ml-1 h-9 shrink-0 rounded-xl px-3"
                            onClick={onNuevaVenta}
                            autoFocus
                        >
                            <Plus />
                            <span className="max-sm:sr-only">Nueva venta</span>
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent>Nueva venta (Enter)</TooltipContent>
                </Tooltip>
            </div>
        </section>
    );
}

function Separador() {
    return (
        <span
            aria-hidden="true"
            className="mx-1 h-5 w-px shrink-0 bg-foreground/10"
        />
    );
}

/** Un botón de la barra. Sin el recurso queda deshabilitado y dice por qué. */
function Accion({
    icono: Icono,
    etiqueta,
    motivo = null,
    cargando = false,
    className,
    onClick,
}: {
    icono: LucideIcon;
    etiqueta: string;
    /** Por qué no se puede todavía. */
    motivo?: string | null;
    cargando?: boolean;
    className?: string;
    onClick: () => void;
}) {
    const deshabilitada = motivo !== null || cargando;

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                {/* Un botón deshabilitado no recibe el puntero: el aviso va en su envoltura. */}
                <span className={cn('inline-flex shrink-0', className)}>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-9 rounded-xl text-muted-foreground transition-colors hover:bg-primary/10 hover:text-primary-texto"
                        aria-label={
                            motivo ? `${etiqueta}: ${motivo}` : etiqueta
                        }
                        disabled={deshabilitada}
                        onClick={onClick}
                    >
                        {cargando ? <Spinner /> : <Icono />}
                    </Button>
                </span>
            </TooltipTrigger>
            <TooltipContent className="max-w-60 text-center">
                <p className="font-medium">{etiqueta}</p>
                {motivo && <p className="opacity-80">{motivo}</p>}
            </TooltipContent>
        </Tooltip>
    );
}

function Estado({
    icono: Icono,
    titulo,
    detalle,
    children,
}: {
    icono: LucideIcon | null;
    titulo: string;
    detalle: string;
    children?: ReactNode;
}) {
    return (
        <div
            className="flex max-w-sm animate-in flex-col items-center gap-3 p-6 pb-20 text-center duration-300 fade-in-0"
            role="status"
        >
            <span className="flex size-12 items-center justify-center rounded-2xl bg-background text-muted-foreground">
                {Icono ? (
                    <Icono className="size-6" aria-hidden="true" />
                ) : (
                    <Spinner className="size-5" />
                )}
            </span>
            <div className="space-y-1">
                <p className="font-medium">{titulo}</p>
                <p className="text-sm text-muted-foreground">{detalle}</p>
            </div>
            {children}
        </div>
    );
}

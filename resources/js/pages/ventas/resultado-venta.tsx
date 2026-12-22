import {
    Check,
    Download,
    FileCode2,
    FileWarning,
    Plus,
    Printer,
    RefreshCw,
    Send,
    ShieldCheck,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { EstadoComprobante } from '@/components/shared/estado-comprobante';
import { Modal } from '@/components/shared/modal';
import { EnviarComprobante } from '@/components/ventas/enviar-comprobante';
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

type Formato = 'ticket' | 'a4';

const FORMATO = 'pos.visor.hoja';
const CONSULTAS = 20;
const CADA_MS = 2500;
/** Puntos PDF a píxeles de pantalla: la hoja se ve a su tamaño real. */
const PUNTO = 96 / 72;

const avisar = (error: unknown) =>
    toast.error(
        error instanceof Error ? error.message : 'No se pudo completar.',
    );

/**
 * Sigue el comprobante mientras la API o SUNAT trabajan. Pasado un minuto
 * sigue solo en segundo plano; actualizar vuelve a seguirlo.
 */
function useComprobante(venta: VentaHecha) {
    const [actual, setActual] = useState(venta.comprobante);
    const [consultas, setConsultas] = useState(0);
    const [ocupado, setOcupado] = useState(false);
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

    /** Si SUNAT aún no responde, se le consulta; si ya respondió, solo se relee. */
    const actualizar = useCallback(async () => {
        setOcupado(true);

        try {
            const consultar = actual?.consultable === true;
            setActual(
                await pedir<ComprobanteVenta>(
                    consultar
                        ? rutaConsultar(venta.id)
                        : rutaComprobante(venta.id),
                ),
            );
            setConsultas(0);

            if (consultar) {
                toast.info(
                    'Consultando a SUNAT. El estado cambia aquí en cuanto responda.',
                );
            }
        } catch (error) {
            avisar(error);
        } finally {
            setOcupado(false);
        }
    }, [actual?.consultable, venta.id]);

    return { comprobante: actual, siguiendo, ocupado, actualizar };
}

type Pdf =
    | { para: string; archivo: Blob; nombre: string }
    | { para: string; error: string };

/** El PDF de la API, descargado una vez. */
function usePdf(url: string | null, nombre: string) {
    const [intento, setIntento] = useState(0);
    const [resultado, setResultado] = useState<Pdf | null>(null);
    const clave = url === null ? null : `${url}#${intento}`;

    useEffect(() => {
        if (clave === null || url === null) {
            return;
        }

        const control = new AbortController();

        pedirArchivo(url, control.signal)
            .then(({ archivo }) => {
                if (archivo.type !== 'application/pdf') {
                    throw new Error('La API no devolvió un PDF.');
                }

                setResultado({ para: clave, archivo, nombre: `${nombre}.pdf` });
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

        return () => control.abort();
    }, [clave, url, nombre]);

    const vigente = resultado?.para === clave ? resultado : null;

    return {
        pdf: vigente && 'archivo' in vigente ? vigente : null,
        error: vigente && 'error' in vigente ? vigente.error : null,
        reintentar: () => setIntento((actual) => actual + 1),
    };
}

/** pdf.js se carga solo cuando hay un comprobante que mostrar. */
async function cargarPdfjs() {
    const [pdfjs, trabajador] = await Promise.all([
        import('pdfjs-dist'),
        import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
    ]);
    pdfjs.GlobalWorkerOptions.workerSrc = trabajador.default;

    return pdfjs;
}

/**
 * Dibuja cada hoja del PDF a su tamaño real (80 mm se ven como 80 mm), centrada
 * y con margen. Si no cabe en la pantalla, se reduce.
 */
function Hojas({
    archivo,
    titulo,
    onError,
}: {
    archivo: Blob;
    titulo: string;
    onError: (mensaje: string) => void;
}) {
    const marco = useRef<HTMLDivElement>(null);
    const destino = useRef<HTMLDivElement>(null);
    const [espacio, setEspacio] = useState(0);
    const [listo, setListo] = useState<Blob | null>(null);

    useEffect(() => {
        const elemento = marco.current;

        if (!elemento) {
            return;
        }

        const observador = new ResizeObserver(([entrada]) =>
            setEspacio(Math.floor(entrada.contentRect.width)),
        );
        observador.observe(elemento);

        return () => observador.disconnect();
    }, []);

    useEffect(() => {
        const hojas = destino.current;

        if (espacio === 0 || !hojas) {
            return;
        }

        let vigente = true;

        (async () => {
            const pdfjs = await cargarPdfjs();
            const documento = await pdfjs.getDocument({
                data: new Uint8Array(await archivo.arrayBuffer()),
            }).promise;
            const dibujadas: HTMLElement[] = [];

            for (let numero = 1; numero <= documento.numPages; numero++) {
                const pagina = await documento.getPage(numero);
                const base = pagina.getViewport({ scale: 1 });
                const ticket = base.width < 400;
                // Margen blanco alrededor del texto: el PDF no queda pegado al borde.
                const margen = ticket ? 20 : 36;
                const ancho = Math.min(
                    base.width * PUNTO,
                    espacio - margen * 2,
                );
                const nitidez = window.devicePixelRatio || 1;
                const vista = pagina.getViewport({
                    scale: (ancho / base.width) * nitidez,
                });
                const lienzo = document.createElement('canvas');
                lienzo.width = Math.floor(vista.width);
                lienzo.height = Math.floor(vista.height);
                lienzo.style.width = `${ancho}px`;
                lienzo.style.height = `${vista.height / nitidez}px`;
                lienzo.setAttribute('role', 'img');
                lienzo.setAttribute(
                    'aria-label',
                    `${titulo}, hoja ${numero} de ${documento.numPages}`,
                );
                await pagina.render({ canvas: lienzo, viewport: vista })
                    .promise;

                const hoja = document.createElement('div');
                hoja.className = 'rounded-xl bg-white shadow-2xl';
                hoja.style.padding = `${margen}px`;
                hoja.append(lienzo);
                dibujadas.push(hoja);
            }

            await documento.loadingTask.destroy();

            if (vigente) {
                hojas.replaceChildren(...dibujadas);
                setListo(archivo);
            }
        })().catch(() => {
            if (vigente) {
                onError('No se pudo mostrar el PDF en este dispositivo.');
            }
        });

        return () => {
            vigente = false;
        };
    }, [archivo, espacio, titulo, onError]);

    return (
        <div ref={marco} className="w-full">
            <div
                ref={destino}
                className={cn(
                    'mx-auto flex w-fit flex-col items-center gap-4 transition-opacity duration-300',
                    listo === archivo ? 'opacity-100' : 'opacity-0',
                )}
            />
            {listo !== archivo && (
                <Estado icono={null} titulo="Preparando el comprobante…" />
            )}
        </div>
    );
}

/** Imprime el PDF de la API sin abrir otra pestaña. */
function imprimirPdf(archivo: Blob, alternativa: () => void) {
    document.getElementById('impresion-pdf')?.remove();
    const url = URL.createObjectURL(archivo);
    const marco = document.createElement('iframe');
    marco.id = 'impresion-pdf';
    marco.title = 'Impresión del comprobante';
    marco.style.cssText =
        'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0';
    marco.onload = () => {
        try {
            marco.contentWindow?.focus();
            marco.contentWindow?.print();
        } catch {
            alternativa();
        }
    };
    marco.src = url;
    document.body.append(marco);
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

function formatoGuardado(): Formato {
    try {
        return localStorage.getItem(FORMATO) === 'a4' ? 'a4' : 'ticket';
    } catch {
        return 'ticket';
    }
}

type ResultadoVentaProps = {
    venta: VentaHecha;
    onImprimirTicket: () => void;
    onNuevaVenta: () => void;
};

/**
 * Al terminar: con comprobante electrónico, solo su PDF y sus acciones;
 * con nota de venta, el vuelto y el ticket.
 */
export function ResultadoVenta({
    venta,
    onImprimirTicket,
    onNuevaVenta,
}: ResultadoVentaProps) {
    useEffect(() => {
        if (venta.repetida) {
            toast.info(
                'Esta venta ya se había registrado en el primer intento. No se cobró dos veces.',
            );
        }
    }, [venta.repetida]);

    return venta.comprobante ? (
        <Visor
            venta={venta}
            onImprimirTicket={onImprimirTicket}
            onNuevaVenta={onNuevaVenta}
        />
    ) : (
        <SinComprobante
            venta={venta}
            onImprimirTicket={onImprimirTicket}
            onNuevaVenta={onNuevaVenta}
        />
    );
}

function SinComprobante({
    venta,
    onImprimirTicket,
    onNuevaVenta,
}: ResultadoVentaProps) {
    const fiada = Number(venta.saldo) > 0;

    return (
        <div className="space-y-5 overflow-y-auto px-6 pt-2 pb-6">
            <div className="flex flex-col items-center gap-1 rounded-2xl bg-muted px-4 py-6 text-center">
                <span className="mb-2 flex size-12 animate-in items-center justify-center rounded-full bg-primary text-primary-foreground duration-300 zoom-in-50">
                    <Check
                        className="size-6"
                        strokeWidth={2.5}
                        aria-hidden="true"
                    />
                </span>
                <p className="text-sm text-muted-foreground">
                    {fiada ? 'Queda debiendo' : 'Vuelto'}
                </p>
                <p className="text-5xl font-semibold tracking-tight tabular-nums">
                    {formatearSoles(fiada ? venta.saldo : venta.vuelto)}
                </p>
                <p className="mt-1 text-sm text-muted-foreground">
                    Total {formatearSoles(venta.total)}
                    {aCentimos(venta.redondeo) > 0 &&
                        ` · redondeo ${formatearSoles(venta.redondeo)}`}
                </p>
            </div>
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

function Visor({ venta, onImprimirTicket, onNuevaVenta }: ResultadoVentaProps) {
    const {
        comprobante: actual,
        siguiendo,
        ocupado,
        actualizar,
    } = useComprobante(venta);
    const comprobante = actual as ComprobanteVenta;
    const [formato, setFormato] = useState<Formato>(formatoGuardado);
    const [bajando, setBajando] = useState<'xml' | 'cdr' | null>(null);
    const [enviando, setEnviando] = useState(false);
    const [fallo, setFallo] = useState<string | null>(null);
    const { pdf, error, reintentar } = usePdf(
        comprobante.pdf
            ? rutaPdf.url(venta.id, {
                  query: formato === 'a4' ? { formato: 'a4' } : {},
              })
            : null,
        `${comprobante.numero}${formato === 'ticket' ? '-ticket' : ''}`,
    );
    const alFallar = useCallback((mensaje: string) => setFallo(mensaje), []);

    const elegirFormato = (nuevo: string) => {
        if (nuevo === 'a4' || nuevo === 'ticket') {
            setFormato(nuevo);
            setFallo(null);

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

    const problema = error ?? fallo;
    const sinPdf = 'El PDF estará listo cuando la API registre el comprobante.';

    return (
        <div className="relative flex h-full min-h-0 flex-col">
            <div className="scrollbar-none flex min-h-0 flex-1 items-start justify-center overflow-y-auto px-4 pt-6 pb-32 sm:pt-10">
                {pdf && !fallo ? (
                    <Hojas
                        key={`${formato}-${pdf.nombre}`}
                        archivo={pdf.archivo}
                        titulo={comprobante.nombre}
                        onError={alFallar}
                    />
                ) : problema ? (
                    <Estado
                        icono={FileWarning}
                        titulo="No se pudo mostrar el PDF"
                        detalle={problema}
                    >
                        <div className="flex flex-wrap justify-center gap-2">
                            {pdf && (
                                <Button
                                    variant="secondary"
                                    onClick={() =>
                                        guardarArchivo(pdf.archivo, pdf.nombre)
                                    }
                                >
                                    <Download /> Descargar PDF
                                </Button>
                            )}
                            <Button
                                variant="secondary"
                                onClick={() => {
                                    setFallo(null);
                                    reintentar();
                                }}
                            >
                                <RefreshCw /> Reintentar
                            </Button>
                        </div>
                    </Estado>
                ) : comprobante.pdf || siguiendo ? (
                    <Estado
                        icono={null}
                        titulo={
                            comprobante.pdf
                                ? 'Cargando el comprobante…'
                                : 'Generando el comprobante…'
                        }
                        detalle={`${comprobante.nombre} · lo genera la API de facturación.`}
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
            </div>

            <Tooltip>
                <TooltipTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="absolute top-4 right-4 size-10 rounded-full flotante"
                        onClick={onNuevaVenta}
                        aria-label="Cerrar"
                    >
                        <X />
                    </Button>
                </TooltipTrigger>
                <TooltipContent>Cerrar (Esc)</TooltipContent>
            </Tooltip>

            {/* En el celular la barra no alcanza: el estado flota arriba. */}
            <EstadoSunat
                comprobante={comprobante}
                esperando={siguiendo || ocupado}
                className="absolute top-4 left-4 max-w-[calc(100%-5rem)] rounded-full flotante p-1.5 sm:hidden"
            />
            <div
                role="toolbar"
                aria-label="Acciones del comprobante"
                className="absolute bottom-4 left-1/2 scrollbar-none flex max-w-[calc(100%-1.5rem)] -translate-x-1/2 animate-in items-center gap-1 overflow-x-auto rounded-2xl flotante p-1.5 duration-300 fade-in-0 slide-in-from-bottom-4"
            >
                <EstadoSunat
                    comprobante={comprobante}
                    esperando={siguiendo || ocupado}
                    className="pr-1 pl-1.5 max-sm:hidden"
                />
                <Accion
                    icono={RefreshCw}
                    etiqueta={
                        comprobante.consultable
                            ? 'Consultar estado ante SUNAT'
                            : 'Actualizar estado'
                    }
                    cargando={ocupado}
                    onClick={() => void actualizar()}
                />
                <Separador />
                <ToggleGroup
                    type="single"
                    aria-label="Tamaño del comprobante"
                    value={formato}
                    onValueChange={elegirFormato}
                    className="shrink-0 rounded-xl bg-muted p-0.5"
                >
                    {(
                        [
                            ['ticket', `${comprobante.ticket_mm} mm`],
                            ['a4', 'A4'],
                        ] as const
                    ).map(([valor, texto]) => (
                        <ToggleGroupItem
                            key={valor}
                            value={valor}
                            className="h-8 rounded-lg px-2.5 text-xs whitespace-nowrap data-[state=on]:bg-background data-[state=on]:shadow-none"
                        >
                            {texto}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <Separador />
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
                <Accion
                    icono={Send}
                    etiqueta="Enviar al cliente"
                    motivo={
                        comprobante.compartible
                            ? null
                            : comprobante.sin_compartir
                    }
                    onClick={() => setEnviando(true)}
                />
                <Accion
                    icono={Printer}
                    etiqueta="Imprimir"
                    onClick={() =>
                        pdf
                            ? imprimirPdf(pdf.archivo, onImprimirTicket)
                            : onImprimirTicket()
                    }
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

            <Modal
                abierto={enviando}
                onCerrar={() => setEnviando(false)}
                icono={Send}
                titulo="Enviar al cliente"
                descripcion={comprobante.nombre}
            >
                {enviando && (
                    <EnviarComprobante
                        venta={venta.id}
                        onCerrar={() => setEnviando(false)}
                    />
                )}
            </Modal>
        </div>
    );
}

function EstadoSunat({
    comprobante,
    esperando,
    className,
}: {
    comprobante: ComprobanteVenta;
    esperando: boolean;
    className?: string;
}) {
    return (
        <div
            className={cn('flex shrink-0 items-center gap-1.5', className)}
            aria-live="polite"
        >
            {esperando && (
                <Spinner
                    className="size-3.5 text-muted-foreground"
                    aria-label="Esperando a SUNAT"
                />
            )}
            <Tooltip>
                <TooltipTrigger asChild>
                    <span tabIndex={0} className="min-w-0 rounded-full">
                        <EstadoComprobante
                            estado={comprobante.estado}
                            nombre={`SUNAT: ${comprobante.estado_nombre}`}
                            tono={comprobante.tono}
                            className="h-7 max-w-full truncate px-2.5"
                        />
                    </span>
                </TooltipTrigger>
                <TooltipContent className="max-w-72">
                    <EstadoDetalle comprobante={comprobante} />
                </TooltipContent>
            </Tooltip>
        </div>
    );
}

/** Lo que dijo SUNAT, al pasar sobre el estado. */
function EstadoDetalle({ comprobante }: { comprobante: ComprobanteVenta }) {
    return (
        <div className="space-y-1.5 py-0.5">
            <p className="font-medium">
                {comprobante.nombre}
                <span className="font-normal opacity-80">
                    {' · '}
                    {[comprobante.modo_envio, comprobante.entorno]
                        .filter(Boolean)
                        .join(' · ')}
                </span>
            </p>
            {comprobante.situacion === 'resumen' && (
                <p className="opacity-80">
                    SUNAT la recibe con el resumen diario. Hasta su respuesta
                    sigue pendiente, aunque el PDF ya vale para el cliente.
                </p>
            )}
            {comprobante.mensaje && (
                <p className="opacity-80">{comprobante.mensaje}</p>
            )}
            {comprobante.observaciones.length > 0 && (
                <ul className="list-disc pl-4 opacity-80">
                    {comprobante.observaciones.map((nota) => (
                        <li key={nota}>{nota}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function Separador() {
    return (
        <span
            aria-hidden="true"
            className="mx-0.5 h-5 w-px shrink-0 bg-foreground/10"
        />
    );
}

/** Un botón de la barra. Sin el recurso queda deshabilitado y dice por qué. */
function Accion({
    icono: Icono,
    etiqueta,
    motivo = null,
    cargando = false,
    onClick,
}: {
    icono: LucideIcon;
    etiqueta: string;
    /** Por qué no se puede todavía. */
    motivo?: string | null;
    cargando?: boolean;
    onClick: () => void;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                {/* Un botón deshabilitado no recibe el puntero: el aviso va en su envoltura. */}
                <span className="inline-flex shrink-0">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-9 rounded-xl text-muted-foreground transition-colors hover:bg-foreground/8 hover:text-primary-texto"
                        aria-label={
                            motivo ? `${etiqueta}: ${motivo}` : etiqueta
                        }
                        disabled={motivo !== null || cargando}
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
    detalle?: string;
    children?: ReactNode;
}) {
    return (
        <div
            className="mx-auto mt-[18vh] flex max-w-sm animate-in flex-col items-center gap-3 rounded-2xl bg-background p-6 text-center duration-300 fade-in-0"
            role="status"
        >
            <span className="flex size-12 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                {Icono ? (
                    <Icono className="size-6" aria-hidden="true" />
                ) : (
                    <Spinner className="size-5" />
                )}
            </span>
            <div className="space-y-1">
                <p className="font-medium">{titulo}</p>
                {detalle && (
                    <p className="text-sm text-muted-foreground">{detalle}</p>
                )}
            </div>
            {children}
        </div>
    );
}

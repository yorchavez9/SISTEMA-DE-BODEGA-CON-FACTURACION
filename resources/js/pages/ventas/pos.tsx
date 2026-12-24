import { FormularioApertura } from '@/components/caja/formulario-apertura';
import type { CajaDisponible } from '@/components/caja/formulario-apertura';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Banknote,
    ChevronUp,
    CirclePause,
    CircleCheckBig,
    ClipboardList,
    Keyboard,
    Package,
    TriangleAlert,
    UserPlus,
    UserRound,
    Wallet,
} from 'lucide-react';
import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import { toast } from 'sonner';
import { Modal } from '@/components/shared/modal';
import type { Opcion } from '@/components/shared/seleccion';
import { FormularioCliente } from '@/components/terceros/formulario-cliente';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearSoles } from '@/lib/formato';
import { ErrorHttp, pedir } from '@/lib/http';
import { imprimir } from '@/lib/imprimir';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import {
    cargar as cargarCotizacion,
    imprimir as imprimirCotizacion,
    store as guardarCotizacion,
} from '@/routes/cotizaciones';
import { clientes, productos } from '@/routes/pos';
import {
    destroy as quitarEspera,
    recuperar,
    store as guardarEspera,
} from '@/routes/pos/espera';
import { ticket } from '@/routes/ventas';
import {
    agregarProducto,
    carritoVacio,
    faltaStock,
    paraEnviar,
    reconstruir,
    totalCarrito,
    unidadesEnCarrito,
    useCarrito,
} from './carrito';
import type {
    ClientePos,
    CotizacionEnCarrito,
    Linea,
    LineaGuardada,
    ProductoPos,
} from './carrito';
import { Catalogo } from './catalogo';
import { FormularioCobro } from './cobro';
import type { OpcionesCobro, VentaHecha } from './cobro';
import {
    ElegirCliente,
    FormularioCotizacion,
    FormularioEspera,
    FormularioLinea,
    ListaEsperas,
} from './modales-pos';
import type { Espera } from './modales-pos';
import { FACTURA, PanelCarrito, RUC } from './panel-carrito';
import { ResultadoVenta } from './resultado-venta';

type Props = OpcionesCobro & {
    sucursal: { id: number; nombre: string };
    /** Nombre de la caja abierta por el usuario. */
    caja: string | null;
    cajas: CajaDisponible[];
    sin_regimen: boolean;
    categorias: { id: number; nombre: string }[];
    tipos_doc: Opcion[];
    esperas: Espera[];
};

type Ventana =
    | 'caja'
    | 'cliente'
    | 'cliente-nuevo'
    | 'cobro'
    | 'hecha'
    | 'espera'
    | 'esperas'
    | 'cotizar'
    | null;

const avisar = (error: unknown) =>
    toast.error(
        error instanceof ErrorHttp
            ? error.message
            : 'El sistema no pudo responder. Vuelve a intentarlo.',
    );

const sinCambios = () => () => {};

/** El carrito vive junto al catálogo desde este ancho; antes, en un panel. */
const escritorio =
    typeof window === 'undefined'
        ? undefined
        : window.matchMedia('(min-width: 1024px)');

const alCambiarAncho = (avisar: () => void) => {
    escritorio?.addEventListener('change', avisar);

    return () => escritorio?.removeEventListener('change', avisar);
};

const ATAJOS = [
    ['F2', 'Buscar o escanear'],
    ['Enter', 'Agregar lo escaneado'],
    ['Esc', 'Borrar la búsqueda'],
    ['F4', 'Elegir cliente'],
    ['F8', 'Poner en espera'],
    ['F9', 'Cobrar'],
] as const;

export default function Pos(props: Props) {
    const enNavegador = useSyncExternalStore(
        sinCambios,
        () => true,
        () => false,
    );

    return (
        <>
            <Head title="Vender" />
            {/* El carrito se guarda en el navegador, así que no se dibuja en el servidor. */}
            {enNavegador && (
                <PantallaDeVenta key={props.sucursal.id} {...props} />
            )}
        </>
    );
}

function PantallaDeVenta({
    sucursal,
    caja,
    cajas,
    sin_regimen,
    categorias,
    tipos_doc,
    esperas,
    ...cobro
}: Props) {
    const { auth } = usePage().props;
    const puede = usePermisos();
    const cobra = puede('ventas.cobrar');
    const [carrito, setCarrito] = useCarrito(
        `carrito:${auth.user.id}:${sucursal.id}`,
    );
    const { lineas, cliente } = carrito;
    const cotizacion = carrito.cotizacion ?? null;
    const [ventana, setVentana] = useState<Ventana>(
        cobra && caja === null && !sin_regimen ? 'caja' : null,
    );
    const [editada, setEditada] = useState<Linea | null>(null);
    const [hecha, setHecha] = useState<VentaHecha | null>(null);
    const [version, setVersion] = useState(0);
    const [ocupado, setOcupado] = useState(false);
    const [documento, setDocumento] = useState(cobro.preferencias.documento);
    const [panel, setPanel] = useState(false);
    const ancho = useSyncExternalStore(
        alCambiarAncho,
        () => escritorio?.matches ?? true,
        () => true,
    );
    const entrada = useRef<HTMLInputElement>(null);
    const volverACobro = useRef(false);

    const hayModal = ventana !== null || editada !== null;
    const resultado = ventana === 'cobro' ? null : hecha;
    const problema = faltaStock(lineas);
    const cobrable =
        lineas.length > 0 && problema === null && cobra && !sin_regimen;
    const total = totalCarrito(lineas);
    const enCarrito = useMemo(() => unidadesEnCarrito(lineas), [lineas]);
    const cerrar = () => {
        volverACobro.current = false;
        setVentana(null);
    };
    const setLineas = useCallback(
        (cambio: (lineas: Linea[]) => Linea[]) =>
            setCarrito((actual) => ({
                ...actual,
                lineas: cambio(actual.lineas),
            })),
        [setCarrito],
    );

    /** Trae precios y stock vigentes de lo que hay en el carrito. */
    const cargar = useCallback(
        async (guardadas: LineaGuardada[]) => {
            if (guardadas.length === 0) {
                return;
            }

            const vigentes = await pedir<ProductoPos[]>(
                productos({
                    query: {
                        ids: [
                            ...new Set(
                                guardadas.map(({ producto_id }) => producto_id),
                            ),
                        ],
                    },
                }),
            );
            const nuevas = reconstruir(guardadas, vigentes);

            if (nuevas.length < guardadas.length) {
                toast.warning(
                    'Se quitaron productos que ya no están a la venta.',
                );
            }

            setLineas(() => nuevas);
        },
        [setLineas],
    );

    // El carrito recuperado tras una recarga puede tener precios viejos.
    const inicial = useRef(lineas);
    useEffect(() => {
        cargar(paraEnviar(inicial.current)).catch(avisar);
    }, [cargar]);

    // El lector escribe donde esté el foco: siempre vuelve al buscador. En
    // pantallas táctiles no, porque abriría el teclado.
    useEffect(() => {
        if (hayModal || !window.matchMedia('(pointer: fine)').matches) {
            return;
        }

        const espera = setTimeout(() => entrada.current?.focus(), 50);

        return () => clearTimeout(espera);
    }, [hayModal]);

    const abrirCobro = () => {
        if (cobrable) {
            setHecha(null);
            setVentana(caja === null ? 'caja' : 'cobro');
        }
    };

    useEffect(() => {
        const alPulsar = (evento: KeyboardEvent) => {
            const accion = {
                F2: () => entrada.current?.focus(),
                F4: () => setVentana('cliente'),
                F8: () => setVentana(lineas.length > 0 ? 'espera' : 'esperas'),
                F9: abrirCobro,
            }[evento.key];

            if (accion) {
                // También con un modal abierto, para que el navegador no use la tecla.
                evento.preventDefault();

                if (!hayModal) {
                    accion();
                }
            }
        };

        window.addEventListener('keydown', alPulsar);

        return () => window.removeEventListener('keydown', alPulsar);
    });

    const agregar = (producto: ProductoPos, presentacion: number | null) => {
        // Una etiqueta de la balanza ya trae el peso exacto.
        const pesado = presentacion === null ? (producto.peso ?? null) : null;
        const cantidad = pesado ?? '1';
        const nuevas = agregarProducto(
            lineas,
            producto,
            presentacion,
            cantidad,
        );
        const falta = faltaStock(
            nuevas.filter((linea) => linea.producto.id === producto.id),
        );

        if (falta) {
            toast.error(falta);

            return;
        }

        setLineas((actuales) =>
            agregarProducto(actuales, producto, presentacion, cantidad),
        );

        if (pesado !== null) {
            return;
        }

        // Lo que se pesa necesita su cantidad exacta.
        if (producto.decimales && presentacion === null) {
            setEditada(
                nuevas.find(
                    (linea) =>
                        linea.producto.id === producto.id &&
                        linea.presentacion_id === null,
                ) ?? null,
            );
        }
    };

    const cambiarCantidad = (linea: Linea, paso: number) => {
        const cantidad = Number(linea.cantidad) + paso;

        if (cantidad <= 0) {
            setLineas((actuales) =>
                actuales.filter(({ clave }) => clave !== linea.clave),
            );
        } else {
            setLineas((actuales) =>
                actuales.map((otra) =>
                    otra.clave === linea.clave
                        ? {
                              ...otra,
                              cantidad: String(
                                  Math.round(cantidad * 1000) / 1000,
                              ),
                          }
                        : otra,
                ),
            );
        }
    };

    const alCobrar = (venta: VentaHecha) => {
        setHecha(venta);
        setVentana('hecha');
        setCarrito(carritoVacio());
        setVersion((actual) => actual + 1);
        setPanel(false);
        setDocumento(cobro.preferencias.documento);

        if (cobro.preferencias.imprimir && !venta.repetida) {
            imprimir(ticket.url(venta.id));
        }
    };

    const ponerEnEspera = async (nota: string) => {
        setOcupado(true);

        try {
            await pedir(guardarEspera(), {
                sucursal_id: sucursal.id,
                cliente_id: cliente?.id ?? null,
                nota: nota || null,
                lineas: paraEnviar(lineas),
            });
            setCarrito(carritoVacio());
            cerrar();
            toast.success('Venta en espera.');
            router.reload({ only: ['esperas'] });
        } catch (error) {
            avisar(error);
        } finally {
            setOcupado(false);
        }
    };

    const cotizar = async (dias: number, nota: string) => {
        setOcupado(true);

        try {
            const guardada = await pedir<{ id: number; numero: string }>(
                guardarCotizacion(),
                {
                    sucursal_id: sucursal.id,
                    cliente_id: cliente?.id ?? null,
                    dias,
                    nota: nota || null,
                    lineas: paraEnviar(lineas),
                },
            );
            setCarrito(carritoVacio());
            cerrar();
            toast.success(`${guardada.numero} guardada.`, {
                action: {
                    label: 'Imprimir',
                    onClick: () =>
                        imprimir(imprimirCotizacion.url(guardada.id)),
                },
            });
        } catch (error) {
            avisar(error);
        } finally {
            setOcupado(false);
        }
    };

    // Desde Cotizaciones › Vender: ?cotizacion=ID carga sus productos una vez.
    const pedida = useRef(
        new URLSearchParams(window.location.search).get('cotizacion'),
    );
    useEffect(() => {
        const id = Number(pedida.current);
        pedida.current = null;

        if (!id) {
            return;
        }

        window.history.replaceState(null, '', window.location.pathname);

        if (inicial.current.length > 0) {
            toast.error(
                'Cobra o pon en espera la venta actual antes de cargar la cotización.',
            );

            return;
        }

        pedir<{
            id: number;
            numero: string;
            total: string;
            cliente: ClientePos | null;
            lineas: LineaGuardada[];
        }>(cargarCotizacion(id), {})
            .then(async (traida) => {
                const enCarrito: CotizacionEnCarrito = {
                    id: traida.id,
                    numero: traida.numero,
                    total: traida.total,
                };
                setCarrito({
                    ...carritoVacio(),
                    cliente: traida.cliente,
                    cotizacion: enCarrito,
                });
                await cargar(traida.lineas);
            })
            .catch(avisar);
    }, [cargar, setCarrito]);

    const recuperarEspera = async (id: number) => {
        if (ocupado) {
            return;
        }

        setOcupado(true);

        try {
            const guardada = await pedir<{
                lineas: LineaGuardada[];
                cliente: ClientePos | null;
            }>(recuperar(id), {});
            setCarrito({ ...carritoVacio(), cliente: guardada.cliente });
            cerrar();
            await cargar(guardada.lineas);
        } catch (error) {
            avisar(error);
        } finally {
            setOcupado(false);
            router.reload({ only: ['esperas'] });
        }
    };

    const elegirCliente = (elegido: ClientePos | null) => {
        setCarrito((actual) => ({ ...actual, cliente: elegido }));

        // Si se pidió desde el cobro, se vuelve a él.
        if (volverACobro.current && elegido?.tipo_doc === RUC) {
            volverACobro.current = false;
            setVentana('cobro');

            return;
        }

        volverACobro.current = false;
        cerrar();
    };

    const elegirDocumento = (elegido: string, desdeCobro = false) => {
        setDocumento(elegido);

        // La factura exige un cliente con RUC: se pide de una vez.
        if (elegido === FACTURA && cliente?.tipo_doc !== RUC) {
            volverACobro.current = desdeCobro;
            setVentana('cliente');
        }
    };

    const quitarLinea = (linea: Linea) =>
        setLineas((actuales) =>
            actuales.filter(({ clave }) => clave !== linea.clave),
        );

    const carritoProps = {
        lineas,
        cliente,
        cotizacion,
        onQuitarCotizacion: () =>
            setCarrito((actual) => ({ ...actual, cotizacion: null })),
        onCotizar: () => setVentana('cotizar'),
        documento,
        documentos: cobro.documentos,
        problema,
        cobra,
        cobrable,
        onDocumento: elegirDocumento,
        onCliente: () => setVentana('cliente'),
        onEditar: setEditada,
        onCantidad: cambiarCantidad,
        onQuitar: quitarLinea,
        onVaciar: () => setCarrito(carritoVacio()),
        onEspera: () => setVentana('espera'),
        onCobrar: abrirCobro,
    };

    return (
        <div className="flex h-dvh flex-col bg-background">
            <header className="flex h-14 shrink-0 items-center justify-between gap-2 px-3 sm:px-4">
                <div className="flex min-w-0 items-center gap-2">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="shrink-0"
                        asChild
                    >
                        <Link href={dashboard()} aria-label="Salir al inicio">
                            <ArrowLeft />
                        </Link>
                    </Button>
                    <div className="min-w-0">
                        <h1 className="truncate text-sm leading-tight font-semibold">
                            {sucursal.nombre}
                        </h1>
                        <p className="truncate text-xs text-muted-foreground">
                            {caja ?? (cobra ? 'Caja cerrada' : 'Sin caja')} ·{' '}
                            {auth.user.name}
                        </p>
                    </div>
                </div>
                <div className="flex shrink-0 items-center gap-1.5">
                    {cobra && caja === null && !sin_regimen && (
                        <Button size="sm" onClick={() => setVentana('caja')}>
                            <Wallet /> Abrir caja
                        </Button>
                    )}
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setVentana('esperas')}
                        aria-label={`Ventas en espera: ${esperas.length}`}
                    >
                        <CirclePause />
                        <span className="hidden sm:inline">En espera</span>
                        {esperas.length > 0 && (
                            <span className="rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground tabular-nums">
                                {esperas.length}
                            </span>
                        )}
                    </Button>
                    <Popover>
                        <PopoverTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="hidden md:inline-flex"
                                aria-label="Atajos de teclado"
                            >
                                <Keyboard />
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent align="end" className="w-64 p-3">
                            <p className="mb-2 text-sm font-medium">
                                Atajos de teclado
                            </p>
                            <dl className="space-y-1.5 text-sm">
                                {ATAJOS.map(([tecla, accion]) => (
                                    <div
                                        key={tecla}
                                        className="flex items-center justify-between gap-3"
                                    >
                                        <dt className="text-muted-foreground">
                                            {accion}
                                        </dt>
                                        <dd>
                                            <kbd className="rounded-md bg-muted px-1.5 py-0.5 font-sans text-xs">
                                                {tecla}
                                            </kbd>
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </PopoverContent>
                    </Popover>
                </div>
            </header>
            {sin_regimen && (
                <p
                    role="alert"
                    className="mx-3 mb-2 flex items-start gap-2 rounded-xl bg-aviso/15 px-4 py-2.5 text-sm text-aviso-foreground sm:mx-4"
                >
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                    Para cobrar falta elegir el régimen tributario de la empresa
                    de esta sucursal en Configuración, Empresas.
                </p>
            )}
            <main className="flex min-h-0 flex-1 gap-4 px-3 pb-3 sm:px-4 sm:pb-4">
                <section
                    aria-label="Catálogo"
                    className={cn(
                        'flex min-h-0 min-w-0 flex-1 flex-col',
                        !ancho && 'pb-20',
                    )}
                >
                    <Catalogo
                        categorias={categorias}
                        entrada={entrada}
                        version={version}
                        enCarrito={enCarrito}
                        onElegir={agregar}
                    />
                </section>
                {ancho && (
                    <aside
                        aria-label="Carrito"
                        className="flex min-h-0 w-96 shrink-0 flex-col rounded-2xl bg-card xl:w-md"
                    >
                        <PanelCarrito {...carritoProps} />
                    </aside>
                )}
            </main>

            {!ancho && (
                <>
                    {/* Siempre a la vista: el total y la forma de llegar al cobro. */}
                    <div className="fixed inset-x-3 bottom-3 z-30 flex items-center gap-2 rounded-2xl flotante p-2 sm:inset-x-4">
                        <button
                            type="button"
                            className="flex min-w-0 flex-1 items-center gap-3 rounded-xl px-3 py-1.5 text-left transition-colors hover:bg-accent focus-visible:foco"
                            onClick={() => setPanel(true)}
                            aria-label="Ver carrito"
                        >
                            <span className="relative">
                                <ChevronUp className="size-5 text-muted-foreground" />
                            </span>
                            <span className="min-w-0">
                                <span className="block text-xs text-muted-foreground">
                                    {lineas.length === 0
                                        ? 'Carrito vacío'
                                        : `${lineas.length} ${lineas.length === 1 ? 'producto' : 'productos'}`}
                                </span>
                                <span className="block text-lg leading-tight font-semibold tabular-nums">
                                    {formatearSoles(total / 100)}
                                </span>
                            </span>
                        </button>
                        {cobra ? (
                            <Button
                                size="lg"
                                className="h-12 rounded-xl px-5"
                                disabled={!cobrable}
                                onClick={abrirCobro}
                            >
                                <Banknote /> Cobrar
                            </Button>
                        ) : (
                            <Button
                                size="lg"
                                className="h-12 rounded-xl"
                                onClick={() => setPanel(true)}
                            >
                                Ver carrito
                            </Button>
                        )}
                    </div>
                    <Sheet open={panel} onOpenChange={setPanel}>
                        <SheetContent
                            side="bottom"
                            className="h-[88dvh] gap-0 rounded-t-3xl bg-card p-0"
                        >
                            <SheetTitle className="sr-only">Carrito</SheetTitle>
                            <SheetDescription className="sr-only">
                                Productos, cliente y total de la venta
                            </SheetDescription>
                            <div
                                aria-hidden="true"
                                className="mx-auto mt-2 h-1.5 w-12 shrink-0 rounded-full bg-muted-foreground/25"
                            />
                            <PanelCarrito
                                {...carritoProps}
                                enPanel
                                onCobrar={() => {
                                    setPanel(false);
                                    abrirCobro();
                                }}
                            />
                        </SheetContent>
                    </Sheet>
                </>
            )}

            <Modal
                abierto={ventana === 'caja'}
                onCerrar={cerrar}
                icono={Wallet}
                titulo="Abrir caja"
                descripcion={`Para cobrar en ${sucursal.nombre}`}
            >
                <FormularioApertura cajas={cajas} onCerrar={cerrar} />
            </Modal>
            <Modal
                abierto={ventana === 'cliente'}
                onCerrar={cerrar}
                icono={UserRound}
                titulo="Cliente"
                descripcion="Para factura, fiado o boleta con documento"
            >
                <ElegirCliente
                    elegido={cliente}
                    creaClientes={puede('clientes.gestionar')}
                    onNuevo={() => setVentana('cliente-nuevo')}
                    onElegir={elegirCliente}
                />
            </Modal>
            <Modal
                abierto={ventana === 'cliente-nuevo'}
                onCerrar={cerrar}
                icono={UserPlus}
                titulo="Nuevo cliente"
                descripcion="Quedará elegido en esta venta"
            >
                <FormularioCliente
                    cliente={null}
                    tipos={tipos_doc}
                    onCerrar={cerrar}
                    onCreado={(id) => {
                        pedir<ClientePos[]>(clientes({ query: { id } }))
                            .then(([nuevo]) => elegirCliente(nuevo ?? null))
                            .catch(avisar);
                    }}
                />
            </Modal>
            {/* Un solo modal para cobrar y ver el resultado: al cambiar de uno a
                otro se perdería el foco y Enter no pasaría a la siguiente venta. */}
            <Modal
                abierto={ventana === 'cobro' || ventana === 'hecha'}
                onCerrar={cerrar}
                desnudo={resultado?.comprobante != null}
                icono={resultado ? CircleCheckBig : Banknote}
                titulo={resultado ? `${resultado.nombre} registrada` : 'Cobrar'}
                descripcion={
                    resultado?.documento ??
                    cliente?.nombre ??
                    'Venta sin cliente'
                }
            >
                {resultado ? (
                    <ResultadoVenta
                        venta={resultado}
                        onImprimirTicket={() =>
                            imprimir(ticket.url(resultado.id))
                        }
                        onNuevaVenta={cerrar}
                    />
                ) : (
                    <FormularioCobro
                        {...cobro}
                        carrito={carrito}
                        documento={documento}
                        onCobrada={alCobrar}
                        onDocumento={(elegido) =>
                            elegirDocumento(elegido, true)
                        }
                        onRechazada={() => {
                            cargar(paraEnviar(lineas)).catch(avisar);
                            setVersion((actual) => actual + 1);
                        }}
                    />
                )}
            </Modal>
            <Modal
                abierto={ventana === 'espera'}
                onCerrar={cerrar}
                icono={CirclePause}
                titulo="Poner en espera"
                descripcion="Otra caja de esta sucursal también podrá cobrarla"
            >
                <FormularioEspera
                    procesando={ocupado}
                    onGuardar={(nota) => void ponerEnEspera(nota)}
                />
            </Modal>
            <Modal
                abierto={ventana === 'cotizar'}
                onCerrar={cerrar}
                icono={ClipboardList}
                titulo="Guardar como cotización"
                descripcion={`${cliente?.nombre ?? 'Sin cliente'} · ${formatearSoles(total / 100)}`}
            >
                <FormularioCotizacion
                    procesando={ocupado}
                    onGuardar={(dias, nota) => void cotizar(dias, nota)}
                />
            </Modal>
            <Modal
                abierto={ventana === 'esperas'}
                onCerrar={cerrar}
                icono={CirclePause}
                titulo="Ventas en espera"
                descripcion={sucursal.nombre}
            >
                <ListaEsperas
                    esperas={esperas}
                    bloqueada={lineas.length > 0}
                    onRecuperar={(id) => void recuperarEspera(id)}
                    onQuitar={(id) =>
                        router.visit(quitarEspera(id), {
                            preserveState: true,
                            preserveScroll: true,
                        })
                    }
                />
            </Modal>
            {editada && (
                <Modal
                    abierto
                    onCerrar={() => setEditada(null)}
                    icono={Package}
                    titulo={editada.producto.nombre}
                    descripcion="Cantidad, presentación y descuento"
                >
                    <FormularioLinea
                        linea={editada}
                        descuentoMaximo={
                            puede('ventas.descontar')
                                ? cobro.preferencias.descuento_maximo
                                : null
                        }
                        onGuardar={(nueva) => {
                            setLineas((actuales) =>
                                actuales.map((linea) =>
                                    linea.clave === nueva.clave ? nueva : linea,
                                ),
                            );
                            setEditada(null);
                        }}
                        onQuitar={() => {
                            setLineas((actuales) =>
                                actuales.filter(
                                    ({ clave }) => clave !== editada.clave,
                                ),
                            );
                            setEditada(null);
                        }}
                    />
                </Modal>
            )}
        </div>
    );
}

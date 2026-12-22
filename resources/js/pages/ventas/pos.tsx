import { FormularioApertura } from '@/components/caja/formulario-apertura';
import type { CajaDisponible } from '@/components/caja/formulario-apertura';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Banknote,
    CirclePause,
    CircleCheckBig,
    Minus,
    Package,
    Plus,
    ShoppingCart,
    UserPlus,
    UserRound,
    Wallet,
} from 'lucide-react';
import {
    useCallback,
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import { toast } from 'sonner';
import { Modal } from '@/components/shared/modal';
import type { Opcion } from '@/components/shared/seleccion';
import { FormularioCliente } from '@/components/terceros/formulario-cliente';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { usePermisos } from '@/hooks/use-permisos';
import { formatearCantidad, formatearSoles } from '@/lib/formato';
import { ErrorHttp, pedir } from '@/lib/http';
import { imprimir } from '@/lib/imprimir';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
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
    precioDe,
    escalaDe,
    siguienteEscala,
    presentacionDe,
    reconstruir,
    totalCarrito,
    totalDe,
    useCarrito,
} from './carrito';
import type { ClientePos, Linea, LineaGuardada, ProductoPos } from './carrito';
import { Catalogo } from './catalogo';
import { FormularioCobro } from './cobro';
import type { OpcionesCobro, VentaHecha } from './cobro';
import {
    ElegirCliente,
    FormularioEspera,
    FormularioLinea,
    ListaEsperas,
    VentaLista,
} from './modales-pos';
import type { Espera } from './modales-pos';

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
    | null;

const avisar = (error: unknown) =>
    toast.error(
        error instanceof ErrorHttp
            ? error.message
            : 'El sistema no pudo responder. Vuelve a intentarlo.',
    );

const sinCambios = () => () => {};

/** El carrito se guarda en el navegador, así que no se dibuja en el servidor. */
/** Cuánto llevar para el siguiente precio por cantidad: ayuda a vender más. */
function Sugerencia({ linea }: { linea: Linea }) {
    const escala = siguienteEscala(linea);

    return (
        escala && (
            <span className="block text-xs font-medium text-primary-texto">
                Desde {formatearCantidad(escala.desde)}:{' '}
                {formatearSoles(escala.precio)} c/u
            </span>
        )
    );
}

export default function Pos(props: Props) {
    const enNavegador = useSyncExternalStore(
        sinCambios,
        () => true,
        () => false,
    );

    return (
        <>
            <Head title="Vender" />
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
    const [ventana, setVentana] = useState<Ventana>(
        cobra && caja === null && !sin_regimen ? 'caja' : null,
    );
    const [editada, setEditada] = useState<Linea | null>(null);
    const [hecha, setHecha] = useState<VentaHecha | null>(null);
    const [version, setVersion] = useState(0);
    const [ocupado, setOcupado] = useState(false);
    const [vista, setVista] = useState<'productos' | 'carrito'>('productos');
    const entrada = useRef<HTMLInputElement>(null);

    const hayModal = ventana !== null || editada !== null;
    const resultado = ventana === 'cobro' ? null : hecha;
    const problema = faltaStock(lineas);
    const cobrable = lineas.length > 0 && problema === null && cobra;
    const cerrar = () => setVentana(null);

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
        const nuevas = agregarProducto(lineas, producto, presentacion);
        const falta = faltaStock(
            nuevas.filter((linea) => linea.producto.id === producto.id),
        );

        if (falta) {
            toast.error(falta);

            return;
        }

        setLineas((actuales) =>
            agregarProducto(actuales, producto, presentacion),
        );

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
        setVista('productos');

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
        cerrar();
    };

    return (
        <div className="flex h-dvh flex-col bg-background">
            <header className="flex shrink-0 flex-wrap items-center justify-between gap-2 px-4 py-2">
                <div className="flex items-center gap-2">
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={dashboard()}>
                            <ArrowLeft /> Salir
                        </Link>
                    </Button>
                    <h1 className="text-sm font-medium">
                        {sucursal.nombre}
                        <span className="font-normal text-muted-foreground">
                            {caja && ` · ${caja}`} · {auth.user.name}
                        </span>
                    </h1>
                </div>
                <div className="flex gap-2">
                    {cobra && caja === null && !sin_regimen && (
                        <Button size="sm" onClick={() => setVentana('caja')}>
                            <Wallet /> Abrir caja
                        </Button>
                    )}
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setVentana('esperas')}
                    >
                        <CirclePause /> En espera ({esperas.length})
                    </Button>
                </div>
            </header>
            {sin_regimen && (
                <Alert className="m-4 mb-0 w-auto">
                    <AlertDescription>
                        Para cobrar falta elegir el régimen tributario de la
                        empresa de esta sucursal en Configuración, Empresas.
                    </AlertDescription>
                </Alert>
            )}
            <div
                role="group"
                aria-label="Vista"
                className="grid shrink-0 grid-cols-2 gap-1 p-2 lg:hidden"
            >
                <Button
                    variant={vista === 'productos' ? 'secondary' : 'ghost'}
                    aria-pressed={vista === 'productos'}
                    onClick={() => setVista('productos')}
                >
                    <Package /> Productos
                </Button>
                <Button
                    variant={vista === 'carrito' ? 'secondary' : 'ghost'}
                    aria-pressed={vista === 'carrito'}
                    onClick={() => setVista('carrito')}
                >
                    <ShoppingCart /> Carrito ({lineas.length})
                </Button>
            </div>
            <main className="flex min-h-0 flex-1">
                <section
                    aria-label="Productos"
                    className={cn(
                        'min-h-0 min-w-0 flex-1 flex-col lg:flex',
                        vista === 'productos' ? 'flex' : 'hidden',
                    )}
                >
                    <Catalogo
                        categorias={categorias}
                        entrada={entrada}
                        version={version}
                        onElegir={agregar}
                    />
                </section>
                <section
                    aria-label="Carrito"
                    className={cn(
                        'min-h-0 w-full flex-col bg-card lg:flex lg:w-104 lg:rounded-tl-2xl',
                        vista === 'carrito' ? 'flex' : 'hidden',
                    )}
                >
                    <button
                        type="button"
                        className="flex shrink-0 items-center gap-3 border-b border-background p-4 text-left hover:bg-accent focus-visible:bg-accent"
                        onClick={() => setVentana('cliente')}
                    >
                        <UserRound className="size-5 text-muted-foreground" />
                        <span className="min-w-0 flex-1">
                            <span className="block truncate font-medium">
                                {cliente?.nombre ?? 'Sin cliente'}
                            </span>
                            <span className="block text-sm text-muted-foreground">
                                {cliente
                                    ? cliente.num_doc
                                        ? `${cliente.tipo_nombre} ${cliente.num_doc}`
                                        : 'Sin documento'
                                    : 'Toca para elegir (F4)'}
                            </span>
                        </span>
                    </button>
                    <ul className="min-h-0 flex-1 divide-y divide-background overflow-y-auto">
                        {lineas.length === 0 && (
                            <li className="flex h-full flex-col items-center justify-center gap-2 p-8 text-center text-muted-foreground">
                                <ShoppingCart className="size-8" />
                                Escanea o toca un producto para empezar.
                            </li>
                        )}
                        {lineas.map((linea) => (
                            <li
                                key={linea.clave}
                                className="flex items-center gap-2 px-4 py-3"
                            >
                                <button
                                    type="button"
                                    className="min-w-0 flex-1 rounded text-left"
                                    aria-label={`Editar ${linea.producto.nombre}`}
                                    onClick={() => setEditada(linea)}
                                >
                                    <span className="block truncate font-medium">
                                        {linea.producto.nombre}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {presentacionDe(linea)?.nombre ??
                                            linea.producto.unidad}{' '}
                                        · {formatearSoles(precioDe(linea))}
                                        {escalaDe(linea) && ' por cantidad'}
                                        {Number(linea.descuento) > 0 &&
                                            ` · −${formatearSoles(linea.descuento)}`}
                                    </span>
                                    <Sugerencia linea={linea} />
                                </button>
                                <div className="flex items-center">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Menos ${linea.producto.nombre}`}
                                        onClick={() =>
                                            cambiarCantidad(linea, -1)
                                        }
                                    >
                                        <Minus />
                                    </Button>
                                    <span className="min-w-8 text-center font-medium tabular-nums">
                                        {linea.cantidad}
                                    </span>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Más ${linea.producto.nombre}`}
                                        onClick={() =>
                                            cambiarCantidad(linea, 1)
                                        }
                                    >
                                        <Plus />
                                    </Button>
                                </div>
                                <span className="w-20 text-right font-medium tabular-nums">
                                    {formatearSoles(totalDe(linea) / 100)}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <div className="shrink-0 space-y-3 border-t border-background p-4">
                        {problema && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {problema}
                            </p>
                        )}
                        <p className="flex items-end justify-between">
                            <span className="text-muted-foreground">Total</span>
                            <span className="text-3xl font-semibold tabular-nums">
                                {formatearSoles(totalCarrito(lineas) / 100)}
                            </span>
                        </p>
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                size="lg"
                                className="h-14"
                                disabled={lineas.length === 0}
                                onClick={() => setVentana('espera')}
                            >
                                <CirclePause /> Espera (F8)
                            </Button>
                            {cobra && (
                                <Button
                                    size="lg"
                                    className="h-14 flex-1 text-lg"
                                    disabled={!cobrable || sin_regimen}
                                    onClick={abrirCobro}
                                >
                                    <Banknote /> Cobrar (F9)
                                </Button>
                            )}
                        </div>
                    </div>
                </section>
            </main>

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
                icono={resultado ? CircleCheckBig : Banknote}
                titulo={resultado ? `${resultado.nombre} registrada` : 'Cobrar'}
                descripcion={
                    resultado?.documento ??
                    cliente?.nombre ??
                    'Venta sin cliente'
                }
            >
                {resultado ? (
                    <VentaLista
                        venta={resultado}
                        onImprimir={() => imprimir(ticket.url(resultado.id))}
                        onCerrar={cerrar}
                    />
                ) : (
                    <FormularioCobro
                        {...cobro}
                        carrito={carrito}
                        onCobrada={alCobrar}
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

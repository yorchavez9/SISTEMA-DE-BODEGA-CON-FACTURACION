import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useId,
    useMemo,
    useRef,
    useState,
} from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';

type Marcar = (id: string, titulo: string | null) => void;

const Pendientes = createContext<Marcar | null>(null);
type MarcarLocal = (sucio: boolean, id: string) => void;

const PendientesLocales = createContext<MarcarLocal | null>(null);

/**
 * Guarda de los formularios en línea: al salir de la página con cambios sin
 * guardar pide confirmación, en vez de perderlos en silencio.
 */
export function ProteccionCambios({ children }: { children: ReactNode }) {
    const pendientes = useRef(new Map<string, string>());
    const permitida = useRef(false);
    const [salida, setSalida] = useState<{
        titulos: string[];
        continuar: () => void;
    } | null>(null);

    useEffect(() => {
        const quitarAntes = router.on('before', (evento) => {
            const visita = evento.detail.visit;

            // Solo lo que cambia de página: las recargas parciales y lo que
            // conserva el estado no pierden lo escrito.
            if (
                permitida.current ||
                pendientes.current.size === 0 ||
                visita.method !== 'get' ||
                visita.prefetch ||
                visita.preserveState !== false
            ) {
                return;
            }

            evento.preventDefault();
            setSalida({
                titulos: [...new Set(pendientes.current.values())],
                continuar: () => {
                    permitida.current = true;
                    pendientes.current.clear();
                    router.visit(visita.url, {
                        method: 'get',
                        data: visita.data,
                        replace: visita.replace,
                        preserveScroll: visita.preserveScroll,
                    });
                },
            });
        });
        const quitarFin = router.on('finish', () => {
            permitida.current = false;
        });
        const antesDeCerrar = (evento: BeforeUnloadEvent) => {
            if (pendientes.current.size > 0) {
                evento.preventDefault();
            }
        };
        window.addEventListener('beforeunload', antesDeCerrar);

        return () => {
            quitarAntes();
            quitarFin();
            window.removeEventListener('beforeunload', antesDeCerrar);
        };
    }, []);

    const marcar = useCallback<Marcar>((id, titulo) => {
        if (titulo === null) {
            pendientes.current.delete(id);
        } else {
            pendientes.current.set(id, titulo);
        }
    }, []);

    return (
        <Pendientes.Provider value={marcar}>
            {children}
            <Dialog
                open={salida !== null}
                onOpenChange={(abierto) => !abierto && setSalida(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogTitle>¿Salir sin guardar?</DialogTitle>
                    <DialogDescription>
                        {salida && salida.titulos.length > 0
                            ? `Tienes cambios sin guardar en ${salida.titulos.join(' y ')}. Si sales ahora, se pierden.`
                            : 'Tienes cambios sin guardar. Si sales ahora, se pierden.'}
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="secondary"
                            onClick={() => setSalida(null)}
                            autoFocus
                        >
                            Seguir editando
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                salida?.continuar();
                                setSalida(null);
                            }}
                        >
                            Salir sin guardar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </Pendientes.Provider>
    );
}

/** Avisa a una pestaña que algo suyo tiene cambios sin guardar. */
export function PendientesDePestana({
    onCambio,
    children,
}: {
    onCambio: (sucio: boolean) => void;
    children: ReactNode;
}) {
    // La pestaña puede pasar otra función en cada render: el contexto no cambia por eso.
    const avisar = useRef(onCambio);

    useEffect(() => {
        avisar.current = onCambio;
    }, [onCambio]);

    const valor = useMemo<MarcarLocal>(() => {
        const ids = new Set<string>();

        return (sucio, id) => {
            if (sucio) {
                ids.add(id);
            } else {
                ids.delete(id);
            }

            avisar.current(ids.size > 0);
        };
    }, []);

    return (
        <PendientesLocales.Provider value={valor}>
            {children}
        </PendientesLocales.Provider>
    );
}

/** Registra un formulario con cambios sin guardar en las guardas que lo rodean. */
export function useCambiosPendientes(sucio: boolean, titulo: string) {
    const id = useId();
    const marcar = useContext(Pendientes);
    const local = useContext(PendientesLocales);

    useEffect(() => {
        marcar?.(id, sucio ? titulo : null);
        local?.(sucio, id);
    }, [id, marcar, local, sucio, titulo]);

    useEffect(
        () => () => {
            marcar?.(id, null);
            local?.(false, id);
        },
        [id, marcar, local],
    );
}

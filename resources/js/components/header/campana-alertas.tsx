import { Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Bell,
    CalendarX2,
    CheckCircle2,
    DatabaseBackup,
    FileWarning,
    HandCoins,
    PackageX,
    PlugZap,
    RefreshCw,
    ServerCrash,
    TrendingDown,
    Truck,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Separator } from '@/components/ui/separator';
import { cn } from '@/lib/utils';
import { alertas as rutaAlertas } from '@/routes';

type Alerta = {
    clave: string;
    nivel: 'critica' | 'aviso';
    titulo: string;
    detalle: string;
    href: string;
    cantidad: number;
};

const ICONOS: Record<string, LucideIcon> = {
    procesos: ServerCrash,
    respaldo: DatabaseBackup,
    facturacion: PlugZap,
    comprobantes: FileWarning,
    vencidos: CalendarX2,
    por_vencer: CalendarX2,
    agotados: PackageX,
    stock_bajo: TrendingDown,
    fiados: HandCoins,
    cajas: Wallet,
    compras: Truck,
};

/** Cada cuánto se vuelve a consultar con la pestaña visible. */
const INTERVALO = 60_000;
/** Al navegar entre páginas no se consulta más seguido que esto. */
const MINIMO_ENTRE_CONSULTAS = 5_000;

function haceCuanto(fecha: Date | null): string {
    if (!fecha) {
        return '';
    }

    const segundos = Math.round((Date.now() - fecha.getTime()) / 1000);

    if (segundos < 60) {
        return 'Actualizado hace un momento';
    }

    const minutos = Math.round(segundos / 60);

    return `Actualizado hace ${minutos} ${minutos === 1 ? 'minuto' : 'minutos'}`;
}

/**
 * Lo que necesita atención en la sucursal activa: comprobantes rechazados,
 * vencimientos, stock, fiados, cajas sin cerrar. Se actualiza cada minuto, al
 * volver a la pestaña y después de cada acción; avisa con un mensaje cuando
 * aparece algo crítico nuevo.
 */
export function CampanaAlertas() {
    const [alertas, setAlertas] = useState<Alerta[] | null>(null);
    const [cargando, setCargando] = useState(false);
    const [fallo, setFallo] = useState(false);
    const [actualizado, setActualizado] = useState<Date | null>(null);
    const [abierto, setAbierto] = useState(false);
    const ultima = useRef(0);
    const enCurso = useRef<AbortController | null>(null);
    // Lo crítico ya visto: solo se avisa con un mensaje lo que aparece o crece después.
    const criticas = useRef<Map<string, number> | null>(null);

    const consultar = useCallback(async (forzar = false) => {
        if (!forzar && Date.now() - ultima.current < MINIMO_ENTRE_CONSULTAS) {
            return;
        }

        ultima.current = Date.now();
        enCurso.current?.abort();
        const control = new AbortController();
        enCurso.current = control;
        setCargando(true);

        try {
            const respuesta = await fetch(rutaAlertas().url, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                signal: control.signal,
            });

            if (!respuesta.ok) {
                throw new Error(String(respuesta.status));
            }

            const { alertas: lista } = (await respuesta.json()) as {
                alertas: Alerta[];
            };

            avisarNuevas(lista, criticas.current);
            criticas.current = new Map(
                lista
                    .filter(({ nivel }) => nivel === 'critica')
                    .map(({ clave, cantidad }) => [clave, cantidad]),
            );
            setAlertas(lista);
            setActualizado(new Date());
            setFallo(false);
        } catch (error) {
            if ((error as Error).name !== 'AbortError') {
                setFallo(true);
            }
        } finally {
            if (enCurso.current === control) {
                setCargando(false);
            }
        }
    }, []);

    useEffect(() => {
        void consultar(true);

        const intervalo = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void consultar(true);
            }
        }, INTERVALO);
        const alVolver = () => {
            if (document.visibilityState === 'visible') {
                void consultar();
            }
        };
        // Tras vender, cerrar caja o corregir algo, la página cambia: se recalcula.
        const quitarNavegacion = router.on('navigate', () => void consultar());

        document.addEventListener('visibilitychange', alVolver);
        window.addEventListener('focus', alVolver);

        return () => {
            window.clearInterval(intervalo);
            quitarNavegacion();
            document.removeEventListener('visibilitychange', alVolver);
            window.removeEventListener('focus', alVolver);
            enCurso.current?.abort();
        };
    }, [consultar]);

    const total = alertas?.length ?? 0;
    const hayCriticas = alertas?.some(({ nivel }) => nivel === 'critica');
    const etiqueta =
        total === 0
            ? 'Alertas: ninguna'
            : `Alertas: ${total}${hayCriticas ? ', con problemas urgentes' : ''}`;

    return (
        <Popover
            open={abierto}
            onOpenChange={(abrir) => {
                setAbierto(abrir);

                if (abrir) {
                    void consultar();
                }
            }}
        >
            <PopoverTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative shrink-0 data-[state=open]:bg-accent"
                    aria-label={etiqueta}
                    title="Alertas"
                >
                    <Bell className="size-[1.15rem]" />
                    {total > 0 && (
                        <span
                            className={cn(
                                'absolute -top-0.5 -right-0.5 flex h-[1.125rem] min-w-[1.125rem] items-center justify-center rounded-full px-1 text-[0.6875rem] leading-none font-semibold text-white tabular-nums ring-2 ring-background',
                                hayCriticas ? 'bg-destructive' : 'bg-primary',
                            )}
                            aria-hidden="true"
                        >
                            {total > 9 ? '9+' : total}
                        </span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="end"
                className="w-[min(22rem,calc(100vw-1rem))] p-0"
                aria-labelledby="titulo-alertas"
            >
                <div className="flex items-center justify-between gap-2 px-3 py-2.5">
                    <h2 id="titulo-alertas" className="text-sm font-semibold">
                        Alertas
                    </h2>
                    <Button
                        variant="ghost"
                        size="sm"
                        className="h-7 gap-1.5 px-2 text-xs text-muted-foreground"
                        onClick={() => void consultar(true)}
                        disabled={cargando}
                        aria-label="Actualizar alertas"
                    >
                        <RefreshCw
                            className={cn(
                                'size-3.5',
                                cargando && 'animate-spin',
                            )}
                        />
                        Actualizar
                    </Button>
                </div>
                <Separator />
                <div className="max-h-[min(26rem,70vh)] overflow-y-auto p-1.5">
                    {alertas === null && !fallo && (
                        <p className="px-3 py-6 text-center text-sm text-muted-foreground">
                            Revisando…
                        </p>
                    )}
                    {fallo && (
                        <div className="flex flex-col items-center gap-2 px-3 py-5 text-center">
                            <AlertTriangle
                                className="size-5 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <p className="text-sm text-muted-foreground">
                                No se pudieron revisar las alertas.
                            </p>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => void consultar(true)}
                            >
                                Reintentar
                            </Button>
                        </div>
                    )}
                    {!fallo && alertas?.length === 0 && (
                        <div className="flex flex-col items-center gap-2 px-3 py-6 text-center">
                            <CheckCircle2
                                className="size-6 text-primary-texto"
                                aria-hidden="true"
                            />
                            <p className="text-sm font-medium">Todo en orden</p>
                            <p className="text-xs text-muted-foreground">
                                No hay nada que requiera atención en esta
                                sucursal.
                            </p>
                        </div>
                    )}
                    {!fallo && alertas !== null && alertas.length > 0 && (
                        <ul
                            className="space-y-0.5"
                            aria-label="Alertas activas"
                        >
                            {alertas.map((alerta) => {
                                const Icono =
                                    ICONOS[alerta.clave] ?? AlertTriangle;
                                const critica = alerta.nivel === 'critica';

                                return (
                                    <li key={alerta.clave}>
                                        <Link
                                            href={alerta.href}
                                            onClick={() => setAbierto(false)}
                                            className="flex items-start gap-3 rounded-lg px-2.5 py-2.5 transition-colors outline-none hover:bg-accent focus-visible:bg-accent focus-visible:foco-interno"
                                        >
                                            <span
                                                className={cn(
                                                    'mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg',
                                                    critica
                                                        ? 'bg-destructive/12 text-destructive'
                                                        : 'bg-primary/12 text-primary-texto',
                                                )}
                                            >
                                                <Icono
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <span className="min-w-0 flex-1 space-y-0.5">
                                                <span className="block text-sm leading-snug font-medium">
                                                    {critica && (
                                                        <span className="sr-only">
                                                            Urgente:{' '}
                                                        </span>
                                                    )}
                                                    {alerta.titulo}
                                                </span>
                                                <span className="block text-xs leading-snug text-muted-foreground">
                                                    {alerta.detalle}
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
                {actualizado && !fallo && (
                    <>
                        <Separator />
                        <p className="px-3 py-2 text-xs text-muted-foreground">
                            {haceCuanto(actualizado)}. Se revisa cada minuto.
                        </p>
                    </>
                )}
            </PopoverContent>
        </Popover>
    );
}

/** Un mensaje por cada problema crítico que aparece (o crece) desde la última revisión. */
function avisarNuevas(lista: Alerta[], vistas: Map<string, number> | null) {
    if (vistas === null) {
        return;
    }

    lista
        .filter(
            ({ nivel, clave, cantidad }) =>
                nivel === 'critica' && cantidad > (vistas.get(clave) ?? 0),
        )
        .forEach((alerta) =>
            toast.error(alerta.titulo, {
                description: alerta.detalle,
                action: {
                    label: 'Ver',
                    onClick: () => router.visit(alerta.href),
                },
            }),
        );
}

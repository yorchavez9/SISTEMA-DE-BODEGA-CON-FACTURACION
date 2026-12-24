import { Link } from '@inertiajs/react';
import { ArrowRight, Check, Rocket } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type PasoInicial = {
    clave: string;
    titulo: string;
    descripcion: string;
    ruta: string;
    hecho: boolean;
    opcional: boolean;
};

/**
 * Guía de una instalación nueva: qué falta para empezar a vender, en orden.
 * El siguiente paso se destaca; el servidor la oculta cuando todo está listo.
 */
export function PrimerosPasos({ pasos }: { pasos: PasoInicial[] }) {
    const necesarios = pasos.filter(({ opcional }) => !opcional);
    const hechos = necesarios.filter(({ hecho }) => hecho).length;
    const siguiente = pasos.find(({ hecho, opcional }) => !hecho && !opcional);

    return (
        <section className="space-y-5 panel rounded-2xl p-5 sm:p-6">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex items-start gap-3">
                    <Rocket
                        className="mt-0.5 size-5 shrink-0 text-primary-texto"
                        aria-hidden="true"
                    />
                    <div>
                        <h2 className="font-semibold">Primeros pasos</h2>
                        <p className="text-sm text-muted-foreground">
                            Lo que falta para empezar a vender. Esta guía
                            desaparece cuando termines.
                        </p>
                    </div>
                </div>
                <div className="flex items-center gap-3 text-sm">
                    <span className="text-muted-foreground tabular-nums">
                        {hechos} de {necesarios.length}
                    </span>
                    <div
                        className="h-2 w-28 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        aria-label="Avance de los primeros pasos"
                        aria-valuenow={hechos}
                        aria-valuemin={0}
                        aria-valuemax={necesarios.length}
                    >
                        <div
                            className="h-full rounded-full bg-primary transition-[width]"
                            style={{
                                width: `${(hechos / necesarios.length) * 100}%`,
                            }}
                        />
                    </div>
                </div>
            </div>

            <ol className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                {pasos.map((paso, indice) => {
                    const actual = paso.clave === siguiente?.clave;

                    return (
                        <li key={paso.clave}>
                            <Link
                                href={paso.ruta}
                                className={cn(
                                    'flex h-full items-start gap-3 rounded-xl p-3 transition-colors hover:bg-accent focus-visible:foco',
                                    actual &&
                                        'bg-primary/10 hover:bg-primary/15',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums',
                                        paso.hecho
                                            ? 'bg-exito/15 text-exito-foreground'
                                            : actual
                                              ? 'bg-primary text-primary-foreground'
                                              : 'bg-muted text-muted-foreground',
                                    )}
                                    aria-hidden="true"
                                >
                                    {paso.hecho ? (
                                        <Check className="size-4" />
                                    ) : (
                                        indice + 1
                                    )}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span
                                        className={cn(
                                            'block text-sm font-medium',
                                            paso.hecho &&
                                                'text-muted-foreground line-through decoration-muted-foreground/50',
                                        )}
                                    >
                                        {paso.titulo}
                                        {paso.opcional && (
                                            <span className="ml-1.5 font-normal text-muted-foreground">
                                                (opcional)
                                            </span>
                                        )}
                                        <span className="sr-only">
                                            {paso.hecho
                                                ? ': hecho'
                                                : ': pendiente'}
                                        </span>
                                    </span>
                                    {!paso.hecho && (
                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                            {paso.descripcion}
                                        </span>
                                    )}
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ol>

            {siguiente && (
                <div className="flex justify-end">
                    <Button asChild>
                        <Link href={siguiente.ruta}>
                            Siguiente: {siguiente.titulo}
                            <ArrowRight />
                        </Link>
                    </Button>
                </div>
            )}
        </section>
    );
}

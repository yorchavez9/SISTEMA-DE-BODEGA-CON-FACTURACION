import type { ReactNode } from 'react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type GrupoProps = {
    titulo: string;
    descripcion?: ReactNode;
    acciones?: ReactNode;
    children: ReactNode;
    className?: string;
};

/** Un conjunto de ajustes con el mismo propósito: título, por qué existe y sus controles. */
export function Grupo({
    titulo,
    descripcion,
    acciones,
    children,
    className,
}: GrupoProps) {
    const id = useId();

    return (
        <section aria-labelledby={id} className={cn('space-y-3', className)}>
            <div className="flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
                <div className="min-w-0 space-y-0.5">
                    <h3 id={id} className="font-semibold tracking-tight">
                        {titulo}
                    </h3>
                    {descripcion && (
                        <p className="text-sm text-pretty text-muted-foreground">
                            {descripcion}
                        </p>
                    )}
                </div>
                {acciones && (
                    <div className="flex flex-wrap items-center gap-2">
                        {acciones}
                    </div>
                )}
            </div>
            {children}
        </section>
    );
}

/** Superficie de las filas de un grupo: separadas por aire, sin líneas. */
export function Filas({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('panel px-4 py-1 sm:px-5', className)}>
            {children}
        </div>
    );
}

type FilaProps = {
    etiqueta: string;
    descripcion?: ReactNode;
    /** El control que nombra la etiqueta. */
    htmlFor?: string;
    error?: string;
    /** El control ocupa todo el ancho, debajo del texto (textos largos, listas). */
    apilada?: boolean;
    children: ReactNode;
};

/**
 * Un ajuste: qué es y qué cambia a la izquierda, el control a la derecha.
 * En pantallas angostas el control baja debajo del texto.
 */
export function Fila({
    etiqueta,
    descripcion,
    htmlFor,
    error,
    apilada = false,
    children,
}: FilaProps) {
    const idDescripcion = useId();

    return (
        <div
            className={cn(
                'grid gap-3 py-4',
                !apilada &&
                    'sm:grid-cols-[minmax(0,1fr)_minmax(0,auto)] sm:items-center sm:gap-x-10',
            )}
        >
            <div className="min-w-0 space-y-1">
                {htmlFor ? (
                    <Label htmlFor={htmlFor} className="text-sm font-medium">
                        {etiqueta}
                    </Label>
                ) : (
                    <p className="text-sm font-medium">{etiqueta}</p>
                )}
                {descripcion && (
                    <p
                        id={idDescripcion}
                        className="text-sm text-pretty text-muted-foreground"
                    >
                        {descripcion}
                    </p>
                )}
            </div>
            <div
                className={cn(
                    'min-w-0 space-y-2',
                    !apilada && 'sm:flex sm:flex-col sm:items-end',
                )}
            >
                {children}
                <InputError message={error} />
            </div>
        </div>
    );
}

import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

type Tono = 'normal' | 'principal' | 'peligro';

type AccionFilaProps = Omit<ComponentProps<typeof Button>, 'children'> & {
    /** Lo que hace, en pocas palabras: se ve al pasar el cursor. */
    etiqueta: string;
    icono: LucideIcon;
    /**
     * `principal`: lo que más se hace en la fila (cobrar, recibir).
     * `peligro`: elimina o anula.
     */
    tono?: Tono;
    /** Navega dentro del sistema. */
    href?: InertiaLinkProps['href'];
    /** Abre un archivo en otra pestaña (PDF). */
    externo?: string;
};

const TONOS: Record<Tono, string> = {
    normal: 'text-muted-foreground hover:text-foreground',
    principal:
        'bg-primary/12 text-primary-texto hover:bg-primary/20 hover:text-primary-texto',
    peligro:
        'text-muted-foreground hover:bg-destructive/10 hover:text-destructive-foreground',
};

/**
 * Acción de una fila de tabla: solo el ícono, con su nombre al pasar el
 * cursor y para los lectores de pantalla. Sirve también como disparador de
 * `Confirmar` y de menús, porque reenvía las props que recibe.
 */
export function AccionFila({
    etiqueta,
    icono: Icono,
    tono = 'normal',
    href,
    externo,
    className,
    'aria-label': nombre,
    ...props
}: AccionFilaProps) {
    const clases = cn('size-8 rounded-lg', TONOS[tono], className);
    const contenido = <Icono className="size-4" aria-hidden="true" />;

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                {href !== undefined ? (
                    <Button
                        variant="ghost"
                        size="icon"
                        className={clases}
                        asChild
                    >
                        <Link href={href} aria-label={nombre ?? etiqueta}>
                            {contenido}
                        </Link>
                    </Button>
                ) : externo !== undefined ? (
                    <Button
                        variant="ghost"
                        size="icon"
                        className={clases}
                        asChild
                    >
                        <a
                            href={externo}
                            target="_blank"
                            rel="noreferrer"
                            aria-label={nombre ?? etiqueta}
                        >
                            {contenido}
                        </a>
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className={clases}
                        aria-label={nombre ?? etiqueta}
                        {...props}
                    >
                        {contenido}
                    </Button>
                )}
            </TooltipTrigger>
            <TooltipContent>{etiqueta}</TooltipContent>
        </Tooltip>
    );
}

/** Contenedor de las acciones de una fila, alineadas a la derecha. */
export function AccionesFila({ children }: { children: ReactNode }) {
    return (
        <div className="flex items-center justify-end gap-0.5">{children}</div>
    );
}

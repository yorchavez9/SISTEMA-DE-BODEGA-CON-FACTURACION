import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type CarruselProps = {
    children: ReactNode;
    /** Cambia cuando cambia lo elegido: lo trae a la vista. */
    elegido?: string | number | null;
    etiqueta: string;
    className?: string;
};

/**
 * Fila que se desliza de lado: flechas cuando hay más contenido a ese lado,
 * la rueda del mouse también la mueve y en táctil se arrastra con el dedo.
 * El elemento elegido debe llevar `data-state="on"` o `aria-current`.
 */
export function Carrusel({
    children,
    elegido,
    etiqueta,
    className,
}: CarruselProps) {
    const pista = useRef<HTMLDivElement>(null);
    const [antes, setAntes] = useState(false);
    const [despues, setDespues] = useState(false);

    const medir = useCallback(() => {
        const el = pista.current;

        if (!el) {
            return;
        }

        setAntes(el.scrollLeft > 2);
        setDespues(el.scrollLeft + el.clientWidth < el.scrollWidth - 2);
    }, []);

    useEffect(() => {
        const el = pista.current;

        if (!el) {
            return;
        }

        medir();
        const observador = new ResizeObserver(medir);
        observador.observe(el);

        if (el.firstElementChild) {
            observador.observe(el.firstElementChild);
        }

        // La rueda vertical mueve la fila: en escritorio no hay otra forma sin flechas.
        const rueda = (evento: WheelEvent) => {
            if (
                Math.abs(evento.deltaY) <= Math.abs(evento.deltaX) ||
                el.scrollWidth <= el.clientWidth
            ) {
                return;
            }

            evento.preventDefault();
            el.scrollBy({ left: evento.deltaY });
        };

        el.addEventListener('wheel', rueda, { passive: false });

        return () => {
            observador.disconnect();
            el.removeEventListener('wheel', rueda);
        };
    }, [medir]);

    useEffect(() => {
        pista.current
            ?.querySelector('[data-state="on"], [aria-current="true"]')
            ?.scrollIntoView({
                block: 'nearest',
                inline: 'nearest',
                behavior: 'smooth',
            });
    }, [elegido]);

    const mover = (sentido: 1 | -1) => {
        const el = pista.current;
        el?.scrollBy({
            left: sentido * el.clientWidth * 0.8,
            behavior: 'smooth',
        });
    };

    return (
        <div
            role="group"
            aria-label={etiqueta}
            className={cn('relative min-w-0', className)}
        >
            <div
                ref={pista}
                onScroll={medir}
                className={cn(
                    'scrollbar-none overflow-x-auto overscroll-x-contain scroll-smooth',
                    antes && despues
                        ? '[mask-image:linear-gradient(to_right,transparent,black_3rem,black_calc(100%-3rem),transparent)]'
                        : antes
                          ? '[mask-image:linear-gradient(to_right,transparent,black_3rem)]'
                          : despues &&
                            '[mask-image:linear-gradient(to_right,black_calc(100%-3rem),transparent)]',
                )}
            >
                <div className="w-max">{children}</div>
            </div>
            <Flecha
                visible={antes}
                lado="izquierda"
                onClick={() => mover(-1)}
            />
            <Flecha visible={despues} lado="derecha" onClick={() => mover(1)} />
        </div>
    );
}

function Flecha({
    visible,
    lado,
    onClick,
}: {
    visible: boolean;
    lado: 'izquierda' | 'derecha';
    onClick: () => void;
}) {
    const Icono = lado === 'izquierda' ? ChevronLeft : ChevronRight;

    return (
        <button
            type="button"
            tabIndex={-1}
            aria-label={lado === 'izquierda' ? 'Ver anteriores' : 'Ver más'}
            onClick={onClick}
            className={cn(
                'absolute top-1/2 flex size-8 -translate-y-1/2 items-center justify-center rounded-full flotante bg-background text-foreground transition-[opacity,background-color] duration-150 hover:bg-accent active:scale-95 max-sm:hidden',
                lado === 'izquierda' ? 'left-0' : 'right-0',
                visible ? 'opacity-100' : 'pointer-events-none opacity-0',
            )}
        >
            <Icono className="size-4" />
        </button>
    );
}

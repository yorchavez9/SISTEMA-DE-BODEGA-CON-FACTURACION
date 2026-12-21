import { router } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

type Estado = 'al-dia' | 'actualizando' | 'sin-conexion';

/** Cada cuánto se piden de nuevo las cifras mientras la pestaña está a la vista. */
const INTERVALO = 30_000;

/**
 * Recarga solo los datos del panel, sin recargar la página. Se detiene con la
 * pestaña oculta y, al volver, se pone al día enseguida.
 */
export function useEnVivo() {
    const [estado, setEstado] = useState<Estado>('al-dia');
    const enCurso = useRef(false);

    const actualizar = useCallback(() => {
        if (enCurso.current || document.hidden) {
            return;
        }

        enCurso.current = true;
        setEstado('actualizando');
        router.reload({
            only: ['panel', 'cola'],
            async: true,
            onSuccess: () => setEstado('al-dia'),
            // Sin conexión no se muestra el error de Inertia: se reintenta solo.
            onNetworkError: () => {
                setEstado('sin-conexion');

                return false;
            },
            onHttpException: () => {
                setEstado('sin-conexion');

                return false;
            },
            onFinish: () => {
                enCurso.current = false;
            },
        });
    }, []);

    useEffect(() => {
        const reloj = window.setInterval(actualizar, INTERVALO);
        const alVolver = () => !document.hidden && actualizar();
        document.addEventListener('visibilitychange', alVolver);
        window.addEventListener('online', actualizar);

        return () => {
            window.clearInterval(reloj);
            document.removeEventListener('visibilitychange', alVolver);
            window.removeEventListener('online', actualizar);
        };
    }, [actualizar]);

    return { estado, actualizar };
}

function haceCuanto(desde: string, ahora: number): string {
    const segundos = Math.max(
        0,
        Math.round((ahora - new Date(desde).getTime()) / 1000),
    );

    if (segundos < 10) {
        return 'ahora';
    }

    if (segundos < 60) {
        return `hace ${segundos} s`;
    }

    const minutos = Math.round(segundos / 60);

    return minutos < 60
        ? `hace ${minutos} min`
        : `hace ${Math.round(minutos / 60)} h`;
}

/** Punto que late, cuándo fue la última sincronización y un botón para forzarla. */
export function IndicadorEnVivo({
    generado,
    estado,
    onActualizar,
}: {
    generado: string;
    estado: Estado;
    onActualizar: () => void;
}) {
    const [ahora, setAhora] = useState(() => Date.now());

    useEffect(() => {
        const reloj = window.setInterval(() => setAhora(Date.now()), 5_000);

        return () => window.clearInterval(reloj);
    }, []);

    const sinConexion = estado === 'sin-conexion';

    return (
        <div
            className="flex items-center gap-2 text-xs text-muted-foreground"
            aria-live="polite"
        >
            <span className="relative flex size-2">
                {!sinConexion && (
                    <span className="absolute inline-flex size-full animate-ping rounded-full bg-primary opacity-50 motion-reduce:hidden" />
                )}
                <span
                    className={cn(
                        'relative inline-flex size-2 rounded-full',
                        sinConexion ? 'bg-destructive' : 'bg-primary',
                    )}
                />
            </span>
            <span>
                {sinConexion
                    ? 'Sin conexión · se reintentará'
                    : `En vivo · ${haceCuanto(generado, ahora)}`}
            </span>
            <button
                type="button"
                onClick={onActualizar}
                className="rounded-md p-1 transition-colors hover:bg-accent hover:text-foreground focus-visible:foco"
                aria-label="Actualizar ahora"
                title="Actualizar ahora"
            >
                <RefreshCw
                    className={cn(
                        'size-3.5',
                        estado === 'actualizando' && 'animate-spin',
                    )}
                />
            </button>
        </div>
    );
}

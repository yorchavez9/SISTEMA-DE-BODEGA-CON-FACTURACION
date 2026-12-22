import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export type TonoEstado = 'exito' | 'aviso' | 'peligro' | 'info' | 'neutro';

const TONOS: Record<TonoEstado, string> = {
    exito: 'bg-exito/15 text-exito-foreground',
    aviso: 'bg-aviso/20 text-aviso-foreground',
    peligro: 'bg-destructive/12 text-destructive-foreground',
    info: 'bg-info/15 text-info-foreground',
    neutro: 'bg-muted text-muted-foreground',
};

const PUNTOS: Record<TonoEstado, string> = {
    exito: 'bg-exito',
    aviso: 'bg-aviso',
    peligro: 'bg-destructive',
    info: 'bg-info animate-pulse',
    neutro: 'bg-muted-foreground/60',
};

/** Tono por defecto cuando el servidor no lo envía. */
function deEstado(estado: string): TonoEstado {
    if (estado === 'aceptado') {
        return 'exito';
    }

    if (['rechazado', 'error_datos'].includes(estado)) {
        return 'peligro';
    }

    return ['emitiendo', 'enviado', 'anulando'].includes(estado)
        ? 'info'
        : 'neutro';
}

/** Solo un comprobante aceptado por SUNAT se muestra en verde. El color siempre va con texto. */
export function EstadoComprobante({
    estado,
    nombre,
    tono,
    className,
}: {
    estado: string;
    nombre: string;
    tono?: TonoEstado;
    className?: string;
}) {
    const elegido = tono ?? deEstado(estado);

    return (
        <Badge
            variant="outline"
            className={cn(
                'gap-1.5 border-transparent font-medium',
                TONOS[elegido],
                className,
            )}
        >
            <span
                aria-hidden="true"
                className={cn('size-1.5 rounded-full', PUNTOS[elegido])}
            />
            {nombre}
        </Badge>
    );
}

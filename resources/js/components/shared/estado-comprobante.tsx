import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export type TonoEstado = 'exito' | 'aviso' | 'peligro' | 'info' | 'neutro';

const VARIANTES = {
    exito: 'exito',
    aviso: 'aviso',
    peligro: 'destructive',
    info: 'info',
    neutro: 'neutro',
} as const;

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
            variant={VARIANTES[elegido]}
            className={cn(
                elegido === 'info' && 'before:animate-pulse',
                className,
            )}
        >
            {nombre}
        </Badge>
    );
}

import { Badge } from '@/components/ui/badge';

const VARIANTES: Record<string, 'default' | 'outline' | 'destructive'> = {
    aceptado: 'default',
    error_datos: 'destructive',
    rechazado: 'destructive',
};

/** Solo un comprobante aceptado por SUNAT se destaca como listo. */
export function EstadoComprobante({
    estado,
    nombre,
}: {
    estado: string;
    nombre: string;
}) {
    return <Badge variant={VARIANTES[estado] ?? 'outline'}>{nombre}</Badge>;
}

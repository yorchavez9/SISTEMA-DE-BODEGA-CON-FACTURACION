import { Badge } from '@/components/ui/badge';

type EstadoProps = { activo: boolean; si?: string; no?: string };

export function Estado({
    activo,
    si = 'Activo',
    no = 'Inactivo',
}: EstadoProps) {
    return (
        <Badge variant={activo ? 'default' : 'secondary'}>
            {activo ? si : no}
        </Badge>
    );
}

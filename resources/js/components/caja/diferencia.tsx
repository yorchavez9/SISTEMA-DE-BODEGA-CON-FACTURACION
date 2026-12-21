import { Badge } from '@/components/ui/badge';
import { formatearSoles } from '@/lib/formato';

/** Contado menos esperado, dicho en palabras. */
export function Diferencia({ monto }: { monto: string }) {
    const valor = Number(monto);

    if (valor === 0) {
        return <Badge variant="outline">Cuadra</Badge>;
    }

    return (
        <Badge variant={valor < 0 ? 'destructive' : 'secondary'}>
            {valor < 0 ? 'Falta' : 'Sobra'} {formatearSoles(Math.abs(valor))}
        </Badge>
    );
}

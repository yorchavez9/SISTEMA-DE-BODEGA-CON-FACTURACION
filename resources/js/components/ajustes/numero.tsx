import { Input } from '@/components/ui/input';

type NumeroProps = {
    id: string;
    valor: string;
    onCambiar: (valor: string) => void;
    /** Lo que mide: «días», «%». */
    unidad: string;
    min: number;
    max: number;
    /** Con decimales, el paso; sin él, solo enteros. */
    paso?: string;
};

/** Un número corto con su unidad a la vista, alineado como cifra. */
export function Numero({
    id,
    valor,
    onCambiar,
    unidad,
    min,
    max,
    paso,
}: NumeroProps) {
    return (
        <div className="relative w-full sm:w-36">
            <Input
                id={id}
                type="number"
                inputMode={paso ? 'decimal' : 'numeric'}
                min={min}
                max={max}
                step={paso ?? 1}
                value={valor}
                onChange={(e) => onCambiar(e.target.value)}
                className="pr-14 text-right tabular-nums"
                required
            />
            <span
                className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground"
                aria-hidden="true"
            >
                {unidad}
            </span>
        </div>
    );
}

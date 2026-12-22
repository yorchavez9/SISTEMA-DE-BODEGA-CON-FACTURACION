import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { Opcion } from '@/components/shared/seleccion';
import { cn } from '@/lib/utils';

type SegmentadoProps = {
    id?: string;
    etiqueta: string;
    valor: string;
    opciones: Opcion[];
    onCambiar: (valor: string) => void;
    /** Ocupa todo el ancho también en pantallas grandes. */
    lleno?: boolean;
};

/** Elegir una entre pocas opciones, todas a la vista. */
export function Segmentado({
    id,
    etiqueta,
    valor,
    opciones,
    onCambiar,
    lleno = false,
}: SegmentadoProps) {
    return (
        <ToggleGroup
            id={id}
            type="single"
            aria-label={etiqueta}
            value={valor}
            // Siempre queda una elegida: pulsar la actual no la apaga.
            onValueChange={(nuevo) => nuevo && onCambiar(nuevo)}
            className={cn(
                'w-full rounded-lg bg-muted p-1',
                !lleno && 'sm:w-auto',
            )}
        >
            {opciones.map((opcion) => (
                <ToggleGroupItem
                    key={opcion.valor}
                    value={opcion.valor}
                    className={cn(
                        'h-7 flex-1 rounded-md px-3 font-normal text-muted-foreground transition-colors first:rounded-md last:rounded-md hover:bg-transparent hover:text-foreground data-[state=on]:bg-background data-[state=on]:font-medium data-[state=on]:text-foreground',
                        !lleno && 'sm:flex-none',
                    )}
                >
                    {opcion.etiqueta}
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}

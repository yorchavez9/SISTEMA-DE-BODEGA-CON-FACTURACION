import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { Opcion } from '@/components/shared/seleccion';

type SegmentadoProps = {
    id?: string;
    etiqueta: string;
    valor: string;
    opciones: Opcion[];
    onCambiar: (valor: string) => void;
};

/** Elegir una entre pocas opciones, todas a la vista. */
export function Segmentado({
    id,
    etiqueta,
    valor,
    opciones,
    onCambiar,
}: SegmentadoProps) {
    return (
        <ToggleGroup
            id={id}
            type="single"
            aria-label={etiqueta}
            value={valor}
            // Siempre queda una elegida: pulsar la actual no la apaga.
            onValueChange={(nuevo) => nuevo && onCambiar(nuevo)}
            className="w-full rounded-lg bg-muted p-1 sm:w-auto"
        >
            {opciones.map((opcion) => (
                <ToggleGroupItem
                    key={opcion.valor}
                    value={opcion.valor}
                    className="h-7 flex-1 rounded-md px-3 font-normal text-muted-foreground first:rounded-md last:rounded-md hover:bg-transparent data-[state=on]:bg-background data-[state=on]:font-medium data-[state=on]:text-foreground sm:flex-none"
                >
                    {opcion.etiqueta}
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Opcion } from '@/components/shared/seleccion';

type FiltroProps = {
    etiqueta: string;
    valor: string;
    opciones: Opcion[];
    onCambiar: (valor: string) => void;
};

/** Select de la barra de un listado; se aplica al elegir. */
export function Filtro({ etiqueta, valor, opciones, onCambiar }: FiltroProps) {
    return (
        <Select value={valor} onValueChange={onCambiar}>
            <SelectTrigger aria-label={etiqueta} className="w-auto min-w-40">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {opciones.map((opcion) => (
                    <SelectItem key={opcion.valor} value={opcion.valor}>
                        {opcion.etiqueta}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

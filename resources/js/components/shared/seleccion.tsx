import { Campo } from '@/components/shared/campo';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type Opcion = { valor: string; etiqueta: string };

type SeleccionProps = {
    id: string;
    etiqueta: string;
    valor: string;
    opciones: Opcion[];
    onCambiar: (valor: string) => void;
    error?: string;
    ayuda?: string;
    disabled?: boolean;
};

export function Seleccion({
    id,
    etiqueta,
    valor,
    opciones,
    onCambiar,
    error,
    ayuda,
    disabled,
}: SeleccionProps) {
    return (
        <Campo id={id} etiqueta={etiqueta} error={error} ayuda={ayuda}>
            <Select value={valor} onValueChange={onCambiar} disabled={disabled}>
                <SelectTrigger id={id} className="w-full">
                    <SelectValue placeholder="Elige una opción" />
                </SelectTrigger>
                <SelectContent>
                    {opciones.map((opcion) => (
                        <SelectItem key={opcion.valor} value={opcion.valor}>
                            {opcion.etiqueta}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </Campo>
    );
}

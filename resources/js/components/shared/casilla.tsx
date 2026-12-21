import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type CasillaProps = {
    id: string;
    etiqueta: string;
    ayuda?: string;
    marcada: boolean;
    onCambiar: (marcada: boolean) => void;
};

export function Casilla({
    id,
    etiqueta,
    ayuda,
    marcada,
    onCambiar,
}: CasillaProps) {
    return (
        <Label
            htmlFor={id}
            className="flex cursor-pointer items-center gap-3 rounded-xl border p-4 transition-colors hover:bg-accent/50 has-data-[state=checked]:border-primary/40 has-data-[state=checked]:bg-primary/5"
        >
            <Checkbox
                id={id}
                checked={marcada}
                onCheckedChange={(valor) => onCambiar(valor === true)}
            />
            <span className="space-y-1">
                <span className="block">{etiqueta}</span>
                {ayuda && (
                    <span className="block font-normal text-muted-foreground">
                        {ayuda}
                    </span>
                )}
            </span>
        </Label>
    );
}

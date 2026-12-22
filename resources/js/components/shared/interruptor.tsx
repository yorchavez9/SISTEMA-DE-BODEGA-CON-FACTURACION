import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

type InterruptorProps = {
    id: string;
    etiqueta: string;
    ayuda?: string;
    activo: boolean;
    onCambiar: (activo: boolean) => void;
    disabled?: boolean;
};

/** Algo que se enciende o se apaga, con lo que cambia al hacerlo. */
export function Interruptor({
    id,
    etiqueta,
    ayuda,
    activo,
    onCambiar,
    disabled,
}: InterruptorProps) {
    return (
        <div className="flex items-center justify-between gap-4 rounded-xl bg-muted/70 p-4">
            <div className="min-w-0 space-y-1">
                <Label htmlFor={id} className="cursor-pointer">
                    {etiqueta}
                </Label>
                {ayuda && (
                    <p
                        id={`${id}-ayuda`}
                        className="text-sm text-muted-foreground"
                    >
                        {ayuda}
                    </p>
                )}
            </div>
            <Switch
                id={id}
                checked={activo}
                onCheckedChange={onCambiar}
                disabled={disabled}
                aria-describedby={ayuda ? `${id}-ayuda` : undefined}
            />
        </div>
    );
}

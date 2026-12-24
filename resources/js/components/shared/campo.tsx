import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

type CampoProps = {
    id: string;
    etiqueta: string;
    error?: string;
    ayuda?: string;
    children: ReactNode;
};

/** Etiqueta, control, ayuda y error con la misma disposición en todo el sistema. */
export function Campo({ id, etiqueta, error, ayuda, children }: CampoProps) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{etiqueta}</Label>
            {children}
            {ayuda && !error && (
                <p className="-mt-0.5 text-[13px] leading-snug text-muted-foreground">
                    {ayuda}
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}

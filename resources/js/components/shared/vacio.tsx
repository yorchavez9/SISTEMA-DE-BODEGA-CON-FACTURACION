import { Inbox } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** Cuando no hay nada que mostrar: un icono tonal y el mensaje, centrados. */
export function Vacio({
    icono: Icono = Inbox,
    children,
}: {
    icono?: LucideIcon;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-3 px-4 py-12 text-center text-sm text-muted-foreground">
            <span className="flex size-11 items-center justify-center rounded-2xl bg-muted-foreground/10">
                <Icono className="size-5" aria-hidden="true" />
            </span>
            <div className="max-w-sm text-balance">{children}</div>
        </div>
    );
}

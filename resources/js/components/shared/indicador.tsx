import type { ReactNode } from 'react';

type IndicadorProps = {
    titulo: string;
    valor: ReactNode;
    detalle?: ReactNode;
};

/** Una cifra que se entiende sola. */
export function Indicador({ titulo, valor, detalle }: IndicadorProps) {
    return (
        <div className="min-w-0 rounded-xl border p-4">
            <p className="text-sm text-muted-foreground">{titulo}</p>
            <p className="mt-1 text-xl font-semibold break-words sm:text-2xl">
                {valor}
            </p>
            {detalle && (
                <p className="mt-1 text-sm text-muted-foreground">{detalle}</p>
            )}
        </div>
    );
}

import type { ReactNode } from 'react';

type SeccionProps = {
    titulo: string;
    descripcion?: string;
    acciones?: ReactNode;
    children: ReactNode;
};

/** Bloque de datos ya guardados; se editan en un modal desde sus acciones. */
export function Seccion({
    titulo,
    descripcion,
    acciones,
    children,
}: SeccionProps) {
    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="font-semibold tracking-tight">{titulo}</h2>
                    {descripcion && (
                        <p className="text-sm text-muted-foreground">
                            {descripcion}
                        </p>
                    )}
                </div>
                {acciones && <div className="flex gap-2">{acciones}</div>}
            </div>
            {children}
        </section>
    );
}

export function Datos({ filas }: { filas: [string, ReactNode][] }) {
    return (
        <dl className="grid gap-x-6 gap-y-5 panel p-5 sm:grid-cols-2 lg:grid-cols-3">
            {filas.map(([etiqueta, valor]) => (
                <div key={etiqueta} className="min-w-0">
                    <dt className="text-sm text-muted-foreground">
                        {etiqueta}
                    </dt>
                    <dd className="break-words">{valor || '—'}</dd>
                </div>
            ))}
        </dl>
    );
}

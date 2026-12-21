import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type Pestana = {
    clave: string;
    titulo: string;
    href: NonNullable<InertiaLinkProps['href']>;
    actual: boolean;
};

/** Pestañas que navegan entre páginas: un control segmentado, sin líneas. */
export function Pestanas({
    etiqueta,
    pestanas,
}: {
    etiqueta: string;
    pestanas: Pestana[];
}) {
    return (
        <nav
            aria-label={etiqueta}
            className="mb-8 scrollbar-none flex max-w-full gap-1 overflow-x-auto rounded-xl bg-muted p-1 sm:w-fit"
        >
            {pestanas.map(({ clave, titulo, href, actual }) => (
                <Link
                    key={clave}
                    href={href}
                    aria-current={actual ? 'page' : undefined}
                    className={cn(
                        'rounded-lg px-3.5 py-1.5 text-sm whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:foco-interno',
                        actual && 'bg-background font-medium text-foreground',
                    )}
                >
                    {titulo}
                </Link>
            ))}
        </nav>
    );
}

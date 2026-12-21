import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginado } from '@/types/paginacion';

function Enlace({ url, texto }: { url: string | null; texto: string }) {
    if (!url) {
        return (
            <Button variant="outline" size="sm" disabled>
                {texto}
            </Button>
        );
    }

    return (
        <Button variant="outline" size="sm" asChild>
            <Link href={url} preserveScroll>
                {texto}
            </Link>
        </Button>
    );
}

export function Paginacion({ pagina }: { pagina: Paginado<unknown> }) {
    if (pagina.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Paginación"
            className="mt-4 flex items-center justify-between gap-4"
        >
            <p className="text-sm text-muted-foreground">
                Página {pagina.current_page} de {pagina.last_page} (
                {pagina.total} en total)
            </p>
            <div className="flex gap-2">
                <Enlace url={pagina.prev_page_url} texto="Anterior" />
                <Enlace url={pagina.next_page_url} texto="Siguiente" />
            </div>
        </nav>
    );
}

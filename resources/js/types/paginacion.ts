export type Paginado<Fila> = {
    data: Fila[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    /** Posición de la primera y la última fila de esta página. */
    from?: number | null;
    to?: number | null;
    /** Los enlaces numerados que arma Laravel (el primero y el último son anterior/siguiente). */
    links?: { url: string | null; label: string; active: boolean }[];
};

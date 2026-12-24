import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';

type PaginaProps = {
    titulo: string;
    descripcion?: string;
    acciones?: ReactNode;
    children?: ReactNode;
};

/** Marco común de las páginas internas: título, acciones y contenido. */
export function Pagina({
    titulo,
    descripcion,
    acciones,
    children,
}: PaginaProps) {
    return (
        <div className="mx-auto w-full max-w-screen-2xl p-4 md:p-6">
            <Head title={titulo} />
            <div className="flex flex-wrap items-start justify-between gap-x-4">
                <Heading title={titulo} description={descripcion} />
                {acciones && (
                    // En el celular los botones se reparten el ancho, sin salirse.
                    <div className="mb-6 flex w-full flex-wrap gap-2 sm:w-auto [&>*]:flex-1 sm:[&>*]:flex-none">
                        {acciones}
                    </div>
                )}
            </div>
            {children}
        </div>
    );
}

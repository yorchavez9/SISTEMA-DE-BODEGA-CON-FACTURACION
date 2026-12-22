import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { aplicarMarca } from '@/lib/marca';

/** Lleva a la pestaña del navegador el nombre y el ícono configurados. */
export function SincronizarMarca() {
    const { name, marca } = usePage().props;

    useEffect(() => aplicarMarca(name, marca.icono), [name, marca.icono]);

    return null;
}

import { usePage } from '@inertiajs/react';

/** Solo decide qué mostrar: el servidor vuelve a comprobar cada permiso. */
export function usePermisos(): (permiso: string) => boolean {
    const { permisos } = usePage().props.auth;

    return (permiso) => permisos.includes(permiso);
}

import { useState } from 'react';

type Estado<Registro> = { abierto: boolean; registro: Registro | null };

/**
 * Controla un modal de alta o edición. El registro se conserva al cerrar para
 * que el contenido no cambie durante la animación de salida.
 */
export function useModal<Registro = never>() {
    const [estado, setEstado] = useState<Estado<Registro>>({
        abierto: false,
        registro: null,
    });

    return {
        ...estado,
        abrir: (registro: Registro | null = null) =>
            setEstado({ abierto: true, registro }),
        cerrar: () => setEstado((actual) => ({ ...actual, abierto: false })),
    };
}

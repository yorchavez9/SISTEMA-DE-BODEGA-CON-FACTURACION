import { useEffect, useState } from 'react';

/** Muestra el archivo elegido antes de subirlo. */
export function useVistaPrevia(archivo: File | null): string | null {
    const [url, setUrl] = useState<string | null>(null);

    useEffect(() => {
        if (!archivo) {
            setUrl(null);

            return;
        }

        const nueva = URL.createObjectURL(archivo);
        setUrl(nueva);

        return () => URL.revokeObjectURL(nueva);
    }, [archivo]);

    return url;
}

import { Maximize, Minimize } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';

const enPantallaCompleta = () =>
    typeof document !== 'undefined' && document.fullscreenElement !== null;

/** Lo mismo que F11: toda la pantalla para el sistema, sin barras del navegador. */
export function PantallaCompleta() {
    const [activa, setActiva] = useState(enPantallaCompleta);
    const disponible =
        typeof document !== 'undefined' && document.fullscreenEnabled;

    useEffect(() => {
        const alCambiar = () => setActiva(enPantallaCompleta());
        document.addEventListener('fullscreenchange', alCambiar);

        return () =>
            document.removeEventListener('fullscreenchange', alCambiar);
    }, []);

    // En iPhone y algunos navegadores no existe: mejor no mostrar un botón que no hace nada.
    if (!disponible) {
        return null;
    }

    const alternar = () => {
        const accion = enPantallaCompleta()
            ? document.exitFullscreen()
            : document.documentElement.requestFullscreen();
        // El navegador puede negarse (por ejemplo, dentro de un iframe): no hay nada que hacer.
        accion.catch(() => undefined);
    };

    const etiqueta = activa
        ? 'Salir de pantalla completa'
        : 'Pantalla completa';

    return (
        <Button
            variant="ghost"
            size="icon"
            className="hidden shrink-0 sm:inline-flex"
            onClick={alternar}
            aria-label={etiqueta}
            aria-pressed={activa}
            title={`${etiqueta} (F11)`}
        >
            {activa ? (
                <Minimize className="size-[1.15rem]" />
            ) : (
                <Maximize className="size-[1.15rem]" />
            )}
        </Button>
    );
}

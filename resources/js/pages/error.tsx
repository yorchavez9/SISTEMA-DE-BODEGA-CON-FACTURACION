import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

const mensajes: Record<number, { titulo: string; detalle: string }> = {
    403: {
        titulo: 'No tienes permiso',
        detalle: 'Tu usuario no puede acceder a esta página.',
    },
    404: {
        titulo: 'Página no encontrada',
        detalle: 'La dirección no existe o el registro ya no está disponible.',
    },
    500: {
        titulo: 'Ocurrió un error',
        detalle: 'No se pudo completar la operación. Vuelve a intentarlo.',
    },
    503: {
        titulo: 'Sistema en mantenimiento',
        detalle: 'Estará disponible en unos minutos.',
    },
};

type ErrorProps = {
    estado: number;
    referencia: string | null;
};

export default function ErrorPage({ estado, referencia }: ErrorProps) {
    const { titulo, detalle } = mensajes[estado] ?? mensajes[500];

    return (
        <main className="flex min-h-svh flex-col items-center justify-center gap-4 p-6 text-center">
            <Head title={titulo} />
            <p className="text-sm font-medium text-muted-foreground">
                Error {estado}
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">{titulo}</h1>
            <p className="max-w-md text-muted-foreground">{detalle}</p>
            {estado === 500 && referencia && (
                <p className="text-sm text-muted-foreground">
                    Código de referencia:{' '}
                    <span className="font-mono text-foreground">
                        {referencia}
                    </span>
                </p>
            )}
            <Button asChild>
                <a href="/">Ir al inicio</a>
            </Button>
        </main>
    );
}

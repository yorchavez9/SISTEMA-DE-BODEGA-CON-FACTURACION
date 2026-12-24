import type { Page } from '@inertiajs/core';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode, SubmitEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { FlashToast } from '@/types/ui';

type ModalProps = {
    abierto: boolean;
    onCerrar: () => void;
    titulo: string;
    descripcion: string;
    icono: LucideIcon;
    /** Para formularios con tablas o muchas columnas. */
    amplio?: boolean;
    /** Solo el contenido, flotando sobre la pantalla: sin marco, sin encabezado visible ni botón de cerrar propio. */
    desnudo?: boolean;
    children: ReactNode;
};

/**
 * Marco de todos los formularios del sistema. El contenido se monta al abrir,
 * así que cada apertura empieza con los datos originales.
 */
export function Modal({
    abierto,
    onCerrar,
    titulo,
    descripcion,
    icono: Icono,
    amplio = false,
    desnudo = false,
    children,
}: ModalProps) {
    return (
        <Dialog open={abierto} onOpenChange={(abrir) => !abrir && onCerrar()}>
            <DialogContent
                className={cn(
                    'flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-hidden rounded-2xl p-0 max-sm:max-h-[92dvh] max-sm:rounded-b-none',
                    amplio ? 'sm:max-w-3xl' : 'sm:max-w-xl',
                    desnudo &&
                        'h-dvh max-h-dvh w-screen max-w-none rounded-none bg-transparent shadow-none sm:max-w-none [&>[data-slot=dialog-cerrar]]:hidden',
                )}
                // Un clic fuera por error no debe descartar lo escrito.
                onInteractOutside={(evento) => evento.preventDefault()}
            >
                <div
                    className={cn(
                        'flex shrink-0 items-center gap-4 px-6 pt-6 pr-12 pb-2',
                        desnudo && 'sr-only',
                    )}
                >
                    <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted text-primary">
                        <Icono className="size-5" aria-hidden="true" />
                    </div>
                    <div className="min-w-0 space-y-1">
                        <DialogTitle>{titulo}</DialogTitle>
                        <DialogDescription>{descripcion}</DialogDescription>
                    </div>
                </div>
                {children}
            </DialogContent>
        </Dialog>
    );
}

type FormularioProps = {
    onGuardar: () => void;
    procesando: boolean;
    /** Falta algo para poder guardar. */
    incompleto?: boolean;
    accion?: string;
    children: ReactNode;
};

/** Formulario dentro de un `Modal`: el cuerpo se desplaza y los botones no. */
export function Formulario({
    onGuardar,
    procesando,
    incompleto = false,
    accion = 'Guardar',
    children,
}: FormularioProps) {
    const enviar = (evento: SubmitEvent) => {
        evento.preventDefault();
        onGuardar();
    };

    return (
        <form onSubmit={enviar} className="flex min-h-0 flex-col">
            {/* `relative` retiene los controles ocultos de los select y casillas;
                sin él desbordan el modal y desplazan la cabecera. */}
            <div className="relative min-h-0 space-y-5 overflow-y-auto px-6 py-5">
                {children}
            </div>
            <div className="flex shrink-0 justify-end gap-2 px-6 pt-3 pb-[max(1.5rem,env(safe-area-inset-bottom))] max-sm:[&>*]:flex-1">
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        Cancelar
                    </Button>
                </DialogClose>
                <Button type="submit" disabled={procesando || incompleto}>
                    {procesando && <Spinner />}
                    {accion}
                </Button>
            </div>
        </form>
    );
}

/**
 * Cierra el modal tras guardar. Si el servidor rechazó la operación por una
 * regla de negocio, lo deja abierto para poder corregir.
 */
export function alGuardar(onCerrar: () => void) {
    return (pagina: Page) => {
        const aviso = pagina.flash?.toast as FlashToast | undefined;

        if (aviso?.type !== 'error') {
            onCerrar();
        }
    };
}

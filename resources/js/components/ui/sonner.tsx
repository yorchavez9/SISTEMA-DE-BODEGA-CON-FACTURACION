import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { useAppearance } from '@/hooks/use-appearance';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    const { appearance } = useAppearance();

    const [enCaja, setEnCaja] = useState(false);

    useFlashToast();

    // En el punto de venta, a la derecha taparían el botón de cobrar.
    useEffect(
        () =>
            router.on('navigate', ({ detail }) =>
                setEnCaja(detail.page.component === 'ventas/pos'),
            ),
        [],
    );

    return (
        <Sonner
            theme={appearance}
            className="toaster group"
            position={enCaja ? 'bottom-left' : 'bottom-right'}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'transparent',
                    '--border-radius': 'var(--radius-xl)',
                } as React.CSSProperties
            }
            toastOptions={{ style: { boxShadow: 'var(--sombra-flotante)' } }}
            {...props}
        />
    );
}

export { Toaster };

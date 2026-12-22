import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import ConfiguracionLayout from '@/layouts/configuracion-layout';
import { nombreDelSistema } from '@/lib/marca';
import SettingsLayout from '@/layouts/settings/layout';

void createInertiaApp({
    // El nombre se configura en Configuración, Apariencia.
    title: (title) => {
        const nombre = nombreDelSistema();

        return title ? `${title} - ${nombre}` : nombre;
    },
    layout: (name) => {
        switch (true) {
            case name === 'error':
            case name === 'ventas/pos':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.startsWith('configuracion/'):
                return [AppLayout, ConfiguracionLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: 'var(--primary)',
    },
});

// This will set light / dark mode on load...
initializeTheme();

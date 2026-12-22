import type { Auth, SucursalesCompartidas } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            marca: { logo: string | null; icono: string | null };
            auth: Auth;
            acceso_sucursales: SucursalesCompartidas | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

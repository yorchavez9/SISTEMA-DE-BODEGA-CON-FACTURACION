import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

/** El logo configurado en Apariencia o, si no hay, el original. */
export function LogoMarca({
    className,
    icono = 'size-5',
}: {
    className?: string;
    icono?: string;
}) {
    const { name, marca } = usePage().props;

    if (marca.logo) {
        return (
            <img
                src={marca.logo}
                alt={`Logo de ${name}`}
                className={cn('rounded-lg object-contain', className)}
            />
        );
    }

    return (
        <div
            className={cn(
                'flex items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground',
                className,
            )}
        >
            <AppLogoIcon className={icono} />
        </div>
    );
}

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            <LogoMarca className="aspect-square size-8 shrink-0" />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
            </div>
        </>
    );
}

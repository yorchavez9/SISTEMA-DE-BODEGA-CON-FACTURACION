import { router, usePage } from '@inertiajs/react';
import { Store } from 'lucide-react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { update } from '@/routes/sucursal-activa';

export function SelectorSucursal() {
    const { acceso_sucursales: acceso } = usePage().props;

    if (!acceso) {
        return null;
    }

    const { activa, disponibles } = acceso;

    if (disponibles.length < 2) {
        return (
            <p className="ml-auto hidden min-w-0 items-center gap-2 text-sm text-muted-foreground sm:flex">
                <Store className="size-4 shrink-0" aria-hidden="true" />
                <span className="truncate">
                    {disponibles[0]?.nombre ?? 'Sin sucursal asignada'}
                </span>
            </p>
        );
    }

    return (
        <div className="ml-auto min-w-0">
            <Select
                value={String(activa)}
                onValueChange={(sucursal) =>
                    router.visit(update(), {
                        data: { sucursal },
                        preserveScroll: true,
                    })
                }
            >
                <SelectTrigger
                    aria-label="Sucursal en la que trabajas"
                    className="max-w-40 sm:max-w-60"
                >
                    <Store className="size-4 shrink-0" aria-hidden="true" />
                    <SelectValue />
                </SelectTrigger>
                <SelectContent align="end">
                    {disponibles.map(({ id, nombre }) => (
                        <SelectItem key={id} value={String(id)}>
                            {nombre}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

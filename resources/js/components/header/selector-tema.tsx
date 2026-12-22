import { Check, Monitor, Moon, Sun } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/hooks/use-appearance';
import type { Appearance } from '@/hooks/use-appearance';

const modos: { valor: Appearance; nombre: string; icono: LucideIcon }[] = [
    { valor: 'light', nombre: 'Claro', icono: Sun },
    { valor: 'dark', nombre: 'Oscuro', icono: Moon },
    { valor: 'system', nombre: 'Sistema', icono: Monitor },
];

/** Claro, oscuro o el del sistema operativo. Se recuerda en este navegador. */
export function SelectorTema() {
    const { appearance, resolvedAppearance, updateAppearance } =
        useAppearance();
    const actual = modos.find(({ valor }) => valor === appearance);
    const Icono = resolvedAppearance === 'dark' ? Moon : Sun;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="shrink-0 data-[state=open]:bg-accent"
                    aria-label={`Tema: ${actual?.nombre ?? 'Sistema'}. Cambiar tema`}
                    title="Cambiar tema"
                >
                    <Icono className="size-[1.15rem]" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-40">
                <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                    Tema
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                {modos.map(({ valor, nombre, icono: IconoModo }) => (
                    <DropdownMenuItem
                        key={valor}
                        onSelect={() => updateAppearance(valor)}
                        aria-checked={appearance === valor}
                        role="menuitemradio"
                    >
                        <IconoModo />
                        {nombre}
                        {appearance === valor && (
                            <Check className="ml-auto text-primary-texto" />
                        )}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

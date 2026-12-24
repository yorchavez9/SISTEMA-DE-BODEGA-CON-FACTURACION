import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';

export type Enlace = {
    titulo: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icono: LucideIcon;
    /** Marca el enlace como actual en todas las páginas que empiezan así. */
    prefijo?: string;
};

export type Modulo = {
    titulo: string;
    icono: LucideIcon;
    enlaces: Enlace[];
};

export type Entrada = Enlace | Modulo;

export type Seccion = { titulo: string; entradas: Entrada[] };

const esModulo = (entrada: Entrada): entrada is Modulo => 'enlaces' in entrada;

/** Los módulos que la persona dejó abiertos, entre visitas. */
const CLAVE_ABIERTOS = 'sidebar.modulos';

function leerAbiertos(): string[] {
    try {
        const guardado: unknown = JSON.parse(
            localStorage.getItem(CLAVE_ABIERTOS) ?? '[]',
        );

        return Array.isArray(guardado)
            ? guardado.filter((t): t is string => typeof t === 'string')
            : [];
    } catch {
        return [];
    }
}

/** Activo: solo el texto y el ícono en el color principal, sin fondo. */
/*
 * Lo que no está elegido queda un paso atrás; lo elegido lleva una superficie
 * suave, el texto pleno y el icono del color de acento.
 */
const activo =
    'text-foreground/70 hover:text-foreground [&_svg]:text-foreground/55 hover:[&_svg]:text-foreground/80 data-[active=true]:bg-foreground/7 data-[active=true]:text-foreground data-[active=true]:hover:bg-foreground/9 data-[active=true]:[&_svg]:text-primary';

/** Navegación por secciones; los módulos se despliegan en submenús. */
export function NavMain({ secciones }: { secciones: Seccion[] }) {
    const { isCurrentOrParentUrl, currentUrl } = useCurrentUrl();
    const { state, isMobile, setOpenMobile } = useSidebar();
    const compacto = state === 'collapsed' && !isMobile;
    const modulos = secciones.flatMap(({ entradas }) =>
        entradas.filter(esModulo),
    );
    const largo = (enlace: Enlace) =>
        new URL(toUrl(enlace.prefijo ?? enlace.href), 'http://x').pathname
            .length;
    const coincide = (enlace: Enlace) =>
        isCurrentOrParentUrl(enlace.prefijo ?? enlace.href);
    // En /compras/sugerido coinciden /compras y /compras/sugerido: vale el más preciso.
    const masPreciso = modulos
        .flatMap(({ enlaces }) => enlaces)
        .filter(coincide)
        .reduce<Enlace | null>(
            (mejor, enlace) =>
                mejor === null || largo(enlace) > largo(mejor) ? enlace : mejor,
            null,
        );
    const esActual = (enlace: Enlace) =>
        coincide(enlace) &&
        (masPreciso === null ||
            !modulos.some(({ enlaces }) => enlaces.includes(enlace)) ||
            largo(enlace) >= largo(masPreciso));
    const contieneActual = (modulo: Modulo) => modulo.enlaces.some(esActual);
    const delActual = modulos.find(contieneActual)?.titulo;

    const [abiertos, setAbiertos] = useState<string[]>(() => {
        const guardados = leerAbiertos();

        return delActual && !guardados.includes(delActual)
            ? [...guardados, delActual]
            : guardados;
    });

    // Al llegar a una página, su módulo se abre solo.
    const [ultimo, setUltimo] = useState(currentUrl);

    if (ultimo !== currentUrl) {
        setUltimo(currentUrl);

        if (delActual && !abiertos.includes(delActual)) {
            setAbiertos([...abiertos, delActual]);
        }
    }

    useEffect(() => {
        localStorage.setItem(CLAVE_ABIERTOS, JSON.stringify(abiertos));
    }, [abiertos]);

    // La página actual siempre a la vista, aunque el menú sea largo.
    const lista = useRef<HTMLDivElement>(null);

    useEffect(() => {
        lista.current
            ?.querySelector('[data-active=true]')
            ?.scrollIntoView({ block: 'nearest' });
    }, [currentUrl, compacto]);

    const alternar = (titulo: string, abrir: boolean) =>
        setAbiertos((actuales) =>
            abrir
                ? [...actuales, titulo]
                : actuales.filter((t) => t !== titulo),
        );

    // En el celular el menú tapa la página: se cierra al elegir.
    const alElegir = () => isMobile && setOpenMobile(false);

    const hoja = (enlace: Enlace) => (
        <SidebarMenuItem key={enlace.titulo}>
            <SidebarMenuButton
                asChild
                isActive={esActual(enlace)}
                tooltip={enlace.titulo}
                className={activo}
            >
                <Link href={enlace.href} prefetch onClick={alElegir}>
                    <enlace.icono />
                    <span>{enlace.titulo}</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    );

    const flotante = (modulo: Modulo) => (
        <SidebarMenuItem key={modulo.titulo}>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <SidebarMenuButton
                        isActive={contieneActual(modulo)}
                        tooltip={modulo.titulo}
                        className={activo}
                    >
                        <modulo.icono />
                        <span>{modulo.titulo}</span>
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    side="right"
                    align="start"
                    sideOffset={8}
                    className="min-w-52"
                >
                    <DropdownMenuLabel className="text-xs font-medium text-muted-foreground">
                        {modulo.titulo}
                    </DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    {modulo.enlaces.map((enlace) => (
                        <DropdownMenuItem
                            key={enlace.titulo}
                            asChild
                            data-active={esActual(enlace)}
                            className="cursor-pointer data-[active=true]:bg-foreground/7 data-[active=true]:[&_svg]:text-primary"
                        >
                            <Link href={enlace.href} prefetch>
                                <enlace.icono />
                                {enlace.titulo}
                            </Link>
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    );

    const desplegable = (modulo: Modulo) => {
        const contiene = contieneActual(modulo);

        return (
            <Collapsible
                key={modulo.titulo}
                asChild
                open={abiertos.includes(modulo.titulo)}
                onOpenChange={(abrir) => alternar(modulo.titulo, abrir)}
                className="group/collapsible"
            >
                <SidebarMenuItem>
                    <CollapsibleTrigger asChild>
                        <SidebarMenuButton
                            data-contiene={contiene}
                            className="text-foreground/70 hover:text-foreground data-[contiene=true]:text-foreground [&>svg:first-child]:text-foreground/55 data-[contiene=true]:[&>svg:first-child]:text-primary"
                        >
                            <modulo.icono />
                            <span>{modulo.titulo}</span>
                            <ChevronRight className="ml-auto size-3.5! text-muted-foreground/70 transition-transform duration-200 ease-out group-data-[state=open]/collapsible:rotate-90 motion-reduce:transition-none" />
                        </SidebarMenuButton>
                    </CollapsibleTrigger>
                    <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down motion-reduce:animate-none">
                        <SidebarMenuSub className="mt-0.5 mb-1">
                            {modulo.enlaces.map((enlace) => (
                                <SidebarMenuSubItem key={enlace.titulo}>
                                    <SidebarMenuSubButton
                                        asChild
                                        isActive={esActual(enlace)}
                                        className={activo}
                                    >
                                        <Link
                                            href={enlace.href}
                                            prefetch
                                            onClick={alElegir}
                                        >
                                            <span>{enlace.titulo}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            ))}
                        </SidebarMenuSub>
                    </CollapsibleContent>
                </SidebarMenuItem>
            </Collapsible>
        );
    };

    return (
        <div ref={lista} className="flex flex-col">
            {secciones.map((seccion) => (
                <SidebarGroup key={seccion.titulo} className="py-1">
                    <SidebarGroupLabel className="h-7 text-[11px] font-medium tracking-[0.08em] text-muted-foreground/70 uppercase">
                        {seccion.titulo}
                    </SidebarGroupLabel>
                    <SidebarMenu className="gap-0.5">
                        {seccion.entradas.map((entrada) =>
                            !esModulo(entrada)
                                ? hoja(entrada)
                                : compacto
                                  ? flotante(entrada)
                                  : desplegable(entrada),
                        )}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </div>
    );
}

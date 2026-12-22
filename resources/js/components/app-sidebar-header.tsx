import { Breadcrumbs } from '@/components/breadcrumbs';
import { CampanaAlertas } from '@/components/header/campana-alertas';
import { PantallaCompleta } from '@/components/header/pantalla-completa';
import { SelectorTema } from '@/components/header/selector-tema';
import { NavUser } from '@/components/nav-user';
import { SelectorSucursal } from '@/components/selector-sucursal';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    return (
        <header className="flex h-16 shrink-0 items-center gap-2 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="ml-auto flex min-w-0 items-center gap-1 sm:gap-2">
                <SelectorSucursal />
                <div className="flex items-center">
                    <PantallaCompleta />
                    <SelectorTema />
                    <CampanaAlertas />
                </div>
                <NavUser />
            </div>
        </header>
    );
}

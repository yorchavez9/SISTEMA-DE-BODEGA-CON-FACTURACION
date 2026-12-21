import { Busqueda } from '@/components/shared/busqueda';
import { Filtro } from '@/components/shared/filtros';

export type FiltrosTerceros = { buscar: string; estado: string };

export function BarraTerceros({
    filtros,
    onFiltrar,
}: {
    filtros: FiltrosTerceros;
    onFiltrar: (filtros: FiltrosTerceros) => void;
}) {
    return (
        <div className="mb-4 flex flex-wrap gap-2">
            <Busqueda
                valor={filtros.buscar}
                etiqueta="Buscar por nombre, documento o teléfono"
                onBuscar={(buscar) => onFiltrar({ ...filtros, buscar })}
            />
            <Filtro
                etiqueta="Estado"
                valor={filtros.estado}
                opciones={[
                    { valor: 'activos', etiqueta: 'Activos' },
                    { valor: 'inactivos', etiqueta: 'Inactivos' },
                ]}
                onCambiar={(estado) => onFiltrar({ ...filtros, estado })}
            />
        </div>
    );
}

type Identificado = {
    nombre: string;
    tipo_nombre: string | null;
    num_doc: string | null;
};

/** Celda con el nombre y, debajo, el documento. */
export function Identidad({ nombre, tipo_nombre, num_doc }: Identificado) {
    return (
        <>
            <span className="font-medium">{nombre}</span>
            <span className="block text-sm text-muted-foreground">
                {num_doc ? `${tipo_nombre} ${num_doc}` : 'Sin documento'}
            </span>
        </>
    );
}

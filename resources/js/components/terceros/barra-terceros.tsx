import { ordenElegido } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';

export type FiltrosTerceros = { buscar: string; estado: string };

/** Búsqueda y filtro de estado de clientes y proveedores, para su tabla. */
export function barraTerceros(
    filtros: FiltrosTerceros,
    onFiltrar: (filtros: FiltrosTerceros & { orden?: string }) => void,
) {
    const filtrar = (cambio: Partial<FiltrosTerceros>) =>
        onFiltrar({ ...filtros, ...cambio, orden: ordenElegido() });

    return {
        busqueda: {
            etiqueta: 'Buscar por nombre, documento o teléfono',
            valor: filtros.buscar,
            onBuscar: (buscar: string) => filtrar({ buscar }),
        },
        herramientas: (
            <Filtro
                etiqueta="Estado"
                valor={filtros.estado}
                opciones={[
                    { valor: 'activos', etiqueta: 'Activos' },
                    { valor: 'inactivos', etiqueta: 'Inactivos' },
                ]}
                onCambiar={(estado) => filtrar({ estado })}
            />
        ),
    };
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
            <span className="mt-0.5 block text-[13px] leading-5 text-muted-foreground">
                {num_doc ? `${tipo_nombre} ${num_doc}` : 'Sin documento'}
            </span>
        </>
    );
}

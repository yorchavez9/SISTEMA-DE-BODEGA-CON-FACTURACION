import type { ReactNode } from 'react';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Vacio } from '@/components/shared/vacio';
import { cn } from '@/lib/utils';

export type Columna<Fila> = {
    clave: string;
    titulo: string;
    celda: (fila: Fila) => ReactNode;
    /** Importes y cantidades se alinean a la derecha. */
    numerica?: boolean;
    /** Oculta la columna en pantallas pequeñas. */
    secundaria?: boolean;
};

type DataTableProps<Fila> = {
    columnas: Columna<Fila>[];
    filas: Fila[];
    claveFila: (fila: Fila) => string | number;
    vacio?: ReactNode;
};

export function DataTable<Fila>({
    columnas,
    filas,
    claveFila,
    vacio = 'No hay datos para mostrar.',
}: DataTableProps<Fila>) {
    const clases = (columna: Columna<Fila>) =>
        cn(
            columna.numerica && 'text-right tabular-nums',
            columna.secundaria && 'hidden md:table-cell',
        );

    return (
        <div className="panel px-2 py-1">
            <Table>
                <TableHeader>
                    <TableRow className="hover:bg-transparent">
                        {columnas.map((columna) => (
                            <TableHead
                                key={columna.clave}
                                className={clases(columna)}
                            >
                                {columna.titulo}
                            </TableHead>
                        ))}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {filas.length === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell
                                colSpan={columnas.length}
                                className="p-0 whitespace-normal"
                            >
                                <Vacio>{vacio}</Vacio>
                            </TableCell>
                        </TableRow>
                    )}
                    {filas.map((fila) => (
                        <TableRow key={claveFila(fila)}>
                            {columnas.map((columna) => (
                                <TableCell
                                    key={columna.clave}
                                    className={clases(columna)}
                                >
                                    {columna.celda(fila)}
                                </TableCell>
                            ))}
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

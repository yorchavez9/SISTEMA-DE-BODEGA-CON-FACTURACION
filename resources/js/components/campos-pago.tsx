import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { Seleccion } from '@/components/shared/seleccion';
import { Input } from '@/components/ui/input';

export type Metodo = {
    id: number;
    nombre: string;
    requiere_referencia: boolean;
    efectivo?: boolean;
};

type CamposPagoProps = {
    metodos: Metodo[];
    metodo: string;
    referencia: string;
    /** Caja abierta de quien paga; con ella se ofrece sacar el efectivo de ahí. */
    caja?: string | null;
    desdeCaja?: boolean;
    errores: Record<string, string | undefined>;
    onCambiar: (cambio: {
        metodo_pago_id?: string;
        referencia?: string;
        desde_caja?: boolean;
    }) => void;
};

export function CamposPago({
    metodos,
    metodo,
    referencia,
    caja,
    desdeCaja = false,
    errores,
    onCambiar,
}: CamposPagoProps) {
    const exige = metodos.some(
        ({ id, requiere_referencia }) =>
            String(id) === metodo && requiere_referencia,
    );

    const esEfectivo = metodos.some(
        ({ id, efectivo }) => String(id) === metodo && efectivo,
    );

    return (
        <div className="grid items-start gap-5 sm:grid-cols-2">
            <Seleccion
                id="metodo_pago_id"
                etiqueta="Método de pago"
                valor={metodo}
                opciones={metodos.map(({ id, nombre }) => ({
                    valor: String(id),
                    etiqueta: nombre,
                }))}
                onCambiar={(valor) =>
                    onCambiar({
                        metodo_pago_id: valor,
                        ...(caja && { desde_caja: false }),
                    })
                }
                error={errores.metodo_pago_id}
            />
            {exige && (
                <Campo
                    id="referencia"
                    etiqueta="Número de operación"
                    error={errores.referencia}
                >
                    <Input
                        id="referencia"
                        value={referencia}
                        onChange={(e) =>
                            onCambiar({ referencia: e.target.value })
                        }
                        maxLength={50}
                        autoComplete="off"
                        required
                    />
                </Campo>
            )}
            {caja && esEfectivo && (
                <div className="sm:col-span-2">
                    <Casilla
                        id="desde_caja"
                        etiqueta={`El dinero sale de mi caja (${caja})`}
                        ayuda="Se anota como egreso y cuenta en el cierre."
                        marcada={desdeCaja}
                        onCambiar={(desde_caja) => onCambiar({ desde_caja })}
                    />
                </div>
            )}
        </div>
    );
}

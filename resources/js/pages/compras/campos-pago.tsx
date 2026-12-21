import { Campo } from '@/components/shared/campo';
import { Seleccion } from '@/components/shared/seleccion';
import { Input } from '@/components/ui/input';

export type Metodo = {
    id: number;
    nombre: string;
    requiere_referencia: boolean;
};

type CamposPagoProps = {
    metodos: Metodo[];
    metodo: string;
    referencia: string;
    errores: Record<string, string | undefined>;
    onCambiar: (cambio: {
        metodo_pago_id?: string;
        referencia?: string;
    }) => void;
};

export function CamposPago({
    metodos,
    metodo,
    referencia,
    errores,
    onCambiar,
}: CamposPagoProps) {
    const exige = metodos.some(
        ({ id, requiere_referencia }) =>
            String(id) === metodo && requiere_referencia,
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
                onCambiar={(valor) => onCambiar({ metodo_pago_id: valor })}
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
        </div>
    );
}

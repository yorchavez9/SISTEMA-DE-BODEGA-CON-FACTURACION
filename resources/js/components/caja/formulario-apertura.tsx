import { useForm } from '@inertiajs/react';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import { Input } from '@/components/ui/input';
import { abrir } from '@/routes/caja';

export type CajaDisponible = {
    id: number;
    nombre: string;
    ocupada_por: string | null;
};

export function FormularioApertura({
    cajas,
    onCerrar,
}: {
    cajas: CajaDisponible[];
    onCerrar: () => void;
}) {
    const libres = cajas.filter(({ ocupada_por }) => ocupada_por === null);
    const { data, setData, submit, processing, errors } = useForm({
        caja_id: libres.length > 0 ? String(libres[0].id) : '',
        monto_apertura: '',
    });

    return (
        <Formulario
            procesando={processing || libres.length === 0}
            accion="Abrir caja"
            onGuardar={() =>
                submit(abrir(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            {libres.length === 0 ? (
                <p>
                    No hay cajas libres:{' '}
                    {cajas
                        .map(
                            ({ nombre, ocupada_por }) =>
                                `${nombre} (${ocupada_por})`,
                        )
                        .join(', ')}
                    . Un administrador puede crear otra en Configuración, Cobro.
                </p>
            ) : (
                <>
                    <Seleccion
                        id="caja_id"
                        etiqueta="Caja"
                        valor={data.caja_id}
                        opciones={libres.map(({ id, nombre }) => ({
                            valor: String(id),
                            etiqueta: nombre,
                        }))}
                        onCambiar={(valor) => setData('caja_id', valor)}
                        error={errors.caja_id}
                    />
                    <Campo
                        id="monto_apertura"
                        etiqueta="Efectivo inicial (S/)"
                        error={errors.monto_apertura}
                        ayuda="Cuenta los billetes y monedas con que empiezas."
                    >
                        <Input
                            id="monto_apertura"
                            type="number"
                            min="0"
                            step="0.01"
                            value={data.monto_apertura}
                            onChange={(e) =>
                                setData('monto_apertura', e.target.value)
                            }
                            autoFocus
                            required
                        />
                    </Campo>
                </>
            )}
        </Formulario>
    );
}

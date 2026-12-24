import { useForm } from '@inertiajs/react';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import { Input } from '@/components/ui/input';
import { formatearSoles } from '@/lib/formato';
import { abrir } from '@/routes/caja';

export type CajaDisponible = {
    id: number;
    nombre: string;
    ocupada_por: string | null;
    /** Lo contado en el último cierre de esa caja. */
    al_cerrar: string | null;
};

export function FormularioApertura({
    cajas,
    onCerrar,
}: {
    cajas: CajaDisponible[];
    onCerrar: () => void;
}) {
    const libres = cajas.filter(({ ocupada_por }) => ocupada_por === null);
    const montoDe = (id: string) =>
        libres.find((caja) => String(caja.id) === id)?.al_cerrar ?? null;
    const primera = libres.length > 0 ? String(libres[0].id) : '';
    const { data, setData, submit, processing, errors } = useForm({
        caja_id: primera,
        monto_apertura: montoDe(primera) ?? '',
        motivo: '',
    });
    const alCerrar = montoDe(data.caja_id);
    const distinto =
        alCerrar !== null &&
        data.monto_apertura !== '' &&
        Number(data.monto_apertura) !== Number(alCerrar);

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
                        onCambiar={(valor) =>
                            setData({
                                caja_id: valor,
                                monto_apertura: montoDe(valor) ?? '',
                                motivo: '',
                            })
                        }
                        error={errors.caja_id}
                    />
                    <Campo
                        id="monto_apertura"
                        etiqueta="Efectivo inicial (S/)"
                        error={errors.monto_apertura}
                        ayuda={
                            alCerrar === null
                                ? 'Cuenta los billetes y monedas con que empiezas.'
                                : `Al cerrar se contaron ${formatearSoles(alCerrar)}. Cuéntalo y confírmalo.`
                        }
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
                    {(distinto || errors.motivo) && (
                        <Campo
                            id="motivo"
                            etiqueta="¿Por qué empiezas con otro monto?"
                            error={errors.motivo}
                        >
                            <Input
                                id="motivo"
                                value={data.motivo}
                                onChange={(e) =>
                                    setData('motivo', e.target.value)
                                }
                                maxLength={200}
                                placeholder="El dueño retiró el efectivo del día"
                                required
                            />
                        </Campo>
                    )}
                </>
            )}
        </Formulario>
    );
}

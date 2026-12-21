import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatearSoles } from '@/lib/formato';
import { cerrar, mover } from '@/routes/caja';

export type Turno = {
    id: number;
    caja: string;
    usuario: string;
    propia: boolean;
    monto_apertura: string;
    abierta_at: string;
    cerrada_at: string | null;
    /** Nulo si quien mira no debe conocerlo antes de contar. */
    esperado: string | null;
    efectivo_contado: string | null;
    diferencia: string | null;
};

export type TipoMovimiento = 'ingreso' | 'egreso';

export function FormularioMovimiento({
    turno,
    tipo,
    onCerrar,
}: {
    turno: Turno;
    tipo: TipoMovimiento;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        tipo,
        monto: '',
        concepto: '',
    });

    return (
        <Formulario
            procesando={processing}
            accion={
                tipo === 'ingreso' ? 'Registrar ingreso' : 'Registrar egreso'
            }
            onGuardar={() =>
                submit(mover(turno.id), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo id="monto" etiqueta="Monto (S/)" error={errors.monto}>
                <Input
                    id="monto"
                    type="number"
                    min="0.01"
                    step="0.01"
                    value={data.monto}
                    onChange={(e) => setData('monto', e.target.value)}
                    autoFocus
                    required
                />
            </Campo>
            <Campo id="concepto" etiqueta="Concepto" error={errors.concepto}>
                <Input
                    id="concepto"
                    value={data.concepto}
                    onChange={(e) => setData('concepto', e.target.value)}
                    maxLength={200}
                    placeholder={
                        tipo === 'ingreso'
                            ? 'Sencillo para vuelto'
                            : 'Movilidad'
                    }
                    required
                />
            </Campo>
        </Formulario>
    );
}

export function FormularioCierre({
    turno,
    denominaciones,
    onCerrar,
}: {
    turno: Turno;
    denominaciones: string[];
    onCerrar: () => void;
}) {
    const [cantidades, setCantidades] = useState<Record<string, string>>({});
    const form = useForm({ motivo: '' });
    const errores = form.errors as Record<string, string | undefined>;
    const errorConteo = Object.entries(errores).find(([clave]) =>
        clave.startsWith('conteo'),
    )?.[1];
    // En céntimos, para no arrastrar residuos al sumar.
    const contado =
        denominaciones.reduce(
            (suma, valor) =>
                suma +
                Math.round(Number(valor) * 100) *
                    Number(cantidades[valor] || 0),
            0,
        ) / 100;

    const guardar = () => {
        form.transform((datos) => ({
            ...datos,
            conteo: denominaciones
                .filter((valor) => Number(cantidades[valor] || 0) > 0)
                .map((denominacion) => ({
                    denominacion,
                    cantidad: Number(cantidades[denominacion]),
                })),
        }));
        form.submit(cerrar(turno.id), { onSuccess: alGuardar(onCerrar) });
    };

    return (
        <Formulario
            procesando={form.processing}
            accion="Cerrar caja"
            onGuardar={guardar}
        >
            <p className="text-sm text-muted-foreground">
                Cuenta todo el efectivo, también el inicial. ¿Cuántos hay de
                cada uno?
            </p>
            <div className="grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-3">
                {denominaciones.map((valor, indice) => (
                    <div key={valor} className="flex items-center gap-3">
                        <Label
                            htmlFor={`d-${valor}`}
                            className="w-16 shrink-0 justify-end tabular-nums"
                        >
                            S/ {valor}
                        </Label>
                        <Input
                            id={`d-${valor}`}
                            type="number"
                            min="0"
                            max="99999"
                            step="1"
                            placeholder="0"
                            className="text-right"
                            value={cantidades[valor] ?? ''}
                            onChange={(e) =>
                                setCantidades({
                                    ...cantidades,
                                    [valor]: e.target.value,
                                })
                            }
                            autoFocus={indice === 0}
                        />
                    </div>
                ))}
            </div>
            <InputError message={errorConteo} />
            <p className="flex items-end justify-between rounded-xl bg-muted/50 p-4">
                <span className="text-sm text-muted-foreground">Contado</span>
                <span className="text-2xl font-semibold tabular-nums">
                    {formatearSoles(contado)}
                </span>
            </p>
            {(errores.motivo || form.data.motivo) && (
                <Campo
                    id="motivo"
                    etiqueta="Motivo de la diferencia"
                    error={errores.motivo}
                >
                    <Input
                        id="motivo"
                        value={form.data.motivo}
                        onChange={(e) => form.setData('motivo', e.target.value)}
                        maxLength={255}
                        placeholder="Vuelto mal entregado"
                    />
                </Campo>
            )}
        </Formulario>
    );
}

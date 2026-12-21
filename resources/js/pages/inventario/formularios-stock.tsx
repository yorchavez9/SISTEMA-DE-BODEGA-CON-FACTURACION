import { useForm, usePage } from '@inertiajs/react';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Input } from '@/components/ui/input';
import { formatearCantidad } from '@/lib/formato';
import { limites, mover } from '@/routes/inventario';

export type Existencia = {
    id: number;
    codigo_interno: string;
    nombre: string;
    activo: boolean;
    unidad: string;
    decimales: boolean;
    controla_vencimiento: boolean;
    cantidad: string;
    stock_minimo: string;
    stock_maximo: string | null;
    nivel: 'normal' | 'bajo' | 'agotado';
    costo: string | null;
    valor: string | null;
};

export type TipoMovimiento = 'entrada' | 'salida' | 'ajuste';

const TEXTOS = {
    entrada: {
        cantidad: 'Cantidad que entra',
        accion: 'Registrar entrada',
        motivos: ['Stock inicial', 'Bonificación del proveedor'],
    },
    salida: {
        cantidad: 'Cantidad que sale',
        accion: 'Registrar salida',
        motivos: ['Producto vencido', 'Producto dañado', 'Uso del negocio'],
    },
    ajuste: {
        cantidad: 'Cantidad contada',
        accion: 'Guardar conteo',
        motivos: ['Conteo físico', 'Corrección de un registro'],
    },
};

type FormularioProps = { existencia: Existencia; onCerrar: () => void };

/** La sucursal viaja con el formulario: el servidor rechaza el envío si cambió. */
const useSucursal = () => usePage().props.acceso_sucursales?.activa ?? 0;

export function FormularioMovimiento({
    existencia,
    tipo,
    onCerrar,
}: FormularioProps & { tipo: TipoMovimiento }) {
    const textos = TEXTOS[tipo];
    const paso = existencia.decimales ? '0.001' : '1';
    const { data, setData, submit, processing, errors } = useForm({
        tipo,
        sucursal_id: useSucursal(),
        cantidad: '',
        costo:
            tipo === 'entrada' && Number(existencia.costo) > 0
                ? String(Number(existencia.costo))
                : '',
        esperada: existencia.cantidad,
        motivo: '',
        vence_el: '',
        lote: '',
    });
    const conFecha = tipo === 'entrada' && existencia.controla_vencimiento;

    const actual = Number(existencia.cantidad);
    const escrita = Number(data.cantidad);
    const saldo =
        tipo === 'ajuste'
            ? escrita
            : actual + (tipo === 'entrada' ? escrita : -escrita);

    return (
        <Formulario
            procesando={processing}
            accion={textos.accion}
            onGuardar={() =>
                submit(mover(existencia.id), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <dl className="grid grid-cols-2 gap-4 rounded-xl bg-muted/50 p-4 text-sm">
                <div>
                    <dt className="text-muted-foreground">Stock actual</dt>
                    <dd className="text-lg font-semibold tabular-nums">
                        {formatearCantidad(actual)}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Quedará en</dt>
                    <dd className="text-lg font-semibold tabular-nums">
                        {data.cantidad === '' ? '—' : formatearCantidad(saldo)}
                    </dd>
                </div>
            </dl>
            <Campo
                id="cantidad"
                etiqueta={`${textos.cantidad} (${existencia.unidad.toLowerCase()})`}
                error={errors.cantidad}
            >
                <Input
                    id="cantidad"
                    type="number"
                    min={tipo === 'ajuste' ? 0 : paso}
                    max={tipo === 'salida' ? actual : undefined}
                    step={paso}
                    value={data.cantidad}
                    onChange={(e) => setData('cantidad', e.target.value)}
                    autoFocus
                    required
                />
            </Campo>
            {tipo === 'entrada' && (
                <Campo
                    id="costo"
                    etiqueta="Costo por unidad (S/)"
                    error={errors.costo}
                    ayuda="Lo que te costó cada una, sin IGV si lo usas como crédito fiscal."
                >
                    <Input
                        id="costo"
                        type="number"
                        min="0"
                        step="any"
                        value={data.costo}
                        onChange={(e) => setData('costo', e.target.value)}
                        required
                    />
                </Campo>
            )}
            {conFecha && (
                <div className="grid items-start gap-5 sm:grid-cols-2">
                    <Campo
                        id="vence_el"
                        etiqueta="Vence el"
                        error={errors.vence_el}
                    >
                        <Input
                            id="vence_el"
                            type="date"
                            value={data.vence_el}
                            onChange={(e) =>
                                setData('vence_el', e.target.value)
                            }
                            required
                        />
                    </Campo>
                    <Campo
                        id="lote"
                        etiqueta="Lote (opcional)"
                        error={errors.lote}
                    >
                        <Input
                            id="lote"
                            value={data.lote}
                            onChange={(e) => setData('lote', e.target.value)}
                            maxLength={30}
                            autoComplete="off"
                        />
                    </Campo>
                </div>
            )}
            <Campo id="motivo" etiqueta="Motivo" error={errors.motivo}>
                <Input
                    id="motivo"
                    list="motivos"
                    value={data.motivo}
                    onChange={(e) => setData('motivo', e.target.value)}
                    maxLength={255}
                    placeholder={textos.motivos[0]}
                    autoComplete="off"
                    required
                />
                <datalist id="motivos">
                    {textos.motivos.map((motivo) => (
                        <option key={motivo} value={motivo} />
                    ))}
                </datalist>
            </Campo>
        </Formulario>
    );
}

export function FormularioLimites({ existencia, onCerrar }: FormularioProps) {
    const paso = existencia.decimales ? '0.001' : '1';
    const { data, setData, submit, processing, errors } = useForm({
        sucursal_id: useSucursal(),
        stock_minimo: String(Number(existencia.stock_minimo)),
        stock_maximo: existencia.stock_maximo
            ? String(Number(existencia.stock_maximo))
            : '',
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(limites(existencia.id), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="stock_minimo"
                    etiqueta="Stock mínimo"
                    error={errors.stock_minimo}
                    ayuda="Al llegar aquí verás un aviso. No impide vender."
                >
                    <Input
                        id="stock_minimo"
                        type="number"
                        min="0"
                        step={paso}
                        value={data.stock_minimo}
                        onChange={(e) =>
                            setData('stock_minimo', e.target.value)
                        }
                        autoFocus
                        required
                    />
                </Campo>
                <Campo
                    id="stock_maximo"
                    etiqueta="Stock máximo"
                    error={errors.stock_maximo}
                    ayuda="Opcional: hasta cuánto conviene reponer."
                >
                    <Input
                        id="stock_maximo"
                        type="number"
                        min={paso}
                        step={paso}
                        value={data.stock_maximo}
                        onChange={(e) =>
                            setData('stock_maximo', e.target.value)
                        }
                    />
                </Campo>
            </div>
        </Formulario>
    );
}

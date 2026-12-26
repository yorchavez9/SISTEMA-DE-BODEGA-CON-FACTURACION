import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { Interruptor } from '@/components/shared/interruptor';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { reemplazar, store } from '@/routes/configuracion/empresas';

export const camposEmpresa = {
    ruc: 'RUC',
    razon_social: 'Razón social',
    nombre_comercial: 'Nombre comercial',
    direccion: 'Dirección fiscal',
    departamento: 'Departamento',
    provincia: 'Provincia',
    distrito: 'Distrito',
    ubigeo: 'Ubigeo',
    telefono: 'Teléfono',
    email: 'Correo',
};

export type ClaveEmpresa = keyof typeof camposEmpresa;

export type ValoresEmpresa = Record<ClaveEmpresa, string>;

export const clavesEmpresa = Object.keys(camposEmpresa) as ClaveEmpresa[];

const opcionales: ClaveEmpresa[] = ['nombre_comercial', 'telefono', 'email'];

/**
 * Por tema y por largo: lo corto comparte fila, lo largo la ocupa entera.
 * La rejilla es de seis columnas en pantallas anchas.
 */
const bloques: { titulo: string; campos: [ClaveEmpresa, string][] }[] = [
    {
        titulo: 'Identificación',
        campos: [
            ['ruc', 'sm:col-span-2'],
            ['razon_social', 'sm:col-span-4'],
            ['nombre_comercial', 'sm:col-span-6'],
        ],
    },
    {
        titulo: 'Domicilio fiscal',
        campos: [
            ['direccion', 'sm:col-span-6'],
            ['departamento', 'sm:col-span-2'],
            ['provincia', 'sm:col-span-2'],
            ['distrito', 'sm:col-span-2'],
            ['ubigeo', 'sm:col-span-2'],
        ],
    },
    {
        titulo: 'Contacto',
        campos: [
            ['telefono', 'sm:col-span-2'],
            ['email', 'sm:col-span-4'],
        ],
    },
];

export function valoresEmpresa(
    empresa: Partial<Record<ClaveEmpresa, string | null>> | null,
): ValoresEmpresa {
    return Object.fromEntries(
        clavesEmpresa.map((clave) => [clave, empresa?.[clave] ?? '']),
    ) as ValoresEmpresa;
}

type CamposProps = {
    datos: ValoresEmpresa;
    onCambiar: (clave: ClaveEmpresa, valor: string) => void;
    errores: Partial<Record<string, string>>;
    /** Ya emitió con este RUC: no se puede cambiar. */
    rucFijo?: boolean;
    /** Qué pasa si se cambia el RUC. */
    avisoRuc?: string;
};

/** Los datos de la ficha RUC, agrupados como en ella. */
export function CamposEmpresa({
    datos,
    onCambiar,
    errores,
    rucFijo = false,
    avisoRuc,
}: CamposProps) {
    return (
        <div className="space-y-7">
            {bloques.map(({ titulo, campos }) => (
                <fieldset key={titulo} className="space-y-4">
                    <legend className="mb-4 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        {titulo}
                    </legend>
                    <div className="grid items-start gap-x-4 gap-y-5 sm:grid-cols-6">
                        {campos.map(([clave, ancho]) => (
                            <div key={clave} className={cn('min-w-0', ancho)}>
                                <Campo
                                    id={clave}
                                    etiqueta={
                                        opcionales.includes(clave)
                                            ? `${camposEmpresa[clave]} (opcional)`
                                            : camposEmpresa[clave]
                                    }
                                    error={errores[clave]}
                                    ayuda={
                                        clave === 'ubigeo'
                                            ? 'Código de 6 dígitos del distrito.'
                                            : clave === 'ruc' && rucFijo
                                              ? 'Ya emitió comprobantes reales con este RUC: no se puede cambiar.'
                                              : clave === 'ruc'
                                                ? avisoRuc
                                                : undefined
                                    }
                                >
                                    <Input
                                        id={clave}
                                        type={
                                            clave === 'email' ? 'email' : 'text'
                                        }
                                        inputMode={
                                            clave === 'ruc' ||
                                            clave === 'ubigeo'
                                                ? 'numeric'
                                                : clave === 'telefono'
                                                  ? 'tel'
                                                  : undefined
                                        }
                                        maxLength={
                                            clave === 'ruc'
                                                ? 11
                                                : clave === 'ubigeo'
                                                  ? 6
                                                  : undefined
                                        }
                                        className={
                                            clave === 'ruc' ||
                                            clave === 'ubigeo'
                                                ? 'tabular-nums'
                                                : undefined
                                        }
                                        readOnly={clave === 'ruc' && rucFijo}
                                        value={datos[clave]}
                                        onChange={(e) =>
                                            onCambiar(clave, e.target.value)
                                        }
                                        aria-invalid={
                                            errores[clave] ? true : undefined
                                        }
                                        required={!opcionales.includes(clave)}
                                    />
                                </Campo>
                            </div>
                        ))}
                    </div>
                </fieldset>
            ))}
        </div>
    );
}

/** Alta de una empresa, con su sucursal principal si se quiere. */
export function FormularioEmpresa({ onCerrar }: { onCerrar: () => void }) {
    const { data, setData, submit, processing, errors } = useForm({
        ...valoresEmpresa(null),
        crear_sucursal: true,
        sucursal_nombre: '',
    });
    const errores = errors as Partial<Record<string, string>>;

    return (
        <Formulario
            procesando={processing}
            accion="Registrar empresa"
            onGuardar={() =>
                submit(store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <CamposEmpresa
                datos={data}
                onCambiar={(clave, valor) => setData(clave, valor)}
                errores={errores}
            />
            <div className="space-y-4">
                <Interruptor
                    id="crear_sucursal"
                    etiqueta="Crear también su sucursal principal"
                    ayuda="Con el código 0000 y la dirección fiscal. Los locales anexos se agregan después."
                    activo={data.crear_sucursal}
                    onCambiar={(valor) => setData('crear_sucursal', valor)}
                />
                {data.crear_sucursal && (
                    <Campo
                        id="sucursal_nombre"
                        etiqueta="Nombre de la sucursal"
                        error={errores.sucursal_nombre}
                        ayuda="Así la verán los usuarios al elegir dónde trabajan."
                    >
                        <Input
                            id="sucursal_nombre"
                            value={data.sucursal_nombre}
                            onChange={(e) =>
                                setData('sucursal_nombre', e.target.value)
                            }
                            maxLength={100}
                            required
                        />
                    </Campo>
                )}
            </div>
        </Formulario>
    );
}

/**
 * Con una sola empresa: empieza con otra desde cero. La actual, ya
 * desconectada, queda desactivada con sus sucursales.
 */
export function FormularioReemplazo({
    nombre,
    onCerrar,
}: {
    nombre: string;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        ...valoresEmpresa(null),
        sucursal_nombre: '',
        confirmado: false,
    });
    const errores = errors as Partial<Record<string, string>>;

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.confirmado}
            accion="Registrar y empezar"
            onGuardar={() =>
                submit(reemplazar(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <CamposEmpresa
                datos={data}
                onCambiar={(clave, valor) => setData(clave, valor)}
                errores={errores}
            />
            <Campo
                id="sucursal_nombre"
                etiqueta="Nombre de su sucursal principal"
                error={errores.sucursal_nombre}
                ayuda="Con el código 0000 y la dirección fiscal. Debe ser distinto al de las sucursales anteriores."
            >
                <Input
                    id="sucursal_nombre"
                    value={data.sucursal_nombre}
                    onChange={(e) => setData('sucursal_nombre', e.target.value)}
                    maxLength={100}
                    required
                />
            </Campo>
            <div className="space-y-2">
                <Casilla
                    id="confirmado_reemplazo"
                    etiqueta={`Entiendo que ${nombre} y sus sucursales quedarán desactivadas`}
                    marcada={data.confirmado}
                    onCambiar={(valor) => setData('confirmado', valor)}
                />
                <InputError message={errores.confirmado} />
            </div>
        </Formulario>
    );
}

import { useForm } from '@inertiajs/react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/configuracion/empresas';
import type { DatosEmpresa } from './tipos';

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

export const clavesEmpresa = Object.keys(camposEmpresa) as ClaveEmpresa[];
const opcionales: ClaveEmpresa[] = ['nombre_comercial', 'telefono', 'email'];
const anchos: ClaveEmpresa[] = [
    'razon_social',
    'nombre_comercial',
    'direccion',
];

type Props = {
    /** Sin empresa es un alta. */
    empresa: DatosEmpresa | null;
    onCerrar: () => void;
};

export function FormularioEmpresa({ empresa, onCerrar }: Props) {
    const { data, setData, submit, processing, errors } = useForm({
        ...(Object.fromEntries(
            clavesEmpresa.map((clave) => [clave, empresa?.[clave] ?? '']),
        ) as Record<ClaveEmpresa, string>),
        crear_sucursal: true,
        sucursal_nombre: '',
    });
    const errores = errors as Partial<Record<string, string>>;

    return (
        <Formulario
            procesando={processing}
            accion={empresa ? 'Guardar cambios' : 'Registrar empresa'}
            onGuardar={() =>
                submit(empresa ? update(empresa.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                {clavesEmpresa.map((clave) => (
                    <div
                        key={clave}
                        className={
                            anchos.includes(clave) ? 'sm:col-span-2' : ''
                        }
                    >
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
                                    : clave === 'ruc' && empresa?.emitio
                                      ? 'Ya emitió comprobantes con este RUC: no se puede cambiar.'
                                      : undefined
                            }
                        >
                            <Input
                                id={clave}
                                type={clave === 'email' ? 'email' : 'text'}
                                inputMode={
                                    clave === 'ruc' || clave === 'ubigeo'
                                        ? 'numeric'
                                        : undefined
                                }
                                maxLength={
                                    clave === 'ruc'
                                        ? 11
                                        : clave === 'ubigeo'
                                          ? 6
                                          : undefined
                                }
                                readOnly={clave === 'ruc' && empresa?.emitio}
                                value={data[clave]}
                                onChange={(e) => setData(clave, e.target.value)}
                                required={!opcionales.includes(clave)}
                            />
                        </Campo>
                    </div>
                ))}
            </div>
            {!empresa && (
                <div className="space-y-5 rounded-xl bg-muted/50 p-4">
                    <Casilla
                        id="crear_sucursal"
                        etiqueta="Crear también su sucursal principal"
                        ayuda="Con el código 0000 y la dirección fiscal. Podrás agregar locales anexos después."
                        marcada={data.crear_sucursal}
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
            )}
        </Formulario>
    );
}

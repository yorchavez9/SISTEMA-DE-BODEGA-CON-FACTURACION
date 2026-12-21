import { useForm } from '@inertiajs/react';
import PasswordInput from '@/components/password-input';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/usuarios';
import type { SucursalResumen } from '@/types/auth';

export type Usuario = {
    id: number;
    nombre: string;
    correo: string;
    rol: string | null;
    activo: boolean;
    sucursales: number[];
    editable: boolean;
};

type Props = {
    usuario: Usuario | null;
    roles: string[];
    sucursales: SucursalResumen[];
    reglasContrasena: string;
    onCerrar: () => void;
};

export function FormularioUsuario({
    usuario,
    roles,
    sucursales,
    reglasContrasena,
    onCerrar,
}: Props) {
    const { data, setData, submit, processing, errors, reset } = useForm({
        name: usuario?.nombre ?? '',
        email: usuario?.correo ?? '',
        rol: usuario?.rol ?? '',
        activo: usuario?.activo ?? true,
        sucursales: usuario
            ? usuario.sucursales.filter((id) =>
                  sucursales.some((sucursal) => sucursal.id === id),
              )
            : sucursales.length === 1
              ? [sucursales[0].id]
              : [],
        password: '',
        password_confirmation: '',
    });

    const errorSucursales = Object.entries(errors).find(([campo]) =>
        campo.startsWith('sucursales'),
    )?.[1];

    const guardar = () =>
        submit(usuario ? update(usuario.id) : store(), {
            preserveScroll: true,
            onSuccess: alGuardar(onCerrar),
            onError: () => reset('password', 'password_confirmation'),
        });

    return (
        <Formulario
            onGuardar={guardar}
            procesando={processing}
            accion={usuario ? 'Guardar cambios' : 'Crear usuario'}
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo id="name" etiqueta="Nombre" error={errors.name}>
                    <Input
                        id="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="Nombre y apellido"
                        autoComplete="off"
                        required
                    />
                </Campo>
                <Seleccion
                    id="rol"
                    etiqueta="Rol"
                    error={errors.rol}
                    valor={data.rol}
                    onCambiar={(rol) => setData('rol', rol)}
                    opciones={roles.map((rol) => ({
                        valor: rol,
                        etiqueta: rol,
                    }))}
                />
            </div>
            <Campo
                id="email"
                etiqueta="Correo"
                error={errors.email}
                ayuda="Lo usará para iniciar sesión."
            >
                <Input
                    id="email"
                    type="email"
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    placeholder="correo@ejemplo.com"
                    autoComplete="off"
                    required
                />
            </Campo>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="password"
                    etiqueta={usuario ? 'Nueva contraseña' : 'Contraseña'}
                    error={errors.password}
                >
                    <PasswordInput
                        id="password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        autoComplete="new-password"
                        passwordrules={reglasContrasena}
                        required={!usuario}
                    />
                </Campo>
                <Campo
                    id="password_confirmation"
                    etiqueta="Repite la contraseña"
                    error={errors.password_confirmation}
                >
                    <PasswordInput
                        id="password_confirmation"
                        value={data.password_confirmation}
                        onChange={(e) =>
                            setData('password_confirmation', e.target.value)
                        }
                        autoComplete="new-password"
                        required={!usuario || data.password !== ''}
                    />
                </Campo>
            </div>
            {usuario && (
                <p className="text-sm text-muted-foreground">
                    Deja la contraseña vacía para conservar la actual. Si la
                    cambias, se cerrarán sus sesiones.
                </p>
            )}
            {data.rol && data.rol !== 'Administrador' && (
                <fieldset className="space-y-2">
                    <legend className="mb-2 text-sm font-medium">
                        Sucursales donde trabaja
                    </legend>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {sucursales.map(({ id, nombre }) => (
                            <Casilla
                                key={id}
                                id={`sucursal-${id}`}
                                etiqueta={nombre}
                                marcada={data.sucursales.includes(id)}
                                onCambiar={(marcada) =>
                                    setData(
                                        'sucursales',
                                        marcada
                                            ? [...data.sucursales, id]
                                            : data.sucursales.filter(
                                                  (otra) => otra !== id,
                                              ),
                                    )
                                }
                            />
                        ))}
                    </div>
                    <InputError message={errorSucursales} />
                </fieldset>
            )}
            <Casilla
                id="activo"
                etiqueta="Usuario activo"
                ayuda="Puede iniciar sesión y usar el sistema."
                marcada={data.activo}
                onCambiar={(activo) => setData('activo', activo)}
            />
        </Formulario>
    );
}

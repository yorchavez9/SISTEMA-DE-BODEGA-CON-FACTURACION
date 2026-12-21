import { useForm } from '@inertiajs/react';
import PasswordInput from '@/components/password-input';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { store, update } from '@/routes/usuarios';

export type Usuario = {
    id: number;
    nombre: string;
    correo: string;
    rol: string | null;
    activo: boolean;
    editable: boolean;
};

type Props = {
    usuario: Usuario | null;
    roles: string[];
    reglasContrasena: string;
    onCerrar: () => void;
};

export function FormularioUsuario({
    usuario,
    roles,
    reglasContrasena,
    onCerrar,
}: Props) {
    const { data, setData, submit, processing, errors, reset } = useForm({
        name: usuario?.nombre ?? '',
        email: usuario?.correo ?? '',
        rol: usuario?.rol ?? '',
        activo: usuario?.activo ?? true,
        password: '',
        password_confirmation: '',
    });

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
                <Campo id="rol" etiqueta="Rol" error={errors.rol}>
                    <Select
                        value={data.rol}
                        onValueChange={(rol) => setData('rol', rol)}
                    >
                        <SelectTrigger id="rol" className="w-full">
                            <SelectValue placeholder="Elige un rol" />
                        </SelectTrigger>
                        <SelectContent>
                            {roles.map((rol) => (
                                <SelectItem key={rol} value={rol}>
                                    {rol}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Campo>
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
            <Label
                htmlFor="activo"
                className="flex cursor-pointer items-center gap-3 rounded-xl border p-4 transition-colors hover:bg-accent/50 has-data-[state=checked]:border-primary/40 has-data-[state=checked]:bg-primary/5"
            >
                <Checkbox
                    id="activo"
                    checked={data.activo}
                    onCheckedChange={(valor) =>
                        setData('activo', valor === true)
                    }
                />
                <span className="space-y-1">
                    <span className="block">Usuario activo</span>
                    <span className="block font-normal text-muted-foreground">
                        Puede iniciar sesión y usar el sistema.
                    </span>
                </span>
            </Label>
        </Formulario>
    );
}

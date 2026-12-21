import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import PasswordInput from '@/components/password-input';
import { Campo } from '@/components/shared/campo';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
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
import { index, store, update } from '@/routes/usuarios';

type Props = {
    usuario: {
        id: number;
        nombre: string;
        correo: string;
        rol: string | null;
        activo: boolean;
    } | null;
    roles: string[];
    reglasContrasena: string;
};

export default function FormularioUsuario({
    usuario,
    roles,
    reglasContrasena,
}: Props) {
    const { data, setData, submit, processing, errors, reset } = useForm({
        name: usuario?.nombre ?? '',
        email: usuario?.correo ?? '',
        rol: usuario?.rol ?? '',
        activo: usuario?.activo ?? true,
        password: '',
        password_confirmation: '',
    });

    const guardar = (evento: SubmitEvent) => {
        evento.preventDefault();
        submit(usuario ? update(usuario.id) : store(), {
            onError: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <Pagina titulo={usuario ? 'Editar usuario' : 'Nuevo usuario'}>
            <form onSubmit={guardar} className="max-w-xl space-y-6">
                <Campo id="name" etiqueta="Nombre" error={errors.name}>
                    <Input
                        id="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        autoComplete="off"
                        required
                        autoFocus
                    />
                </Campo>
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
                <Campo
                    id="password"
                    etiqueta={usuario ? 'Nueva contraseña' : 'Contraseña'}
                    error={errors.password}
                    ayuda={
                        usuario
                            ? 'Déjala vacía para conservar la actual. Si la cambias, se cerrarán sus sesiones.'
                            : undefined
                    }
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
                <div className="flex items-center gap-3">
                    <Checkbox
                        id="activo"
                        checked={data.activo}
                        onCheckedChange={(valor) =>
                            setData('activo', valor === true)
                        }
                    />
                    <Label htmlFor="activo">
                        Usuario activo (puede iniciar sesión)
                    </Label>
                </div>
                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        Guardar
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </Pagina>
    );
}

FormularioUsuario.layout = {
    breadcrumbs: [{ title: 'Usuarios', href: index() }],
};

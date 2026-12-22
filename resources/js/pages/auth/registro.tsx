import { Form, Head } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/registro';

type Props = {
    passwordRules: string;
    requisitos: string;
};

/** Primer inicio del sistema: se crea el administrador principal. */
export default function Registro({ passwordRules, requisitos }: Props) {
    return (
        <>
            <Head title="Primer acceso" />

            <div className="flex gap-3 rounded-2xl bg-card p-4">
                <ShieldCheck
                    className="mt-0.5 size-5 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <p className="text-sm">
                    Esta cuenta será el{' '}
                    <strong className="font-bold">
                        administrador principal
                    </strong>
                    , con todos los permisos. Después, las demás cuentas se
                    crean en Usuarios y este registro se cierra.
                </p>
            </div>

            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="name">Nombre</Label>
                            <Input
                                id="name"
                                name="name"
                                required
                                autoFocus
                                autoComplete="name"
                                placeholder="Tu nombre y apellido"
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">Correo</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoComplete="email"
                                placeholder="correo@ejemplo.com"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Contraseña</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="new-password"
                                placeholder="Contraseña"
                                passwordrules={passwordRules}
                                aria-describedby="requisitos"
                            />
                            <p
                                id="requisitos"
                                className="text-sm text-muted-foreground"
                            >
                                {requisitos}
                            </p>
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Repite la contraseña
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                                placeholder="Contraseña"
                                passwordrules={passwordRules}
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>

                        <Button
                            type="submit"
                            size="lg"
                            className="mt-2 w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Crear administrador y entrar
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

Registro.layout = {
    title: 'Bienvenido',
    description:
        'Es el primer inicio del sistema. Crea tu cuenta para empezar.',
};

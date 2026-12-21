import { Head, useForm } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import Heading from '@/components/heading';
import ManageTwoFactor from '@/components/manage-two-factor';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import PasswordInput from '@/components/password-input';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Button } from '@/components/ui/button';
import { useModal } from '@/hooks/use-modal';
import { edit } from '@/routes/security';
import { update } from '@/routes/user-password';

type Props = { passwordRules: string } & ManageTwoFactorProps;

type FormularioContrasenaProps = {
    passwordRules: string;
    onCerrar: () => void;
};

function FormularioContrasena({
    passwordRules,
    onCerrar,
}: FormularioContrasenaProps) {
    const { data, setData, submit, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    return (
        <Formulario
            procesando={processing}
            accion="Cambiar contraseña"
            onGuardar={() =>
                submit(update(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                    onError: () => reset(),
                })
            }
        >
            <Campo
                id="current_password"
                etiqueta="Contraseña actual"
                error={errors.current_password}
            >
                <PasswordInput
                    id="current_password"
                    value={data.current_password}
                    onChange={(e) =>
                        setData('current_password', e.target.value)
                    }
                    autoComplete="current-password"
                    required
                />
            </Campo>
            <Campo
                id="password"
                etiqueta="Nueva contraseña"
                error={errors.password}
                ayuda="Usa una contraseña larga que no emplees en otros sitios."
            >
                <PasswordInput
                    id="password"
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    autoComplete="new-password"
                    passwordrules={passwordRules}
                    required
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
                    required
                />
            </Campo>
        </Formulario>
    );
}

export default function Security({ passwordRules, ...dosPasos }: Props) {
    const modal = useModal();

    return (
        <>
            <Head title="Seguridad" />
            <h1 className="sr-only">Seguridad</h1>
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Contraseña"
                    description="Cámbiala si crees que alguien más la conoce"
                />
                <Button variant="outline" onClick={() => modal.abrir()}>
                    Cambiar contraseña
                </Button>
            </div>
            <ManageTwoFactor
                canManageTwoFactor={dosPasos.canManageTwoFactor}
                requiresConfirmation={dosPasos.requiresConfirmation}
                twoFactorEnabled={dosPasos.twoFactorEnabled}
            />
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={KeyRound}
                titulo="Cambiar contraseña"
                descripcion="Necesitas tu contraseña actual"
            >
                <FormularioContrasena
                    passwordRules={passwordRules}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </>
    );
}

Security.layout = {
    breadcrumbs: [{ title: 'Seguridad', href: edit() }],
};

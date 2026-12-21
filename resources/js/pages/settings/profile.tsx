import { Head, useForm, usePage } from '@inertiajs/react';
import { UserRoundPen } from 'lucide-react';
import Heading from '@/components/heading';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { edit, update } from '@/routes/profile';

function FormularioPerfil({ onCerrar }: { onCerrar: () => void }) {
    const { user } = usePage().props.auth;
    const { data, setData, submit, processing, errors } = useForm({
        name: user.name,
        email: user.email,
    });

    return (
        <Formulario
            procesando={processing}
            accion="Guardar cambios"
            onGuardar={() =>
                submit(update(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo id="name" etiqueta="Nombre" error={errors.name}>
                <Input
                    id="name"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    autoComplete="name"
                    required
                />
            </Campo>
            <Campo
                id="email"
                etiqueta="Correo"
                error={errors.email}
                ayuda="Lo usas para iniciar sesión."
            >
                <Input
                    id="email"
                    type="email"
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    autoComplete="username"
                    required
                />
            </Campo>
        </Formulario>
    );
}

export default function Profile() {
    const { user } = usePage().props.auth;
    const modal = useModal();

    return (
        <>
            <Head title="Mi perfil" />
            <h1 className="sr-only">Mi perfil</h1>
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Perfil"
                    description="Tu nombre y correo"
                />
                <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border p-5">
                    <div className="min-w-0">
                        <p className="font-medium">{user.name}</p>
                        <p className="truncate text-sm text-muted-foreground">
                            {user.email}
                        </p>
                    </div>
                    <Button variant="outline" onClick={() => modal.abrir()}>
                        Editar perfil
                    </Button>
                </div>
            </div>
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={UserRoundPen}
                titulo="Editar perfil"
                descripcion="Actualiza tu nombre y correo"
            >
                <FormularioPerfil onCerrar={modal.cerrar} />
            </Modal>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [{ title: 'Mi perfil', href: edit() }],
};

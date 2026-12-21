import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store, update } from '@/routes/roles';

export type Rol = {
    id: number;
    nombre: string;
    usuarios: number;
    permisos: string[];
    esBase: boolean;
    editable: boolean;
    eliminable: boolean;
};

export type Grupos = Record<string, { clave: string; etiqueta: string }[]>;

type Props = {
    rol: Rol | null;
    grupos: Grupos;
    onCerrar: () => void;
};

export function FormularioRol({ rol, grupos, onCerrar }: Props) {
    const { data, setData, submit, processing, errors } = useForm({
        nombre: rol?.nombre ?? '',
        permisos: rol?.permisos ?? [],
    });

    const marcar = (claves: string[], marcado: boolean) => {
        const otros = data.permisos.filter((clave) => !claves.includes(clave));

        setData('permisos', marcado ? [...otros, ...claves] : otros);
    };

    const guardar = () =>
        submit(rol ? update(rol.id) : store(), {
            preserveScroll: true,
            onSuccess: alGuardar(onCerrar),
        });

    const errorPermisos = Object.entries(errors).find(([campo]) =>
        campo.startsWith('permisos'),
    )?.[1];

    return (
        <Formulario
            onGuardar={guardar}
            procesando={processing}
            accion={rol ? 'Guardar cambios' : 'Crear rol'}
        >
            <Campo
                id="nombre"
                etiqueta="Nombre"
                error={errors.nombre}
                ayuda={
                    rol?.esBase
                        ? 'Este rol es del sistema y conserva su nombre.'
                        : undefined
                }
            >
                <Input
                    id="nombre"
                    value={data.nombre}
                    onChange={(e) => setData('nombre', e.target.value)}
                    placeholder="Por ejemplo, Almacenero"
                    maxLength={50}
                    readOnly={rol?.esBase}
                    required
                />
            </Campo>
            {Object.entries(grupos).map(([grupo, permisos]) => {
                const claves = permisos.map(({ clave }) => clave);
                const todos = claves.every((clave) =>
                    data.permisos.includes(clave),
                );

                return (
                    <section
                        key={grupo}
                        role="group"
                        aria-label={grupo}
                        className="overflow-hidden rounded-xl border"
                    >
                        <div className="flex items-center justify-between border-b bg-muted/40 py-1.5 pr-2 pl-4">
                            <h3 className="text-sm font-medium">{grupo}</h3>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => marcar(claves, !todos)}
                            >
                                {todos ? 'Quitar todos' : 'Marcar todos'}
                            </Button>
                        </div>
                        {permisos.map(({ clave, etiqueta }) => (
                            <Label
                                key={clave}
                                htmlFor={clave}
                                className="flex cursor-pointer items-center gap-3 px-4 py-3 font-normal transition-colors hover:bg-accent/50"
                            >
                                <Checkbox
                                    id={clave}
                                    checked={data.permisos.includes(clave)}
                                    onCheckedChange={(valor) =>
                                        marcar([clave], valor === true)
                                    }
                                />
                                {etiqueta}
                            </Label>
                        ))}
                    </section>
                );
            })}
            <InputError message={errorPermisos} />
        </Formulario>
    );
}

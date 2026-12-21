import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { Pagina } from '@/components/shared/pagina';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store, update } from '@/routes/roles';

type Props = {
    rol: {
        id: number;
        nombre: string;
        permisos: string[];
        esBase: boolean;
    } | null;
    grupos: Record<string, { clave: string; etiqueta: string }[]>;
};

export default function FormularioRol({ rol, grupos }: Props) {
    const { data, setData, submit, processing, errors } = useForm({
        nombre: rol?.nombre ?? '',
        permisos: rol?.permisos ?? [],
    });

    const alternar = (clave: string, marcado: boolean) =>
        setData(
            'permisos',
            marcado
                ? [...data.permisos, clave]
                : data.permisos.filter((permiso) => permiso !== clave),
        );

    const guardar = (evento: SubmitEvent) => {
        evento.preventDefault();
        submit(rol ? update(rol.id) : store());
    };

    const errorPermisos = Object.entries(errors).find(([campo]) =>
        campo.startsWith('permisos'),
    )?.[1];

    return (
        <Pagina titulo={rol ? `Editar rol ${rol.nombre}` : 'Nuevo rol'}>
            <form onSubmit={guardar} className="max-w-xl space-y-6">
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
                        maxLength={50}
                        readOnly={rol?.esBase}
                        required
                    />
                </Campo>
                {Object.entries(grupos).map(([grupo, permisos]) => (
                    <fieldset key={grupo} className="space-y-3">
                        <legend className="mb-3 font-medium">{grupo}</legend>
                        {permisos.map(({ clave, etiqueta }) => (
                            <div
                                key={clave}
                                className="flex items-center gap-3"
                            >
                                <Checkbox
                                    id={clave}
                                    checked={data.permisos.includes(clave)}
                                    onCheckedChange={(valor) =>
                                        alternar(clave, valor === true)
                                    }
                                />
                                <Label htmlFor={clave} className="font-normal">
                                    {etiqueta}
                                </Label>
                            </div>
                        ))}
                    </fieldset>
                ))}
                <InputError message={errorPermisos} />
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

FormularioRol.layout = {
    breadcrumbs: [{ title: 'Roles y permisos', href: index() }],
};

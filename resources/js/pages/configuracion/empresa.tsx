import { Head, useForm } from '@inertiajs/react';
import { Building2, ImagePlus, Store } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import {
    edit,
    logo as guardarLogo,
    update,
} from '@/routes/configuracion/empresa';

const campos = {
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

type Clave = keyof typeof campos;
type Empresa = Record<Clave, string | null>;

const claves = Object.keys(campos) as Clave[];
const opcionales: Clave[] = ['nombre_comercial', 'telefono', 'email'];
const anchos: Clave[] = ['razon_social', 'nombre_comercial', 'direccion'];

type FormularioEmpresaProps = { empresa: Empresa; onCerrar: () => void };

function FormularioEmpresa({ empresa, onCerrar }: FormularioEmpresaProps) {
    const { data, setData, submit, processing, errors } = useForm(
        Object.fromEntries(
            claves.map((clave) => [clave, empresa[clave] ?? '']),
        ) as Record<Clave, string>,
    );

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(update(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                {claves.map((clave) => (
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
                                    ? `${campos[clave]} (opcional)`
                                    : campos[clave]
                            }
                            error={errors[clave]}
                            ayuda={
                                clave === 'ubigeo'
                                    ? 'Código de 6 dígitos del distrito.'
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
                                value={data[clave]}
                                onChange={(e) => setData(clave, e.target.value)}
                                required={!opcionales.includes(clave)}
                            />
                        </Campo>
                    </div>
                ))}
            </div>
        </Formulario>
    );
}

function FormularioLogo({ onCerrar }: { onCerrar: () => void }) {
    const { data, setData, submit, processing, errors } = useForm<{
        logo: File | null;
    }>({ logo: null });

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.logo}
            accion="Subir logo"
            onGuardar={() =>
                submit(guardarLogo(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="logo"
                etiqueta="Imagen"
                error={errors.logo}
                ayuda="PNG o JPG de hasta 1 MB."
            >
                <Input
                    id="logo"
                    type="file"
                    accept="image/png,image/jpeg"
                    onChange={(e) =>
                        setData('logo', e.target.files?.[0] ?? null)
                    }
                    required
                />
            </Campo>
        </Formulario>
    );
}

type Props = { empresa: Empresa; logo: string | null };

export default function PaginaEmpresa({ empresa, logo }: Props) {
    const datos = useModal();
    const imagen = useModal();

    return (
        <>
            <Head title="Empresa" />
            <Seccion
                titulo="Datos de la empresa"
                descripcion="Aparecen en tus comprobantes. Deben coincidir con tu ficha RUC."
                acciones={
                    <Button onClick={() => datos.abrir()}>
                        {empresa.ruc ? 'Editar' : 'Completar datos'}
                    </Button>
                }
            >
                <Datos
                    filas={claves.map((clave) => [
                        campos[clave],
                        empresa[clave],
                    ])}
                />
            </Seccion>
            <Seccion
                titulo="Logo"
                descripcion="Se imprime en los tickets"
                acciones={
                    <Button variant="outline" onClick={() => imagen.abrir()}>
                        {logo ? 'Cambiar logo' : 'Subir logo'}
                    </Button>
                }
            >
                <div className="flex h-36 w-full max-w-xs items-center justify-center rounded-xl bg-white p-4">
                    {logo ? (
                        <img
                            src={logo}
                            alt="Logo de la empresa"
                            className="max-h-full max-w-full object-contain"
                        />
                    ) : (
                        <Store
                            className="size-10 text-muted-foreground/50"
                            aria-label="Sin logo"
                        />
                    )}
                </div>
            </Seccion>
            <Modal
                abierto={datos.abierto}
                onCerrar={datos.cerrar}
                icono={Building2}
                titulo="Datos de la empresa"
                descripcion="Escríbelos como figuran en tu ficha RUC"
            >
                <FormularioEmpresa empresa={empresa} onCerrar={datos.cerrar} />
            </Modal>
            <Modal
                abierto={imagen.abierto}
                onCerrar={imagen.cerrar}
                icono={ImagePlus}
                titulo="Logo"
                descripcion="Reemplaza al que tengas ahora"
            >
                <FormularioLogo onCerrar={imagen.cerrar} />
            </Modal>
        </>
    );
}

PaginaEmpresa.layout = {
    breadcrumbs: [{ title: 'Configuración', href: edit() }],
};

import { Head, router, useForm, usePage } from '@inertiajs/react';
import { AppWindow, ImagePlus, PanelLeft, Type, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Campo } from '@/components/shared/campo';
import { Confirmar } from '@/components/shared/confirmar';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { cn } from '@/lib/utils';
import {
    index,
    nombre as guardarNombre,
    quitar,
    subir,
} from '@/routes/configuracion/apariencia';

type Tipo = 'logo' | 'icono';

type Apariencia = {
    nombre: string;
    nombre_predeterminado: string;
    logo: string | null;
    icono: string | null;
};

const imagenes: Record<
    Tipo,
    {
        titulo: string;
        accept: string;
        ayuda: string;
        quitar: string;
    }
> = {
    logo: {
        titulo: 'Logo del menú',
        accept: 'image/png,image/jpeg,image/webp',
        ayuda: 'PNG, JPG o WEBP de hasta 1 MB. Mejor cuadrado: se muestra a 32 píxeles junto al nombre, y más grande en el ingreso.',
        quitar: 'Volverá el ícono original del sistema en el menú y en el ingreso.',
    },
    icono: {
        titulo: 'Ícono de la pestaña',
        accept: 'image/png,image/x-icon,image/vnd.microsoft.icon,.ico',
        ayuda: 'PNG o ICO de hasta 256 KB, cuadrado. Se ve a 16 píxeles: usa una figura simple, sin texto fino.',
        quitar: 'La pestaña del navegador volverá a mostrar el ícono original.',
    },
};

/** Muestra el archivo elegido antes de subirlo. */
function useVistaPrevia(archivo: File | null): string | null {
    const [url, setUrl] = useState<string | null>(null);

    useEffect(() => {
        if (!archivo) {
            setUrl(null);

            return;
        }

        const nueva = URL.createObjectURL(archivo);
        setUrl(nueva);

        return () => URL.revokeObjectURL(nueva);
    }, [archivo]);

    return url;
}

/** El logo tal como se ve en el menú lateral. */
function MuestraMenu({
    nombre,
    logo,
}: {
    nombre: string;
    logo: string | null;
}) {
    return (
        <div className="flex w-full max-w-xs items-center gap-2 rounded-xl bg-sidebar p-3 text-sidebar-foreground">
            {logo ? (
                <img
                    src={logo}
                    alt=""
                    className="aspect-square size-8 shrink-0 rounded-lg object-contain"
                />
            ) : (
                <div className="flex aspect-square size-8 shrink-0 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground">
                    <AppLogoIcon className="size-5" />
                </div>
            )}
            <span className="ml-1 truncate text-sm font-semibold">
                {nombre}
            </span>
        </div>
    );
}

/** El ícono tal como se ve en una pestaña del navegador. */
function MuestraPestana({
    nombre,
    icono,
}: {
    nombre: string;
    icono: string | null;
}) {
    return (
        <div className="w-full max-w-xs rounded-xl bg-muted p-2 pb-0">
            <div className="flex items-center gap-2 rounded-t-lg bg-background px-3 py-2">
                <img
                    src={icono ?? '/favicon.svg'}
                    alt=""
                    className="size-4 shrink-0 object-contain"
                />
                <span className="truncate text-xs">{nombre}</span>
                <X
                    className="ml-auto size-3 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
            </div>
        </div>
    );
}

function FormularioNombre({
    apariencia,
    onCerrar,
}: {
    apariencia: Apariencia;
    onCerrar: () => void;
}) {
    const personalizado =
        apariencia.nombre !== apariencia.nombre_predeterminado;
    const { data, setData, submit, processing, errors } = useForm({
        nombre: personalizado ? apariencia.nombre : '',
    });

    return (
        <Formulario
            procesando={processing}
            accion="Guardar nombre"
            onGuardar={() =>
                submit(guardarNombre(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="nombre"
                etiqueta="Nombre"
                error={errors.nombre}
                ayuda={`Déjalo vacío para usar «${apariencia.nombre_predeterminado}».`}
            >
                <Input
                    id="nombre"
                    value={data.nombre}
                    maxLength={40}
                    placeholder={apariencia.nombre_predeterminado}
                    onChange={(e) => setData('nombre', e.target.value)}
                    autoFocus
                />
            </Campo>
            <MuestraMenu
                nombre={data.nombre.trim() || apariencia.nombre_predeterminado}
                logo={apariencia.logo}
            />
        </Formulario>
    );
}

function FormularioImagen({
    tipo,
    nombre,
    onCerrar,
}: {
    tipo: Tipo;
    nombre: string;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm<{
        imagen: File | null;
    }>({ imagen: null });
    const vista = useVistaPrevia(data.imagen);

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.imagen}
            accion={tipo === 'logo' ? 'Subir logo' : 'Subir ícono'}
            onGuardar={() =>
                submit(subir(tipo), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo
                id="imagen"
                etiqueta="Imagen"
                error={errors.imagen}
                ayuda={imagenes[tipo].ayuda}
            >
                <Input
                    id="imagen"
                    type="file"
                    accept={imagenes[tipo].accept}
                    onChange={(e) =>
                        setData('imagen', e.target.files?.[0] ?? null)
                    }
                    required
                />
            </Campo>
            {vista && (
                <div className="space-y-2">
                    <p className="text-sm font-medium">Así se verá</p>
                    {tipo === 'logo' ? (
                        <MuestraMenu nombre={nombre} logo={vista} />
                    ) : (
                        <MuestraPestana nombre={nombre} icono={vista} />
                    )}
                </div>
            )}
        </Formulario>
    );
}

function SeccionImagen({
    tipo,
    actual,
    nombre,
    onSubir,
}: {
    tipo: Tipo;
    actual: string | null;
    nombre: string;
    onSubir: () => void;
}) {
    const { titulo } = imagenes[tipo];

    return (
        <Seccion
            titulo={titulo}
            descripcion={
                tipo === 'logo'
                    ? 'Aparece arriba del menú lateral y en la pantalla de ingreso'
                    : 'El ícono pequeño que muestra el navegador en la pestaña y en los favoritos'
            }
            acciones={
                <div className="flex flex-wrap gap-2">
                    {actual && (
                        <Confirmar
                            titulo={`¿Volver al ${tipo === 'logo' ? 'logo' : 'ícono'} original?`}
                            detalle={imagenes[tipo].quitar}
                            accion="Usar el original"
                            onConfirmar={() =>
                                router.delete(quitar(tipo), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            <Button variant="ghost">Usar el original</Button>
                        </Confirmar>
                    )}
                    <Button variant="outline" onClick={onSubir}>
                        <ImagePlus />
                        {actual ? 'Cambiar' : 'Subir imagen'}
                    </Button>
                </div>
            }
        >
            <div className="flex flex-col gap-4 panel p-5 sm:flex-row sm:items-center">
                <div
                    className={cn(
                        'flex shrink-0 items-center justify-center rounded-xl bg-white p-3',
                        tipo === 'logo' ? 'size-24' : 'size-16',
                    )}
                >
                    {actual ? (
                        <img
                            src={actual}
                            alt={`${titulo} actual`}
                            className="max-h-full max-w-full object-contain"
                        />
                    ) : tipo === 'logo' ? (
                        <div className="flex size-14 items-center justify-center rounded-xl bg-primary text-primary-foreground">
                            <AppLogoIcon
                                className="size-8"
                                aria-label="Logo original"
                            />
                        </div>
                    ) : (
                        <img
                            src="/favicon.svg"
                            alt="Ícono original"
                            className="size-8"
                        />
                    )}
                </div>
                <div className="min-w-0 flex-1 space-y-2">
                    <p className="text-sm text-muted-foreground">
                        {actual ? 'Personalizado' : 'Original del sistema'}
                    </p>
                    {tipo === 'logo' ? (
                        <MuestraMenu nombre={nombre} logo={actual} />
                    ) : (
                        <MuestraPestana nombre={nombre} icono={actual} />
                    )}
                </div>
            </div>
        </Seccion>
    );
}

export default function AparienciaPage({
    apariencia,
}: {
    apariencia: Apariencia;
}) {
    const { name } = usePage().props;
    const nombre = useModal();
    const imagen = useModal<Tipo>();
    const tipo = imagen.registro ?? 'logo';

    return (
        <>
            <Head title="Apariencia" />
            <Seccion
                titulo="Nombre del sistema"
                descripcion="Se muestra en el menú, en el ingreso y en la pestaña del navegador"
                acciones={
                    <Button variant="outline" onClick={() => nombre.abrir()}>
                        <Type />
                        Cambiar nombre
                    </Button>
                }
            >
                <Datos filas={[['Nombre', name]]} />
            </Seccion>
            <SeccionImagen
                tipo="logo"
                actual={apariencia.logo}
                nombre={name}
                onSubir={() => imagen.abrir('logo')}
            />
            <SeccionImagen
                tipo="icono"
                actual={apariencia.icono}
                nombre={name}
                onSubir={() => imagen.abrir('icono')}
            />
            <Modal
                abierto={nombre.abierto}
                onCerrar={nombre.cerrar}
                icono={Type}
                titulo="Nombre del sistema"
                descripcion="Hasta 40 caracteres"
            >
                <FormularioNombre
                    apariencia={apariencia}
                    onCerrar={nombre.cerrar}
                />
            </Modal>
            <Modal
                abierto={imagen.abierto}
                onCerrar={imagen.cerrar}
                icono={tipo === 'logo' ? PanelLeft : AppWindow}
                titulo={imagenes[tipo].titulo}
                descripcion="Reemplaza a la imagen actual"
            >
                <FormularioImagen
                    key={tipo}
                    tipo={tipo}
                    nombre={name}
                    onCerrar={imagen.cerrar}
                />
            </Modal>
        </>
    );
}

AparienciaPage.layout = {
    breadcrumbs: [{ title: 'Configuración', href: index() }],
};

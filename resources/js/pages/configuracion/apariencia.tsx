import { Head, router, useForm, usePage } from '@inertiajs/react';
import { AppWindow, ImagePlus, PanelLeft, RotateCcw, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { FormularioAjustes } from '@/components/ajustes/formulario-ajustes';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { Campo } from '@/components/shared/campo';
import { Confirmar } from '@/components/shared/confirmar';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { configuracion } from '@/routes';
import {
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

function NombreDelSistema({ apariencia }: { apariencia: Apariencia }) {
    const personalizado =
        apariencia.nombre !== apariencia.nombre_predeterminado;
    const formulario = useForm({
        nombre: personalizado ? apariencia.nombre : '',
    });
    const { data, setData, errors } = formulario;
    const nombre = data.nombre.trim() || apariencia.nombre_predeterminado;

    return (
        <Grupo
            titulo="Nombre del sistema"
            descripcion="Cómo se presenta el sistema a quienes lo usan."
        >
            <FormularioAjustes
                titulo="el nombre del sistema"
                formulario={formulario}
                ruta={guardarNombre()}
                predeterminados={{ nombre: '' }}
            >
                <Filas>
                    <Fila
                        etiqueta="Nombre"
                        descripcion={`Se muestra en el menú, en el ingreso y en la pestaña del navegador. Vacío, se usa «${apariencia.nombre_predeterminado}».`}
                        htmlFor="nombre"
                        error={errors.nombre}
                    >
                        <Input
                            id="nombre"
                            value={data.nombre}
                            maxLength={40}
                            placeholder={apariencia.nombre_predeterminado}
                            onChange={(e) => setData('nombre', e.target.value)}
                            className="sm:w-64"
                        />
                    </Fila>
                    <Fila
                        etiqueta="Vista previa"
                        descripcion="Así se verá con el logo y el ícono actuales."
                    >
                        <div className="flex w-full flex-col gap-2 sm:w-64">
                            <MuestraMenu
                                nombre={nombre}
                                logo={apariencia.logo}
                            />
                            <MuestraPestana
                                nombre={nombre}
                                icono={apariencia.icono}
                            />
                        </div>
                    </Fila>
                </Filas>
            </FormularioAjustes>
        </Grupo>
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

function FilaImagen({
    tipo,
    actual,
    onSubir,
}: {
    tipo: Tipo;
    actual: string | null;
    onSubir: () => void;
}) {
    const { titulo } = imagenes[tipo];

    return (
        <Fila
            etiqueta={titulo}
            descripcion={
                tipo === 'logo'
                    ? 'Arriba del menú lateral y en la pantalla de ingreso.'
                    : 'El ícono pequeño de la pestaña del navegador y de los favoritos.'
            }
        >
            <div className="flex w-full items-center gap-3 sm:w-auto">
                <div className="flex size-12 shrink-0 items-center justify-center rounded-lg bg-white p-1.5">
                    {actual ? (
                        <img
                            src={actual}
                            alt={`${titulo} actual`}
                            className="max-h-full max-w-full object-contain"
                        />
                    ) : tipo === 'logo' ? (
                        <span className="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground">
                            <AppLogoIcon
                                className="size-5"
                                aria-label="Logo original"
                            />
                        </span>
                    ) : (
                        <img
                            src="/favicon.svg"
                            alt="Ícono original"
                            className="size-6"
                        />
                    )}
                </div>
                <span className="mr-auto text-sm text-muted-foreground sm:mr-2">
                    {actual ? 'Personalizado' : 'Original'}
                </span>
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
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={`Usar el ${tipo === 'logo' ? 'logo' : 'ícono'} original`}
                            title="Usar el original"
                        >
                            <RotateCcw />
                        </Button>
                    </Confirmar>
                )}
                <Button variant="outline" onClick={onSubir}>
                    <ImagePlus />
                    {actual ? 'Cambiar' : 'Subir'}
                </Button>
            </div>
        </Fila>
    );
}

export default function AparienciaPage({
    apariencia,
}: {
    apariencia: Apariencia;
}) {
    const { name } = usePage().props;
    const imagen = useModal<Tipo>();
    const tipo = imagen.registro ?? 'logo';

    return (
        <>
            <Head title="Apariencia" />
            <NombreDelSistema key={apariencia.nombre} apariencia={apariencia} />
            <Grupo
                titulo="Imágenes"
                descripcion="Tu marca en el menú y en el navegador. Sin una propia, se usa la del sistema."
            >
                <Filas>
                    <FilaImagen
                        tipo="logo"
                        actual={apariencia.logo}
                        onSubir={() => imagen.abrir('logo')}
                    />
                    <FilaImagen
                        tipo="icono"
                        actual={apariencia.icono}
                        onSubir={() => imagen.abrir('icono')}
                    />
                </Filas>
            </Grupo>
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
    breadcrumbs: [{ title: 'Configuración', href: configuracion() }],
};

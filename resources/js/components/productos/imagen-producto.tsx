import { useForm } from '@inertiajs/react';
import { ImagePlus, Package, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { DragEvent } from 'react';
import InputError from '@/components/input-error';
import { Confirmar } from '@/components/shared/confirmar';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Button } from '@/components/ui/button';
import { useVistaPrevia } from '@/hooks/use-vista-previa';
import { cn } from '@/lib/utils';
import { quitar, subir } from '@/routes/productos/imagen';

/**
 * Foto de un producto en un cuadro de proporción fija. Sin foto, un fondo
 * suave con un ícono: la cuadrícula se ve pareja igual.
 */
export function ImagenProducto({
    src,
    nombre,
    className,
    icono = 'size-1/3',
}: {
    src: string | null;
    nombre: string;
    className?: string;
    /** Tamaño del ícono cuando no hay foto. */
    icono?: string;
}) {
    const [fallo, setFallo] = useState(false);

    return (
        <span
            className={cn(
                'relative flex aspect-square shrink-0 items-center justify-center overflow-hidden bg-muted',
                className,
            )}
        >
            {src && !fallo ? (
                <img
                    src={src}
                    alt={nombre}
                    loading="lazy"
                    decoding="async"
                    draggable={false}
                    onError={() => setFallo(true)}
                    className="size-full object-contain p-[8%] mix-blend-multiply dark:mix-blend-normal"
                />
            ) : (
                <Package
                    className={cn('text-muted-foreground/40', icono)}
                    strokeWidth={1.25}
                    aria-hidden="true"
                />
            )}
        </span>
    );
}

/** Sube o quita la foto. Se reduce en el servidor; aquí solo se elige. */
export function FormularioFoto({
    producto,
    onCerrar,
}: {
    producto: { id: number; nombre: string; imagen: string | null };
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm<{
        imagen: File | null;
    }>({ imagen: null });
    const vista = useVistaPrevia(data.imagen);
    const [encima, setEncima] = useState(false);

    const soltar = (evento: DragEvent) => {
        evento.preventDefault();
        setEncima(false);
        const archivo = evento.dataTransfer.files[0];

        if (archivo?.type.startsWith('image/')) {
            setData('imagen', archivo);
        }
    };

    return (
        <Formulario
            procesando={processing}
            incompleto={!data.imagen}
            accion="Guardar foto"
            onGuardar={() =>
                submit(subir(producto.id), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid gap-5 sm:grid-cols-[minmax(0,1fr)_11rem]">
                <label
                    htmlFor="imagen"
                    onDragOver={(evento) => {
                        evento.preventDefault();
                        setEncima(true);
                    }}
                    onDragLeave={() => setEncima(false)}
                    onDrop={soltar}
                    className={cn(
                        'flex min-h-44 cursor-pointer flex-col items-center justify-center gap-2 rounded-xl bg-muted p-6 text-center transition-colors hover:bg-accent has-focus-visible:foco',
                        encima && 'bg-primary/10',
                    )}
                >
                    <ImagePlus
                        className="size-8 text-primary"
                        strokeWidth={1.5}
                        aria-hidden="true"
                    />
                    <span className="text-sm font-medium">
                        {data.imagen
                            ? data.imagen.name
                            : 'Elige o arrastra una foto'}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        PNG, JPG o WEBP de hasta 4 MB. Mejor con fondo blanco o
                        transparente; se reduce sola para cargar rápido.
                    </span>
                    <input
                        id="imagen"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        className="sr-only"
                        onChange={(e) =>
                            setData('imagen', e.target.files?.[0] ?? null)
                        }
                    />
                </label>
                <div className="space-y-2">
                    <p className="text-sm font-medium">Así se verá</p>
                    <div className="overflow-hidden rounded-xl bg-card">
                        <ImagenProducto
                            src={vista ?? producto.imagen}
                            nombre={producto.nombre}
                            className="w-full"
                        />
                        <p className="line-clamp-2 p-3 text-sm font-medium">
                            {producto.nombre}
                        </p>
                    </div>
                </div>
            </div>
            <InputError message={errors.imagen} />
            {producto.imagen && !data.imagen && (
                <Confirmar
                    titulo="¿Quitar la foto?"
                    detalle={`${producto.nombre} se mostrará con el ícono genérico.`}
                    accion="Quitar foto"
                    onConfirmar={() =>
                        submit(quitar(producto.id), {
                            preserveScroll: true,
                            onSuccess: alGuardar(onCerrar),
                        })
                    }
                >
                    <Button type="button" variant="ghost" size="sm">
                        <Trash2 /> Quitar la foto actual
                    </Button>
                </Confirmar>
            )}
        </Formulario>
    );
}

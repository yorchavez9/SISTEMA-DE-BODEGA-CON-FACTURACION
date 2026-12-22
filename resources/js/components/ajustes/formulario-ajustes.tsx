import type { Page, UrlMethodPair } from '@inertiajs/core';
import type { InertiaFormProps } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import type { KeyboardEvent, ReactNode, SubmitEvent } from 'react';
import { useCambiosPendientes } from '@/components/ajustes/cambios-pendientes';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { FlashToast } from '@/types/ui';

type Datos = Record<string, unknown>;

type FormularioAjustesProps<T extends Datos> = {
    /** Cómo se llama lo que se edita, para avisar si se sale sin guardar. */
    titulo: string;
    formulario: InertiaFormProps<T>;
    ruta: UrlMethodPair;
    /** Los valores de fábrica: habilitan «Restablecer». */
    predeterminados?: T;
    /** Para pedir una confirmación antes de enviar. */
    antesDeGuardar?: (guardar: () => void) => void;
    accion?: string;
    children: ReactNode;
};

const iguales = (a: unknown, b: unknown) =>
    JSON.stringify(a) === JSON.stringify(b);

/**
 * Ajustes que se editan en la misma página. Mientras haya cambios sin
 * guardar, la barra de acciones queda a la vista y lo dice.
 */
export function FormularioAjustes<T extends Datos>({
    titulo,
    formulario,
    ruta,
    predeterminados,
    antesDeGuardar,
    accion = 'Guardar cambios',
    children,
}: FormularioAjustesProps<T>) {
    const { isDirty, processing } = formulario;
    useCambiosPendientes(isDirty, titulo);

    const enviar = () =>
        formulario.submit(ruta, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (pagina: Page) => {
                const aviso = pagina.flash?.toast as FlashToast | undefined;

                // Una regla de negocio puede rechazarlo: sigue pendiente.
                if (aviso?.type !== 'error') {
                    formulario.setDefaults();
                }
            },
        });

    const guardar = () => {
        if (!isDirty || processing) {
            return;
        }

        if (antesDeGuardar) {
            antesDeGuardar(enviar);
        } else {
            enviar();
        }
    };

    const restablecible =
        predeterminados !== undefined &&
        !iguales(formulario.data, predeterminados);

    return (
        <form
            onSubmit={(evento: SubmitEvent) => {
                evento.preventDefault();
                guardar();
            }}
            onKeyDown={(evento: KeyboardEvent<HTMLFormElement>) => {
                if (
                    (evento.ctrlKey || evento.metaKey) &&
                    evento.key.toLowerCase() === 's'
                ) {
                    evento.preventDefault();
                    evento.currentTarget.requestSubmit();
                }
            }}
            className="space-y-3"
        >
            {children}
            {/* Siempre presente, para que el lector de pantalla oiga el cambio. */}
            <p className="sr-only" aria-live="polite">
                {isDirty ? 'Tienes cambios sin guardar' : ''}
            </p>
            {isDirty ? (
                <div className="sticky bottom-3 z-20 flex animate-in flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-xl flotante px-4 py-3 duration-200 fade-in-0 slide-in-from-bottom-2">
                    <p
                        className="flex items-center gap-2 text-sm font-medium"
                        aria-hidden="true"
                    >
                        <span className="size-2 shrink-0 animate-pulse rounded-full bg-primary" />
                        Tienes cambios sin guardar
                    </p>
                    <div className="ml-auto flex gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={processing}
                            onClick={() => {
                                formulario.reset();
                                formulario.clearErrors();
                            }}
                        >
                            Descartar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {accion}
                        </Button>
                    </div>
                </div>
            ) : (
                restablecible && (
                    <div className="flex animate-in justify-end duration-200 fade-in-0">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-muted-foreground"
                            onClick={() =>
                                predeterminados &&
                                formulario.setData(predeterminados)
                            }
                        >
                            <RotateCcw />
                            Restablecer valores predeterminados
                        </Button>
                    </div>
                )
            )}
        </form>
    );
}

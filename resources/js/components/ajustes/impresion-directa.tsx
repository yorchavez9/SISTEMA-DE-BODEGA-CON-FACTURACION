import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Grupo } from '@/components/ajustes/grupo';
import { Segmentado } from '@/components/ajustes/segmentado';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';

const NAVEGADORES = {
    chrome: {
        nombre: 'Chrome',
        ruta: 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    },
    edge: {
        nombre: 'Edge',
        ruta: 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    },
} as const;

type Navegador = keyof typeof NAVEGADORES;

/**
 * El navegador no deja imprimir sin su ventana, salvo que se abra con
 * --kiosk-printing: entonces manda todo a la impresora predeterminada. Es una
 * opción del propio Chrome o Edge; no se instala nada.
 */
export function ImpresionDirecta() {
    const [navegador, setNavegador] = useState<Navegador>('chrome');
    const [copiado, copiar] = useClipboard();
    const destino = `"${NAVEGADORES[navegador].ruta}" --kiosk-printing --app=${window.location.origin}/vender`;

    return (
        <Grupo
            titulo="Imprimir sin preguntar"
            descripcion="En la computadora de la caja, el ticket sale directo a la impresora, sin la ventana de impresión."
        >
            <ol className="space-y-5 panel rounded-2xl p-5 text-sm">
                <Paso
                    numero={1}
                    titulo="Deja la impresora térmica como predeterminada"
                >
                    En Windows: Configuración, Bluetooth y dispositivos,
                    Impresoras y escáneres. Desactiva «Permitir que Windows
                    administre mi impresora predeterminada» y elige la térmica.
                </Paso>
                <Paso
                    numero={2}
                    titulo="Crea un acceso directo en el escritorio"
                >
                    <span className="block">
                        Clic derecho en el escritorio, Nuevo, Acceso directo, y
                        pega esto como ubicación:
                    </span>
                    <span className="mt-3 flex flex-wrap items-center gap-2">
                        <Segmentado
                            etiqueta="Navegador"
                            valor={navegador}
                            opciones={Object.entries(NAVEGADORES).map(
                                ([valor, { nombre }]) => ({
                                    valor,
                                    etiqueta: nombre,
                                }),
                            )}
                            onCambiar={(valor) =>
                                setNavegador(valor as Navegador)
                            }
                        />
                    </span>
                    <span className="mt-2 flex items-start gap-2">
                        <code className="min-w-0 flex-1 rounded-lg bg-muted px-3 py-2 font-mono text-xs break-all">
                            {destino}
                        </code>
                        <Button
                            type="button"
                            variant="secondary"
                            size="icon"
                            aria-label="Copiar la ubicación"
                            onClick={() => copiar(destino)}
                        >
                            {copiado === destino ? <Check /> : <Copy />}
                        </Button>
                    </span>
                </Paso>
                <Paso
                    numero={3}
                    titulo="Abre el sistema solo desde ese acceso directo"
                >
                    Antes, cierra todas las ventanas de{' '}
                    {NAVEGADORES[navegador].nombre}: si ya está abierto, no toma
                    la opción y vuelve a preguntar.
                </Paso>
                <Paso
                    numero={4}
                    titulo="Activa «Imprimir al terminar cada venta»"
                >
                    Arriba, en esta misma pantalla. Las demás computadoras
                    siguen mostrando la ventana de impresión.
                </Paso>
            </ol>
            <p className="text-sm text-muted-foreground">
                <span className="font-medium text-foreground">
                    Cajón de dinero:
                </span>{' '}
                se abre desde la impresora. En sus propiedades de Windows, busca
                la pestaña del fabricante («Cash drawer» o «Cajón») y elige
                abrirlo al imprimir.
            </p>
        </Grupo>
    );
}

function Paso({
    numero,
    titulo,
    children,
}: {
    numero: number;
    titulo: string;
    children: ReactNode;
}) {
    return (
        <li className="flex gap-3">
            <span
                className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/12 text-xs font-semibold text-primary-texto tabular-nums"
                aria-hidden="true"
            >
                {numero}
            </span>
            <span className="min-w-0 flex-1">
                <span className="block font-medium">{titulo}</span>
                <span className="mt-0.5 block text-muted-foreground">
                    {children}
                </span>
            </span>
        </li>
    );
}

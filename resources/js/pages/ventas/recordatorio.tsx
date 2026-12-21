import { router } from '@inertiajs/react';
import { Copy, MessageCircle, Printer } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { DialogClose } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatearDia, formatearSoles } from '@/lib/formato';
import { ErrorHttp, pedir } from '@/lib/http';
import { imprimir } from '@/lib/imprimir';
import { estado, recordar } from '@/routes/fiados';

export type DeudaRecordable = {
    nombre: string;
    fecha: string;
    saldo: string;
    vence_el: string | null;
    vencida: boolean;
};

export type DeudorRecordable = {
    id: number;
    nombre: string;
    telefono: string | null;
    celular: string | null;
    deuda: string;
    ventas: DeudaRecordable[];
};

const MAXIMO_DETALLE = 10;

/**
 * Llena la plantilla de Configuración con los datos del cliente;
 * la persona aún puede cambiar el resultado antes de enviarlo.
 */
export function mensajeDeuda(
    plantilla: string,
    cliente: DeudorRecordable,
    negocio: string,
): string {
    const vencido = cliente.ventas
        .filter(({ vencida }) => vencida)
        .reduce((suma, { saldo }) => suma + Math.round(Number(saldo) * 100), 0);
    const detalle = cliente.ventas.slice(0, MAXIMO_DETALLE).map((venta) => {
        const plazo = venta.vence_el
            ? ` (${venta.vencida ? 'venció' : 'vence'} el ${formatearDia(venta.vence_el)})`
            : '';

        // La fecha llega en hora de Lima: sus primeros 10 caracteres son el día.
        return `• ${venta.nombre} del ${formatearDia(venta.fecha.slice(0, 10))}: ${formatearSoles(venta.saldo)}${plazo}`;
    });
    const resto = cliente.ventas.length - MAXIMO_DETALLE;

    const valores: Record<string, string> = {
        '{cliente}': cliente.nombre,
        '{negocio}': negocio,
        '{deuda}': formatearSoles(cliente.deuda),
        '{vencido}':
            vencido > 0
                ? `, de los cuales ${formatearSoles(vencido / 100)} ya vencieron`
                : '',
        '{detalle}': [
            ...detalle,
            ...(resto > 0
                ? [`• y ${resto} ${resto === 1 ? 'compra' : 'compras'} más`]
                : []),
        ].join('\n'),
    };

    return plantilla.replace(
        /\{(cliente|negocio|deuda|vencido|detalle)\}/g,
        (marca) => valores[marca],
    );
}

/** Sin HTTPS el portapapeles moderno no existe: se usa el método clásico. */
async function copiar(
    texto: string,
    campo: HTMLTextAreaElement | null,
): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(texto);

        return true;
    } catch {
        campo?.select();

        return document.execCommand('copy');
    }
}

export function Recordatorio({
    cliente,
    negocio,
    plantilla,
}: {
    cliente: DeudorRecordable;
    negocio: string;
    plantilla: string;
}) {
    const [texto, setTexto] = useState(() =>
        mensajeDeuda(plantilla, cliente, negocio),
    );
    const campo = useRef<HTMLTextAreaElement>(null);

    const anotar = (canal: 'whatsapp' | 'copiado') =>
        pedir(recordar(cliente.id), { canal })
            .then(() => router.reload({ only: ['clientes'] }))
            .catch((fallo) =>
                toast.error(
                    fallo instanceof ErrorHttp
                        ? fallo.message
                        : 'No se pudo anotar el recordatorio.',
                ),
            );

    return (
        <div className="flex min-h-0 flex-col">
            <div className="min-h-0 space-y-4 overflow-y-auto p-6">
                <div className="space-y-2">
                    <Label htmlFor="mensaje">Mensaje</Label>
                    <Textarea
                        id="mensaje"
                        ref={campo}
                        value={texto}
                        onChange={(e) => setTexto(e.target.value)}
                        maxLength={2000}
                        className="max-h-80 min-h-48"
                    />
                </div>
                <p className="rounded-xl bg-muted/50 p-4 text-sm text-muted-foreground">
                    {cliente.celular
                        ? `Se abrirá WhatsApp con el mensaje listo para ${cliente.telefono}. Tú decides si lo envías.`
                        : cliente.telefono
                          ? `${cliente.telefono} no parece un celular: copia el mensaje y envíalo por donde prefieras.`
                          : 'Este cliente no tiene teléfono. Agrégalo en Clientes, o copia el mensaje y envíalo por donde prefieras.'}
                </p>
            </div>
            <div className="flex shrink-0 flex-wrap justify-end gap-2 border-t bg-muted/40 px-6 py-4">
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => imprimir(estado.url(cliente.id))}
                >
                    <Printer /> Estado de cuenta
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={async () => {
                        if (await copiar(texto, campo.current)) {
                            toast.success('Mensaje copiado.');
                            void anotar('copiado');
                        } else {
                            toast.error(
                                'No se pudo copiar. Selecciona el texto y cópialo.',
                            );
                        }
                    }}
                >
                    <Copy /> Copiar mensaje
                </Button>
                {cliente.celular && (
                    <DialogClose asChild>
                        <Button asChild>
                            <a
                                href={`https://wa.me/${cliente.celular}?text=${encodeURIComponent(texto)}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                onClick={() => void anotar('whatsapp')}
                            >
                                <MessageCircle /> Abrir WhatsApp
                            </a>
                        </Button>
                    </DialogClose>
                )}
            </div>
        </div>
    );
}

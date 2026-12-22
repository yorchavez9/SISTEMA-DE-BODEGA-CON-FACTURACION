import { Head, useForm, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import { FormularioAjustes } from '@/components/ajustes/formulario-ajustes';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { Numero } from '@/components/ajustes/numero';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { configuracion } from '@/routes';
import { update as guardarAvisos } from '@/routes/configuracion/avisos';
import { mensajeDeuda } from '@/pages/ventas/recordatorio';
import type { DeudorRecordable } from '@/pages/ventas/recordatorio';

type Avisos = {
    dias_fiado: number;
    dias_por_vencer: number;
    mensaje_cobro: string;
};

const MARCAS: [string, string][] = [
    ['{cliente}', 'El nombre del cliente'],
    ['{negocio}', 'El nombre de tu negocio'],
    ['{deuda}', 'Cuánto debe en total'],
    [
        '{vencido}',
        '«, de los cuales S/ … ya vencieron», solo si hay deuda vencida',
    ],
    ['{detalle}', 'Cada compra pendiente con su fecha y saldo'],
];

/** Un cliente de ejemplo para ver el mensaje como le llegará. */
const EJEMPLO: DeudorRecordable = {
    id: 0,
    nombre: 'María Quispe',
    telefono: null,
    celular: null,
    deuda: '68.50',
    ventas: [
        {
            nombre: 'Boleta B001-245',
            fecha: '2026-11-28',
            saldo: '43.50',
            vence_el: '2026-12-15',
            vencida: true,
        },
        {
            nombre: 'Boleta B001-302',
            fecha: '2026-12-10',
            saldo: '25.00',
            vence_el: '2027-01-09',
            vencida: false,
        },
    ],
};

type Formulario = {
    dias_fiado: string;
    dias_por_vencer: string;
    mensaje_cobro: string;
};

const comoFormulario = (avisos: Avisos): Formulario => ({
    dias_fiado: String(avisos.dias_fiado),
    dias_por_vencer: String(avisos.dias_por_vencer),
    mensaje_cobro: avisos.mensaje_cobro,
});

type Props = { avisos: Avisos; predeterminados: Avisos };

export default function Fiados({ avisos, predeterminados }: Props) {
    const { name } = usePage().props;
    const formulario = useForm<Formulario>(comoFormulario(avisos));
    const { data, setData, errors } = formulario;
    const texto = useRef<HTMLTextAreaElement>(null);

    /** Pone la marca donde está el cursor, como si se hubiera escrito. */
    const insertar = (marca: string) => {
        const campo = texto.current;
        const inicio = campo?.selectionStart ?? data.mensaje_cobro.length;
        const fin = campo?.selectionEnd ?? inicio;
        setData(
            'mensaje_cobro',
            data.mensaje_cobro.slice(0, inicio) +
                marca +
                data.mensaje_cobro.slice(fin),
        );
        requestAnimationFrame(() => {
            campo?.focus();
            campo?.setSelectionRange(
                inicio + marca.length,
                inicio + marca.length,
            );
        });
    };

    return (
        <>
            <Head title="Fiados y vencimientos" />
            <FormularioAjustes
                titulo="Fiados y vencimientos"
                formulario={formulario}
                ruta={guardarAvisos()}
                predeterminados={comoFormulario(predeterminados)}
            >
                <div className="space-y-10">
                    <Grupo
                        titulo="Plazos"
                        descripcion="Lo que el sistema propone y cuándo te avisa."
                    >
                        <Filas>
                            <Fila
                                etiqueta="Plazo para pagar un fiado"
                                descripcion="El vencimiento que se propone al fiar en el punto de venta. Se puede cambiar en cada venta."
                                htmlFor="dias_fiado"
                                error={errors.dias_fiado}
                            >
                                <Numero
                                    id="dias_fiado"
                                    valor={data.dias_fiado}
                                    onCambiar={(valor) =>
                                        setData('dias_fiado', valor)
                                    }
                                    unidad="días"
                                    min={1}
                                    max={365}
                                />
                            </Fila>
                            <Fila
                                etiqueta="Avisar productos por vencer"
                                descripcion="Cuántos días antes de su fecha un lote aparece como «por vencer» en Vencimientos y en las alertas."
                                htmlFor="dias_por_vencer"
                                error={errors.dias_por_vencer}
                            >
                                <Numero
                                    id="dias_por_vencer"
                                    valor={data.dias_por_vencer}
                                    onCambiar={(valor) =>
                                        setData('dias_por_vencer', valor)
                                    }
                                    unidad="días"
                                    min={1}
                                    max={365}
                                />
                            </Fila>
                        </Filas>
                    </Grupo>
                    <Grupo
                        titulo="Mensaje para cobrar"
                        descripcion="El recordatorio que envías por WhatsApp a quien te debe. Antes de enviarlo aún se puede cambiar."
                    >
                        <div className="grid gap-4 lg:grid-cols-2">
                            <div className="space-y-3 panel p-4 sm:p-5">
                                <Label htmlFor="mensaje_cobro">Plantilla</Label>
                                <Textarea
                                    ref={texto}
                                    id="mensaje_cobro"
                                    value={data.mensaje_cobro}
                                    onChange={(e) =>
                                        setData('mensaje_cobro', e.target.value)
                                    }
                                    maxLength={1000}
                                    className="max-h-80 min-h-56 bg-background"
                                    aria-describedby="marcas-cobro"
                                    required
                                />
                                <InputError message={errors.mensaje_cobro} />
                                <div id="marcas-cobro" className="space-y-2">
                                    <p className="text-xs text-muted-foreground">
                                        Pulsa una marca para insertarla. Se
                                        reemplaza con los datos de cada cliente;{' '}
                                        {'{deuda}'} es obligatoria.
                                    </p>
                                    <div className="flex flex-wrap gap-1.5">
                                        {MARCAS.map(([marca, significado]) => (
                                            <Tooltip key={marca}>
                                                <TooltipTrigger asChild>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            insertar(marca)
                                                        }
                                                        className="rounded-md bg-primary/10 px-2 py-1 font-mono text-xs text-primary-texto transition-colors hover:bg-primary/18 focus-visible:foco"
                                                        aria-label={`Insertar ${marca}: ${significado}`}
                                                    >
                                                        {marca}
                                                    </button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    {significado}
                                                </TooltipContent>
                                            </Tooltip>
                                        ))}
                                    </div>
                                </div>
                            </div>
                            <figure className="space-y-3 rounded-xl bg-muted/50 p-4 sm:p-5">
                                <figcaption className="text-sm font-medium">
                                    Así lo recibiría un cliente
                                </figcaption>
                                <p className="max-w-prose rounded-xl rounded-tl-sm bg-background p-4 text-sm leading-relaxed break-words whitespace-pre-line">
                                    {mensajeDeuda(
                                        data.mensaje_cobro,
                                        EJEMPLO,
                                        name,
                                    ) || (
                                        <span className="text-muted-foreground">
                                            Escribe la plantilla para ver el
                                            mensaje.
                                        </span>
                                    )}
                                </p>
                            </figure>
                        </div>
                    </Grupo>
                </div>
            </FormularioAjustes>
        </>
    );
}

Fiados.layout = {
    breadcrumbs: [{ title: 'Configuración', href: configuracion() }],
};

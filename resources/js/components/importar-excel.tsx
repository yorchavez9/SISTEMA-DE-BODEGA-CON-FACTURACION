import { useForm, usePage } from '@inertiajs/react';
import {
    Download,
    FileCheck2,
    FileSpreadsheet,
    TriangleAlert,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { ErrorHttp, pedir } from '@/lib/http';
import clientes from '@/routes/clientes/importar';
import productos from '@/routes/productos/importar';

type Mensaje = { fila: number; mensaje: string };

type Revision = {
    cantidad: number;
    resumen: { titulo: string; valor: string }[];
    errores: Mensaje[];
    total_errores: number;
    avisos: Mensaje[];
    total_avisos: number;
};

const TIPOS = {
    productos: {
        rutas: productos,
        ayuda: 'Solo crea productos nuevos. Las cajas o paquetes, y el impuesto a las bolsas, se agregan después en cada producto.',
    },
    clientes: {
        rutas: clientes,
        ayuda: 'La deuda se cobra desde Fiados. No entra a la caja ni cuenta como venta de hoy.',
    },
};

/** Al elegir el archivo se revisa entero; solo se puede cargar si no tiene errores. */
export function ImportarExcel({
    tipo,
    onCerrar,
}: {
    tipo: keyof typeof TIPOS;
    onCerrar: () => void;
}) {
    const { rutas, ayuda } = TIPOS[tipo];
    const acceso = usePage().props.acceso_sucursales;
    const sucursal = acceso?.activa ?? 0;
    const nombreSucursal = acceso?.disponibles.find(
        ({ id }) => id === sucursal,
    )?.nombre;
    const entrada = useRef<HTMLInputElement>(null);
    const [revision, setRevision] = useState<Revision | null>(null);
    const [revisando, setRevisando] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const form = useForm<{ archivo: File | null; sucursal_id: number }>({
        archivo: null,
        sucursal_id: sucursal,
    });
    const listo = revision !== null && revision.total_errores === 0;

    const elegir = async (elegido: File) => {
        setRevision(null);
        setError(null);
        setRevisando(true);

        try {
            // Se copia a memoria: si después lo guardan en Excel, se carga lo mismo que se revisó.
            const archivo = new File(
                [await elegido.arrayBuffer()],
                elegido.name,
                { type: elegido.type },
            );
            form.setData('archivo', archivo);
            const datos = new FormData();
            datos.append('archivo', archivo);
            datos.append('sucursal_id', String(sucursal));
            setRevision(await pedir<Revision>(rutas.revisar(), datos));
        } catch (fallo) {
            setError(
                fallo instanceof ErrorHttp
                    ? fallo.message
                    : 'No se pudo abrir el archivo. Ciérralo en Excel y vuelve a elegirlo.',
            );
        } finally {
            setRevisando(false);
        }
    };

    const problema = error ?? Object.values(form.errors)[0];

    return (
        <Formulario
            procesando={form.processing}
            incompleto={!listo}
            accion={
                form.processing
                    ? 'Cargando…'
                    : listo
                      ? `Cargar ${revision.cantidad} ${tipo}`
                      : 'Cargar'
            }
            onGuardar={() =>
                form.submit(rutas.cargar(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <ol className="space-y-4">
                <li className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4">
                    <div className="min-w-0 flex-1 basis-64">
                        <p className="font-medium">1. Llena la plantilla</p>
                        <p className="text-sm text-muted-foreground">
                            La segunda hoja explica cada columna. Hasta 1000
                            filas por archivo. {ayuda}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <a href={rutas.plantilla.url()} download>
                            <Download /> Descargar plantilla
                        </a>
                    </Button>
                </li>
                <li className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4">
                    <div className="min-w-0 flex-1 basis-64">
                        <p className="font-medium">2. Elige tu archivo</p>
                        <p className="truncate text-sm text-muted-foreground">
                            {form.data.archivo?.name ??
                                'Primero se revisa. Todavía no se guarda nada.'}
                        </p>
                    </div>
                    <input
                        ref={entrada}
                        type="file"
                        accept=".xlsx"
                        className="hidden"
                        aria-label="Archivo de Excel"
                        onChange={(e) => {
                            const elegido = e.target.files?.[0];

                            if (elegido) {
                                void elegir(elegido);
                            }

                            // Permite volver a elegir el mismo archivo ya corregido.
                            e.target.value = '';
                        }}
                    />
                    <Button
                        type="button"
                        variant={listo ? 'outline' : 'default'}
                        disabled={revisando || form.processing}
                        onClick={() => entrada.current?.click()}
                    >
                        {revisando ? <Spinner /> : <FileSpreadsheet />}
                        {revisando
                            ? 'Revisando…'
                            : form.data.archivo
                              ? 'Elegir otra vez'
                              : 'Elegir archivo'}
                    </Button>
                </li>
            </ol>

            {problema && (
                <Alert variant="destructive">
                    <TriangleAlert />
                    <AlertTitle>No se pudo continuar</AlertTitle>
                    <AlertDescription>{problema}</AlertDescription>
                </Alert>
            )}

            {revision && !listo && (
                <Mensajes
                    titulo={`${revision.total_errores} ${revision.total_errores === 1 ? 'error' : 'errores'} por corregir`}
                    detalle="No se guardó nada. Corrige estas filas en Excel, guarda y elige el archivo otra vez."
                    mensajes={revision.errores}
                    total={revision.total_errores}
                    grave
                />
            )}

            {listo && (
                <section
                    className="space-y-4 rounded-xl border bg-muted/40 p-4"
                    aria-live="polite"
                >
                    <p className="flex items-center gap-2 font-medium">
                        <FileCheck2
                            className="size-5 text-primary"
                            aria-hidden="true"
                        />
                        El archivo está listo para cargar
                    </p>
                    <dl className="grid gap-4 sm:grid-cols-3">
                        {revision.resumen.map(({ titulo, valor }) => (
                            <div key={titulo}>
                                <dt className="text-sm text-muted-foreground">
                                    {titulo}
                                </dt>
                                <dd className="text-xl font-semibold tabular-nums">
                                    {valor}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <p className="text-sm text-muted-foreground">
                        Se registrará en la sucursal {nombreSucursal}. Si son
                        muchas filas puede tardar medio minuto: no cierres la
                        página.
                    </p>
                </section>
            )}

            {revision && revision.total_avisos > 0 && (
                <Mensajes
                    titulo={`${revision.total_avisos} ${revision.total_avisos === 1 ? 'aviso' : 'avisos'} para revisar`}
                    detalle="No impiden cargar el archivo."
                    mensajes={revision.avisos}
                    total={revision.total_avisos}
                />
            )}
        </Formulario>
    );
}

function Mensajes({
    titulo,
    detalle,
    mensajes,
    total,
    grave = false,
}: {
    titulo: string;
    detalle: string;
    mensajes: Mensaje[];
    total: number;
    grave?: boolean;
}) {
    return (
        <Alert variant={grave ? 'destructive' : 'default'}>
            <TriangleAlert />
            <AlertTitle>{titulo}</AlertTitle>
            <AlertDescription>
                <p>{detalle}</p>
                <ul
                    className="mt-2 max-h-56 w-full space-y-1 overflow-y-auto"
                    tabIndex={0}
                    aria-label={titulo}
                >
                    {mensajes.map(({ fila, mensaje }, indice) => (
                        <li key={indice}>
                            <strong className="tabular-nums">
                                Fila {fila}:
                            </strong>{' '}
                            {mensaje}
                        </li>
                    ))}
                </ul>
                {total > mensajes.length && (
                    <p className="mt-2">
                        Se muestran los primeros {mensajes.length}.
                    </p>
                )}
            </AlertDescription>
        </Alert>
    );
}

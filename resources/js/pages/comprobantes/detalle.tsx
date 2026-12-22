import { router, useForm } from '@inertiajs/react';
import { Download, Info, RefreshCw, Send, TriangleAlert } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import {
    EstadoComprobante,
    type TonoEstado,
} from '@/components/shared/estado-comprobante';
import { alGuardar, Formulario } from '@/components/shared/modal';
import { Datos } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatearFecha, formatearSoles } from '@/lib/formato';
import { archivo, consultar, enviar, reintentar } from '@/routes/comprobantes';

const SIN_DOCUMENTO = '0';
const RUC = '6';

export type Comprobante = {
    id: number;
    venta_id: number;
    nombre: string;
    entorno: string;
    fecha: string;
    cliente: {
        tipo_doc: string;
        num_doc: string;
        razon_social: string;
        direccion?: string;
    };
    total: string;
    total_api: string | null;
    total_distinto: boolean;
    estado: string;
    estado_nombre: string;
    tono: TonoEstado;
    observaciones: string[];
    codigo_sunat: string | null;
    mensaje: string | null;
    modo_envio: string | null;
    resumen: string | null;
    afectado: string | null;
    con_ruc: boolean;
    acciones: {
        corregir: boolean;
        enviar: boolean;
        consultar: boolean;
        pdf: boolean;
        xml: boolean;
        cdr: boolean;
    };
    eventos: {
        id: number;
        estado: string;
        mensaje: string | null;
        usuario: string | null;
        fecha: string;
    }[];
};

export function DetalleComprobante({
    comprobante,
    onCorregir,
}: {
    comprobante: Comprobante;
    onCorregir: () => void;
}) {
    const { acciones, cliente } = comprobante;
    const pedir = (ruta: { url: string; method: 'post' }) =>
        router.visit(ruta, { preserveScroll: true, preserveState: true });
    const opcional = (
        etiqueta: string,
        valor: string | null,
    ): [string, string][] => (valor ? [[etiqueta, valor]] : []);

    return (
        <div className="space-y-5 overflow-y-auto p-6">
            {comprobante.mensaje && (
                <Alert variant={acciones.corregir ? 'destructive' : 'default'}>
                    {acciones.corregir ? <TriangleAlert /> : <Info />}
                    <AlertDescription>{comprobante.mensaje}</AlertDescription>
                </Alert>
            )}
            {comprobante.observaciones.length > 0 && (
                <Alert>
                    <Info />
                    <AlertDescription>
                        <p className="font-medium text-foreground">
                            Observaciones de SUNAT
                        </p>
                        <ul className="list-disc pl-4">
                            {comprobante.observaciones.map((nota) => (
                                <li key={nota}>{nota}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
            {comprobante.total_distinto && (
                <Alert variant="destructive">
                    <TriangleAlert />
                    <AlertDescription>
                        La API calculó{' '}
                        {formatearSoles(comprobante.total_api ?? 0)} y la venta
                        es de {formatearSoles(comprobante.total)}. Revísalo con
                        tu contador.
                    </AlertDescription>
                </Alert>
            )}
            <Datos
                filas={[
                    [
                        'Estado',
                        <EstadoComprobante
                            key="estado"
                            estado={comprobante.estado}
                            nombre={comprobante.estado_nombre}
                            tono={comprobante.tono}
                        />,
                    ],
                    ['Total', formatearSoles(comprobante.total)],
                    ['Fecha', formatearFecha(comprobante.fecha)],
                    ['Cliente', cliente.razon_social],
                    [
                        'Documento',
                        cliente.tipo_doc === SIN_DOCUMENTO
                            ? 'Sin documento'
                            : cliente.num_doc,
                    ],
                    ['Venta', `N.º ${comprobante.venta_id}`],
                    ['Entorno', comprobante.entorno],
                    ...opcional('Envío', comprobante.modo_envio),
                    ...opcional('Resumen', comprobante.resumen),
                    ...opcional('Modifica a', comprobante.afectado),
                    ...opcional('Código de SUNAT', comprobante.codigo_sunat),
                ]}
            />
            <div className="flex flex-wrap gap-2">
                {acciones.corregir && (
                    <Button onClick={onCorregir}>
                        <RefreshCw /> Corregir y reintentar
                    </Button>
                )}
                {acciones.enviar && (
                    <Button onClick={() => pedir(enviar(comprobante.id))}>
                        <Send /> Enviar ahora
                    </Button>
                )}
                {acciones.consultar && (
                    <Button
                        variant="outline"
                        onClick={() => pedir(consultar(comprobante.id))}
                    >
                        <RefreshCw /> Consultar ahora
                    </Button>
                )}
                {(['pdf', 'xml', 'cdr'] as const)
                    .filter((tipo) => acciones[tipo])
                    .map((tipo) => (
                        <Button key={tipo} variant="outline" asChild>
                            <a
                                href={archivo.url([comprobante.id, tipo])}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Download /> {tipo.toUpperCase()}
                            </a>
                        </Button>
                    ))}
            </div>
            <section aria-label="Historia">
                <h3 className="mb-3 font-medium">Historia</h3>
                <ol className="space-y-4 border-l pl-5">
                    {comprobante.eventos.map((evento, indice) => (
                        <li key={evento.id} className="relative">
                            <span
                                aria-hidden
                                className={`absolute top-1.5 -left-[1.6rem] size-2.5 rounded-full ${
                                    indice === comprobante.eventos.length - 1
                                        ? 'bg-primary'
                                        : 'bg-border'
                                }`}
                            />
                            <p className="font-medium">{evento.estado}</p>
                            {evento.mensaje && (
                                <p className="text-sm">{evento.mensaje}</p>
                            )}
                            <p className="text-sm text-muted-foreground">
                                {formatearFecha(evento.fecha)}
                                {evento.usuario && ` · ${evento.usuario}`}
                            </p>
                        </li>
                    ))}
                </ol>
            </section>
        </div>
    );
}

/** Cambia los datos del cliente solo en este comprobante, sin tocar su ficha. */
export function FormularioCorreccion({
    comprobante,
    tiposDoc,
    onCerrar,
}: {
    comprobante: Comprobante;
    tiposDoc: Opcion[];
    onCerrar: () => void;
}) {
    const { cliente, con_ruc } = comprobante;
    const anonimo = cliente.tipo_doc === SIN_DOCUMENTO;
    const { data, setData, submit, processing, errors } = useForm({
        tipo_doc: cliente.tipo_doc,
        num_doc: anonimo ? '' : cliente.num_doc,
        razon_social: anonimo ? '' : cliente.razon_social,
        direccion: cliente.direccion ?? '',
    });
    const conDocumento = data.tipo_doc !== SIN_DOCUMENTO;

    return (
        <Formulario
            procesando={processing}
            accion="Reintentar"
            onGuardar={() =>
                submit(reintentar(comprobante.id), {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            {comprobante.mensaje && (
                <Alert variant="destructive">
                    <TriangleAlert />
                    <AlertDescription>{comprobante.mensaje}</AlertDescription>
                </Alert>
            )}
            <p className="text-sm text-muted-foreground">
                Conserva su número. Si el problema no es del cliente, reintenta
                sin cambiar nada.
            </p>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Seleccion
                    id="tipo_doc"
                    etiqueta="Tipo de documento"
                    valor={data.tipo_doc}
                    opciones={
                        con_ruc
                            ? tiposDoc.filter(({ valor }) => valor === RUC)
                            : [
                                  {
                                      valor: SIN_DOCUMENTO,
                                      etiqueta: 'Sin documento',
                                  },
                                  ...tiposDoc,
                              ]
                    }
                    onCambiar={(valor) => setData('tipo_doc', valor)}
                    error={errors.tipo_doc}
                />
                {conDocumento && (
                    <Campo
                        id="num_doc"
                        etiqueta="Número"
                        error={errors.num_doc}
                    >
                        <Input
                            id="num_doc"
                            value={data.num_doc}
                            onChange={(e) => setData('num_doc', e.target.value)}
                            maxLength={15}
                            autoComplete="off"
                            required
                        />
                    </Campo>
                )}
            </div>
            {conDocumento && (
                <>
                    <Campo
                        id="razon_social"
                        etiqueta="Nombre o razón social"
                        error={errors.razon_social}
                    >
                        <Input
                            id="razon_social"
                            value={data.razon_social}
                            onChange={(e) =>
                                setData('razon_social', e.target.value)
                            }
                            maxLength={200}
                            required
                        />
                    </Campo>
                    <Campo
                        id="direccion"
                        etiqueta="Dirección (opcional)"
                        error={errors.direccion}
                    >
                        <Input
                            id="direccion"
                            value={data.direccion}
                            onChange={(e) =>
                                setData('direccion', e.target.value)
                            }
                            maxLength={255}
                        />
                    </Campo>
                </>
            )}
        </Formulario>
    );
}

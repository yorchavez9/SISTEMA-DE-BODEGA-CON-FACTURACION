import { router, useForm } from '@inertiajs/react';
import {
    CloudDownload,
    CloudUpload,
    FileText,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { Campo } from '@/components/shared/campo';
import { Interruptor } from '@/components/shared/interruptor';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Filtro } from '@/components/shared/filtros';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Grupo } from '@/components/ajustes/grupo';
import { Seleccion } from '@/components/shared/seleccion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useModal } from '@/hooks/use-modal';
import { importar, sincronizar } from '@/routes/configuracion/series';
import { destroy, store, update } from '@/routes/configuracion/series';
import type { OpcionesEmpresa, Serie, SucursalDeEmpresa } from './tipos';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type FormularioProps = {
    empresa: number;
    serie: Serie | null;
    sucursales: SucursalDeEmpresa[];
    opciones: OpcionesEmpresa;
    entorno: string;
    onCerrar: () => void;
};

function FormularioSerie({
    empresa,
    serie,
    sucursales,
    opciones,
    entorno,
    onCerrar,
}: FormularioProps) {
    const lista = sucursales
        .filter(
            (sucursal) => sucursal.activa || sucursal.id === serie?.sucursal_id,
        )
        .map(({ id, nombre, cod_local }) => ({
            valor: String(id),
            etiqueta: `${nombre} (${cod_local})`,
        }));
    // Con comprobantes emitidos solo se puede activar o desactivar.
    const usada = serie?.usada ?? false;
    const { data, setData, submit, processing, errors } = useForm({
        sucursal_id: String(
            serie?.sucursal_id ?? (lista.length === 1 ? lista[0].valor : ''),
        ),
        tipo_comprobante: serie?.tipo_comprobante ?? '',
        serie: serie?.serie ?? '',
        ultimo_correlativo: String(serie?.ultimo_correlativo ?? 0),
        entorno: serie?.entorno ?? entorno,
        activa: serie?.activa ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            accion={serie ? 'Guardar cambios' : 'Crear serie'}
            onGuardar={() =>
                submit(serie ? update(serie.id) : store(empresa), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Seleccion
                    id="sucursal_id"
                    etiqueta="Sucursal"
                    valor={data.sucursal_id}
                    opciones={lista}
                    onCambiar={(valor) => setData('sucursal_id', valor)}
                    error={errors.sucursal_id}
                    disabled={usada}
                />
                <Seleccion
                    id="entorno"
                    etiqueta="Entorno"
                    valor={data.entorno}
                    opciones={opciones.entornos}
                    onCambiar={(valor) => setData('entorno', valor)}
                    error={errors.entorno}
                    disabled={usada}
                />
                <Seleccion
                    id="tipo_comprobante"
                    etiqueta="Comprobante"
                    valor={data.tipo_comprobante}
                    opciones={opciones.tipos}
                    onCambiar={(valor) => setData('tipo_comprobante', valor)}
                    error={errors.tipo_comprobante}
                    disabled={usada}
                />
                <Campo
                    id="serie"
                    etiqueta="Serie"
                    error={errors.serie}
                    ayuda="F001 factura, B001 boleta, notas FC01 o BC01, guías T001."
                >
                    <Input
                        id="serie"
                        value={data.serie}
                        onChange={(e) =>
                            setData('serie', e.target.value.toUpperCase())
                        }
                        maxLength={4}
                        autoComplete="off"
                        disabled={usada}
                        required
                    />
                </Campo>
            </div>
            <Campo
                id="ultimo_correlativo"
                etiqueta="Último número usado"
                error={errors.ultimo_correlativo}
                ayuda={
                    usada
                        ? 'Ya tiene comprobantes: solo puedes activarla o desactivarla.'
                        : 'Deja 0 si la serie es nueva. Si ya la usaste en otro sistema, escribe el último número emitido.'
                }
            >
                <Input
                    id="ultimo_correlativo"
                    type="number"
                    min={0}
                    max={99999999}
                    disabled={usada}
                    value={data.ultimo_correlativo}
                    onChange={(e) =>
                        setData('ultimo_correlativo', e.target.value)
                    }
                    required
                />
            </Campo>
            <Interruptor
                id="activa"
                etiqueta="Serie activa"
                ayuda="Apagada, no se usa en ventas nuevas. Si la API ya la conoce, también se apaga allí."
                activo={data.activa}
                onCambiar={(valor) => setData('activa', valor)}
            />
        </Formulario>
    );
}

function EstadoSerie({ serie }: { serie: Serie }) {
    if (!serie.activa) {
        return <Badge variant="secondary">Inactiva</Badge>;
    }

    return serie.sincronizada ? (
        <Badge>Lista</Badge>
    ) : (
        <Badge variant="outline">Falta enviar a la API</Badge>
    );
}

type Props = {
    empresa: number;
    series: Serie[];
    sucursales: SucursalDeEmpresa[];
    opciones: OpcionesEmpresa;
    /** El entorno de su conexión, o beta si aún no tiene. */
    entorno: string;
    conectada: boolean;
};

export function PestanaSeries({
    empresa,
    series,
    sucursales,
    opciones,
    entorno,
    conectada,
}: Props) {
    const modal = useModal<Serie>();
    const [filtro, setFiltro] = useState(entorno);
    const [enviando, setEnviando] = useState(false);
    const [trayendo, setTrayendo] = useState(false);
    const visibles = series.filter(
        (serie) => filtro === 'todos' || serie.entorno === filtro,
    );
    const pendientes = series.filter(
        (serie) =>
            serie.activa && !serie.sincronizada && serie.entorno === entorno,
    ).length;

    const columnas: Columna<Serie>[] = [
        {
            clave: 'serie',
            valor: (fila) => fila.serie,
            titulo: 'Serie',
            celda: (fila) => <span className="font-medium">{fila.serie}</span>,
        },
        {
            clave: 'tipo',
            valor: (fila) => fila.tipo,
            titulo: 'Comprobante',
            celda: (fila) => fila.tipo,
        },
        {
            clave: 'sucursal',
            valor: (fila) => fila.sucursal,
            titulo: 'Sucursal',
            celda: (fila) => fila.sucursal,
            secundaria: true,
        },
        {
            clave: 'entorno',
            titulo: 'Entorno',
            celda: (fila) => fila.entorno_nombre,
            secundaria: true,
        },
        {
            clave: 'correlativo',
            valor: (fila) => fila.ultimo_correlativo,
            titulo: 'Último número',
            celda: (fila) => fila.ultimo_correlativo,
            numerica: true,
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => <EstadoSerie serie={fila} />,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <AccionesFila>
                    <AccionFila
                        etiqueta="Editar"
                        icono={Pencil}
                        onClick={() => modal.abrir(fila)}
                        aria-label={`Editar la serie ${fila.serie}`}
                    />
                    {!fila.usada && (
                        <Confirmar
                            titulo={`¿Eliminar la serie ${fila.serie}?`}
                            detalle={
                                fila.sincronizada
                                    ? 'Aún no tiene comprobantes. En la API quedará desactivada: su número no se podrá reutilizar allí con otro local.'
                                    : 'Aún no tiene comprobantes, así que se puede eliminar.'
                            }
                            accion="Eliminar serie"
                            onConfirmar={() =>
                                router.delete(destroy(fila.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            <AccionFila
                                etiqueta="Eliminar"
                                icono={Trash2}
                                tono="peligro"
                                aria-label={`Eliminar la serie ${fila.serie}`}
                            />
                        </Confirmar>
                    )}
                </AccionesFila>
            ),
        },
    ];

    return (
        <Grupo
            titulo="Series"
            descripcion="La numeración de los comprobantes de cada sucursal. No las uses en otro sistema."
            acciones={
                <div className="flex flex-wrap gap-2">
                    {conectada && (
                        <Button
                            variant="outline"
                            disabled={trayendo}
                            onClick={() =>
                                router.visit(importar(empresa), {
                                    preserveScroll: true,
                                    preserveState: true,
                                    onStart: () => setTrayendo(true),
                                    onFinish: () => setTrayendo(false),
                                })
                            }
                        >
                            {trayendo ? <Spinner /> : <CloudDownload />}
                            Traer de la API
                        </Button>
                    )}
                    {conectada && (
                        <Button
                            variant="outline"
                            disabled={enviando || pendientes === 0}
                            onClick={() =>
                                router.visit(sincronizar(empresa), {
                                    preserveScroll: true,
                                    preserveState: true,
                                    onStart: () => setEnviando(true),
                                    onFinish: () => setEnviando(false),
                                })
                            }
                        >
                            {enviando ? <Spinner /> : <CloudUpload />}
                            {pendientes > 0
                                ? `Enviar ${pendientes} a la API`
                                : 'Todo enviado'}
                        </Button>
                    )}
                    <Button
                        onClick={() => modal.abrir()}
                        disabled={!sucursales.some(({ activa }) => activa)}
                    >
                        <Plus /> Nueva serie
                    </Button>
                </div>
            }
        >
            {!sucursales.some(({ activa }) => activa) && (
                <p className="text-sm text-muted-foreground">
                    Esta empresa no tiene sucursales activas: crea una en
                    Sucursales para asignarle series.
                </p>
            )}
            <DataTable
                columnas={columnas}
                filas={visibles}
                claveFila={(fila) => fila.id}
                vacio={
                    conectada
                        ? 'Todavía no hay series en este entorno. Si ya las tienes en la API, usa «Traer de la API».'
                        : 'Todavía no hay series en este entorno.'
                }
                herramientas={
                    <Filtro
                        etiqueta="Entorno"
                        valor={filtro}
                        opciones={[
                            { valor: 'todos', etiqueta: 'Todos los entornos' },
                            ...opciones.entornos,
                        ]}
                        onCambiar={setFiltro}
                    />
                }
            />
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={FileText}
                titulo={modal.registro ? 'Editar serie' : 'Nueva serie'}
                descripcion={
                    modal.registro?.serie ??
                    'Cada sucursal necesita las suyas por tipo de comprobante'
                }
            >
                <FormularioSerie
                    empresa={empresa}
                    serie={modal.registro}
                    sucursales={sucursales}
                    opciones={opciones}
                    entorno={entorno}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </Grupo>
    );
}

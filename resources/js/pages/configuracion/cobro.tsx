import { Head, useForm } from '@inertiajs/react';
import { CreditCard, HandCoins, Plus, Printer } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import type { Opcion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useModal } from '@/hooks/use-modal';
import { index } from '@/routes/configuracion/cobro';
import { update as guardarAvisos } from '@/routes/configuracion/avisos';
import { update as guardarImpresion } from '@/routes/configuracion/impresion';
import { store, update } from '@/routes/configuracion/metodos';
import { CajasYDescuentos } from './cajas-y-descuentos';
import type { Caja } from './cajas-y-descuentos';

type Metodo = {
    id: number;
    nombre: string;
    tipo: string;
    tipo_nombre: string;
    requiere_referencia: boolean;
    activo: boolean;
};

type Impresion = { ancho_mm: number; mensaje: string; automatica: boolean };

type Avisos = {
    dias_fiado: number;
    dias_por_vencer: number;
    mensaje_cobro: string;
};

const MARCAS: [string, string][] = [
    ['{cliente}', 'nombre del cliente'],
    ['{negocio}', 'nombre de tu negocio'],
    ['{deuda}', 'cuánto debe en total'],
    [
        '{vencido}',
        '«, de los cuales S/ … ya vencieron», solo si hay deuda vencida',
    ],
    ['{detalle}', 'cada compra pendiente con su fecha y saldo'],
];

function FormularioAvisos({
    avisos,
    onCerrar,
}: {
    avisos: Avisos;
    onCerrar: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        dias_fiado: String(avisos.dias_fiado),
        dias_por_vencer: String(avisos.dias_por_vencer),
        mensaje_cobro: avisos.mensaje_cobro,
    });

    return (
        <Formulario
            procesando={processing}
            incompleto={
                !data.dias_fiado ||
                !data.dias_por_vencer ||
                !data.mensaje_cobro.trim()
            }
            onGuardar={() =>
                submit(guardarAvisos(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Campo
                    id="dias_fiado"
                    etiqueta="Plazo al fiar (días)"
                    ayuda="El vencimiento que se propone en el punto de venta."
                    error={errors.dias_fiado}
                >
                    <Input
                        id="dias_fiado"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={365}
                        value={data.dias_fiado}
                        onChange={(e) => setData('dias_fiado', e.target.value)}
                    />
                </Campo>
                <Campo
                    id="dias_por_vencer"
                    etiqueta="Avisar vencimientos (días antes)"
                    ayuda="Desde cuándo un lote aparece como «por vencer»."
                    error={errors.dias_por_vencer}
                >
                    <Input
                        id="dias_por_vencer"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={365}
                        value={data.dias_por_vencer}
                        onChange={(e) =>
                            setData('dias_por_vencer', e.target.value)
                        }
                    />
                </Campo>
            </div>
            <Campo
                id="mensaje_cobro"
                etiqueta="Mensaje para recordar el pago"
                error={errors.mensaje_cobro}
            >
                <Textarea
                    id="mensaje_cobro"
                    value={data.mensaje_cobro}
                    onChange={(e) => setData('mensaje_cobro', e.target.value)}
                    maxLength={1000}
                    className="max-h-72 min-h-40"
                />
            </Campo>
            <div className="rounded-xl bg-muted/50 p-4 text-sm">
                <p className="mb-2 font-medium">
                    Se reemplazan al enviar cada recordatorio:
                </p>
                <ul className="space-y-1 text-muted-foreground">
                    {MARCAS.map(([marca, significado]) => (
                        <li key={marca}>
                            <code className="rounded bg-background px-1 font-mono text-foreground">
                                {marca}
                            </code>{' '}
                            {significado}
                        </li>
                    ))}
                </ul>
            </div>
        </Formulario>
    );
}

type FormularioMetodoProps = {
    metodo: Metodo | null;
    tipos: Opcion[];
    onCerrar: () => void;
};

function FormularioMetodo({ metodo, tipos, onCerrar }: FormularioMetodoProps) {
    const { data, setData, submit, processing, errors } = useForm({
        nombre: metodo?.nombre ?? '',
        tipo: metodo?.tipo ?? '',
        requiere_referencia: metodo?.requiere_referencia ?? false,
        activo: metodo?.activo ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(metodo ? update(metodo.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Campo id="nombre" etiqueta="Nombre" error={errors.nombre}>
                <Input
                    id="nombre"
                    value={data.nombre}
                    onChange={(e) => setData('nombre', e.target.value)}
                    maxLength={50}
                    required
                />
            </Campo>
            <Seleccion
                id="tipo"
                etiqueta="Tipo"
                valor={data.tipo}
                opciones={tipos}
                onCambiar={(tipo) => setData('tipo', tipo)}
                error={errors.tipo}
                ayuda="Solo el efectivo cuenta en el arqueo de caja."
            />
            <Casilla
                id="requiere_referencia"
                etiqueta="Pedir número de operación"
                ayuda="El cajero deberá anotarlo al cobrar."
                marcada={data.requiere_referencia}
                onCambiar={(valor) => setData('requiere_referencia', valor)}
            />
            <Casilla
                id="activo"
                etiqueta="Disponible para cobrar"
                marcada={data.activo}
                onCambiar={(valor) => setData('activo', valor)}
            />
        </Formulario>
    );
}

type FormularioImpresionProps = { impresion: Impresion; onCerrar: () => void };

function FormularioImpresion({
    impresion,
    onCerrar,
}: FormularioImpresionProps) {
    const { data, setData, submit, processing, errors } = useForm({
        ...impresion,
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarImpresion(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Seleccion
                id="ancho_mm"
                etiqueta="Ancho del papel"
                valor={String(data.ancho_mm)}
                opciones={[
                    { valor: '80', etiqueta: '80 mm' },
                    { valor: '58', etiqueta: '58 mm' },
                ]}
                onCambiar={(ancho) => setData('ancho_mm', Number(ancho))}
                error={errors.ancho_mm}
            />
            <Campo
                id="mensaje"
                etiqueta="Mensaje al pie (opcional)"
                error={errors.mensaje}
            >
                <Input
                    id="mensaje"
                    value={data.mensaje}
                    onChange={(e) => setData('mensaje', e.target.value)}
                    maxLength={200}
                />
            </Campo>
            <Casilla
                id="automatica"
                etiqueta="Imprimir al terminar cada venta"
                marcada={data.automatica}
                onCambiar={(valor) => setData('automatica', valor)}
            />
        </Formulario>
    );
}

type Props = {
    metodos: Metodo[];
    tipos: Opcion[];
    impresion: Impresion;
    cajas: Caja[];
    sucursales: Opcion[];
    descuento_maximo: string;
    avisos: Avisos;
};

export default function Cobro({
    metodos,
    tipos,
    impresion,
    cajas,
    sucursales,
    descuento_maximo,
    avisos,
}: Props) {
    const metodo = useModal<Metodo>();
    const ticket = useModal();
    const fiados = useModal();

    const columnas: Columna<Metodo>[] = [
        { clave: 'nombre', titulo: 'Método', celda: (fila) => fila.nombre },
        {
            clave: 'tipo',
            titulo: 'Tipo',
            celda: (fila) => fila.tipo_nombre,
            secundaria: true,
        },
        {
            clave: 'referencia',
            titulo: 'Número de operación',
            celda: (fila) => (fila.requiere_referencia ? 'Se pide' : 'No'),
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => <Estado activo={fila.activo} />,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => metodo.abrir(fila)}
                    aria-label={`Editar ${fila.nombre}`}
                >
                    Editar
                </Button>
            ),
        },
    ];

    return (
        <>
            <Head title="Cobro e impresión" />
            <Seccion
                titulo="Métodos de pago"
                descripcion="Cómo pueden pagarte tus clientes"
                acciones={
                    <Button onClick={() => metodo.abrir()}>
                        <Plus /> Nuevo método
                    </Button>
                }
            >
                <DataTable
                    columnas={columnas}
                    filas={metodos}
                    claveFila={(fila) => fila.id}
                />
            </Seccion>
            <CajasYDescuentos
                cajas={cajas}
                sucursales={sucursales}
                descuentoMaximo={descuento_maximo}
            />
            <Seccion
                titulo="Impresión del ticket"
                acciones={
                    <Button
                        variant="outline"
                        onClick={() => ticket.abrir()}
                        aria-label="Editar impresión"
                    >
                        Editar
                    </Button>
                }
            >
                <Datos
                    filas={[
                        ['Ancho del papel', `${impresion.ancho_mm} mm`],
                        ['Mensaje al pie', impresion.mensaje],
                        [
                            'Impresión automática',
                            impresion.automatica ? 'Sí' : 'No',
                        ],
                    ]}
                />
            </Seccion>
            <Seccion
                titulo="Fiados y vencimientos"
                descripcion="Plazos y el mensaje para cobrar"
                acciones={
                    <Button
                        variant="outline"
                        onClick={() => fiados.abrir()}
                        aria-label="Editar fiados y vencimientos"
                    >
                        Editar
                    </Button>
                }
            >
                <Datos
                    filas={[
                        ['Plazo al fiar', `${avisos.dias_fiado} días`],
                        [
                            'Avisar vencimientos',
                            `${avisos.dias_por_vencer} días antes`,
                        ],
                        [
                            'Mensaje para cobrar',
                            avisos.mensaje_cobro.split('\n')[0],
                        ],
                    ]}
                />
            </Seccion>
            <Modal
                abierto={metodo.abierto}
                onCerrar={metodo.cerrar}
                icono={CreditCard}
                titulo={
                    metodo.registro
                        ? 'Editar método de pago'
                        : 'Nuevo método de pago'
                }
                descripcion={
                    metodo.registro?.nombre ?? 'Aparecerá al cobrar una venta'
                }
            >
                <FormularioMetodo
                    metodo={metodo.registro}
                    tipos={tipos}
                    onCerrar={metodo.cerrar}
                />
            </Modal>
            <Modal
                abierto={ticket.abierto}
                onCerrar={ticket.cerrar}
                icono={Printer}
                titulo="Impresión del ticket"
                descripcion="Ajústala a tu impresora"
            >
                <FormularioImpresion
                    impresion={impresion}
                    onCerrar={ticket.cerrar}
                />
            </Modal>
            <Modal
                abierto={fiados.abierto}
                onCerrar={fiados.cerrar}
                icono={HandCoins}
                titulo="Fiados y vencimientos"
                descripcion="Plazos y el mensaje para recordar el pago"
                amplio
            >
                <FormularioAvisos avisos={avisos} onCerrar={fiados.cerrar} />
            </Modal>
        </>
    );
}

Cobro.layout = {
    breadcrumbs: [{ title: 'Configuración', href: index() }],
};

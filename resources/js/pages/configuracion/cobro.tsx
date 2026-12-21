import { Head, useForm } from '@inertiajs/react';
import { CreditCard, Plus, Printer } from 'lucide-react';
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
import { useModal } from '@/hooks/use-modal';
import { index } from '@/routes/configuracion/cobro';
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
};

export default function Cobro({
    metodos,
    tipos,
    impresion,
    cajas,
    sucursales,
    descuento_maximo,
}: Props) {
    const metodo = useModal<Metodo>();
    const ticket = useModal();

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
        </>
    );
}

Cobro.layout = {
    breadcrumbs: [{ title: 'Configuración', href: index() }],
};

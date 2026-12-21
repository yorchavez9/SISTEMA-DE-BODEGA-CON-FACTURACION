import { useForm } from '@inertiajs/react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { alGuardar, Formulario } from '@/components/shared/modal';
import type { Opcion } from '@/components/shared/seleccion';
import { CampoDocumento } from '@/components/terceros/campo-documento';
import { Input } from '@/components/ui/input';
import { usePermisos } from '@/hooks/use-permisos';
import { consultar, store, update } from '@/routes/clientes';

export type Cliente = {
    id: number;
    tipo_doc: string | null;
    tipo_nombre: string | null;
    num_doc: string | null;
    nombre: string;
    direccion: string | null;
    telefono: string | null;
    email: string | null;
    limite_credito: string;
    activo: boolean;
};

type FormularioClienteProps = {
    cliente: Cliente | null;
    tipos: Opcion[];
    onCerrar: () => void;
    onCreado?: (id: number) => void;
};

export function FormularioCliente({
    cliente,
    tipos,
    onCerrar,
    onCreado,
}: FormularioClienteProps) {
    const autorizaCredito = usePermisos()('credito.autorizar');
    const { data, setData, submit, processing, errors } = useForm({
        tipo_doc: cliente ? (cliente.tipo_doc ?? '') : '1',
        num_doc: cliente?.num_doc ?? '',
        nombre: cliente?.nombre ?? '',
        direccion: cliente?.direccion ?? '',
        telefono: cliente?.telefono ?? '',
        email: cliente?.email ?? '',
        limite_credito: cliente?.limite_credito ?? '0',
        activo: cliente?.activo ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            accion={cliente ? 'Guardar cambios' : 'Crear cliente'}
            onGuardar={() =>
                submit(cliente ? update(cliente.id) : store(), {
                    preserveScroll: true,
                    onSuccess: (pagina) => {
                        alGuardar(onCerrar)(pagina);

                        if (typeof pagina.flash?.cliente_id === 'number') {
                            onCreado?.(pagina.flash.cliente_id);
                        }
                    },
                })
            }
        >
            <CampoDocumento
                tipos={tipos}
                tipo={data.tipo_doc}
                numero={data.num_doc}
                consultar={consultar()}
                errores={errors}
                onCambiar={(documento) =>
                    setData((actual) => ({ ...actual, ...documento }))
                }
                onCompletar={({ nombre, direccion }) =>
                    setData((actual) => ({
                        ...actual,
                        nombre,
                        direccion: direccion ?? actual.direccion,
                    }))
                }
            />
            <Campo
                id="nombre"
                etiqueta="Nombre o razón social"
                error={errors.nombre}
            >
                <Input
                    id="nombre"
                    value={data.nombre}
                    onChange={(e) => setData('nombre', e.target.value)}
                    maxLength={200}
                    autoComplete="off"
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
                    onChange={(e) => setData('direccion', e.target.value)}
                    maxLength={255}
                    autoComplete="off"
                />
            </Campo>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="telefono"
                    etiqueta="Teléfono (opcional)"
                    error={errors.telefono}
                >
                    <Input
                        id="telefono"
                        type="tel"
                        value={data.telefono}
                        onChange={(e) => setData('telefono', e.target.value)}
                        maxLength={30}
                        autoComplete="off"
                    />
                </Campo>
                <Campo
                    id="email"
                    etiqueta="Correo (opcional)"
                    error={errors.email}
                >
                    <Input
                        id="email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        maxLength={255}
                        autoComplete="off"
                    />
                </Campo>
            </div>
            {autorizaCredito && (
                <Campo
                    id="limite_credito"
                    etiqueta="Límite de crédito (S/)"
                    error={errors.limite_credito}
                    ayuda="Hasta cuánto se le puede fiar. Con 0 solo compra al contado."
                >
                    <Input
                        id="limite_credito"
                        type="number"
                        min="0"
                        step="0.01"
                        value={data.limite_credito}
                        onChange={(e) =>
                            setData('limite_credito', e.target.value)
                        }
                        required
                    />
                </Campo>
            )}
            <Casilla
                id="activo"
                etiqueta="Cliente activo"
                ayuda="Desactívalo para ocultarlo sin perder su historial."
                marcada={data.activo}
                onCambiar={(valor) => setData('activo', valor)}
            />
        </Formulario>
    );
}

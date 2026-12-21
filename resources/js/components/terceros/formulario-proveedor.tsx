import { useForm } from '@inertiajs/react';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { alGuardar, Formulario } from '@/components/shared/modal';
import type { Opcion } from '@/components/shared/seleccion';
import { CampoDocumento } from '@/components/terceros/campo-documento';
import { Input } from '@/components/ui/input';
import { consultar, store, update } from '@/routes/proveedores';

export type Proveedor = {
    id: number;
    tipo_doc: string | null;
    tipo_nombre: string | null;
    num_doc: string | null;
    nombre: string;
    contacto: string | null;
    telefono: string | null;
    activo: boolean;
};

type FormularioProveedorProps = {
    proveedor: Proveedor | null;
    tipos: Opcion[];
    onCerrar: () => void;
};

export function FormularioProveedor({
    proveedor,
    tipos,
    onCerrar,
}: FormularioProveedorProps) {
    const { data, setData, submit, processing, errors } = useForm({
        tipo_doc: proveedor ? (proveedor.tipo_doc ?? '') : '6',
        num_doc: proveedor?.num_doc ?? '',
        nombre: proveedor?.nombre ?? '',
        contacto: proveedor?.contacto ?? '',
        telefono: proveedor?.telefono ?? '',
        activo: proveedor?.activo ?? true,
    });

    return (
        <Formulario
            procesando={processing}
            accion={proveedor ? 'Guardar cambios' : 'Crear proveedor'}
            onGuardar={() =>
                submit(proveedor ? update(proveedor.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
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
                onCompletar={({ nombre }) => setData('nombre', nombre)}
            />
            <Campo
                id="nombre"
                etiqueta="Razón social o nombre"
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
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="contacto"
                    etiqueta="Persona de contacto (opcional)"
                    error={errors.contacto}
                >
                    <Input
                        id="contacto"
                        value={data.contacto}
                        onChange={(e) => setData('contacto', e.target.value)}
                        maxLength={100}
                        autoComplete="off"
                    />
                </Campo>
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
            </div>
            <Casilla
                id="activo"
                etiqueta="Proveedor activo"
                ayuda="Desactívalo para ocultarlo sin perder su historial."
                marcada={data.activo}
                onCambiar={(valor) => setData('activo', valor)}
            />
        </Formulario>
    );
}

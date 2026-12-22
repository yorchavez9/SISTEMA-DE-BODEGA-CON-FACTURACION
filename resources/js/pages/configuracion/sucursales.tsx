import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Store, Trash2 } from 'lucide-react';
import { Campo } from '@/components/shared/campo';
import { Interruptor } from '@/components/shared/interruptor';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Estado } from '@/components/shared/estado';
import { Filtro } from '@/components/shared/filtros';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Seleccion } from '@/components/shared/seleccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { configuracion } from '@/routes';
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/configuracion/sucursales';
import { AccionFila, AccionesFila } from '@/components/shared/accion-fila';

type Sucursal = {
    id: number;
    empresa_id: number;
    empresa: string;
    empresa_activa: boolean;
    nombre: string;
    cod_local: string;
    direccion: string | null;
    ubigeo: string | null;
    telefono: string | null;
    activa: boolean;
    principal: boolean;
    /** Tiene series: no cambia de empresa ni de código. */
    usada: boolean;
};

type EmpresaOpcion = {
    id: number;
    nombre: string;
    ruc: string | null;
    activa: boolean;
};

type FormularioProps = {
    sucursal: Sucursal | null;
    empresas: EmpresaOpcion[];
    empresaInicial: number | null;
    onCerrar: () => void;
};

function FormularioSucursal({
    sucursal,
    empresas,
    empresaInicial,
    onCerrar,
}: FormularioProps) {
    const disponibles = empresas.filter(
        (empresa) => empresa.activa || empresa.id === sucursal?.empresa_id,
    );
    const { data, setData, submit, processing, errors } = useForm({
        empresa_id: String(
            sucursal?.empresa_id ??
                empresaInicial ??
                (disponibles.length === 1 ? disponibles[0].id : ''),
        ),
        nombre: sucursal?.nombre ?? '',
        cod_local: sucursal?.cod_local ?? '',
        direccion: sucursal?.direccion ?? '',
        ubigeo: sucursal?.ubigeo ?? '',
        telefono: sucursal?.telefono ?? '',
        activa: sucursal?.activa ?? true,
    });
    const fija = sucursal?.usada ?? false;

    return (
        <Formulario
            procesando={processing}
            accion={sucursal ? 'Guardar cambios' : 'Crear sucursal'}
            onGuardar={() =>
                submit(sucursal ? update(sucursal.id) : store(), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Seleccion
                id="empresa_id"
                etiqueta="Empresa"
                valor={data.empresa_id}
                opciones={disponibles.map((empresa) => ({
                    valor: String(empresa.id),
                    etiqueta: empresa.ruc
                        ? `${empresa.nombre} · ${empresa.ruc}`
                        : empresa.nombre,
                }))}
                onCambiar={(valor) => setData('empresa_id', valor)}
                error={errors.empresa_id}
                ayuda={
                    fija
                        ? 'Ya tiene series con el RUC de su empresa: no puede pasar a otra.'
                        : 'Emitirá comprobantes con el RUC de esta empresa.'
                }
                disabled={fija}
            />
            <Campo id="nombre" etiqueta="Nombre" error={errors.nombre}>
                <Input
                    id="nombre"
                    value={data.nombre}
                    onChange={(e) => setData('nombre', e.target.value)}
                    maxLength={100}
                    required
                />
            </Campo>
            <Campo
                id="cod_local"
                etiqueta="Código de establecimiento"
                error={errors.cod_local}
                ayuda={
                    sucursal?.principal
                        ? 'El domicilio fiscal siempre usa 0000.'
                        : fija
                          ? 'Ya tiene series con este código: no se puede cambiar.'
                          : 'Los 4 dígitos que SUNAT asignó a este local; 0000 es el domicilio fiscal.'
                }
            >
                <Input
                    id="cod_local"
                    value={data.cod_local}
                    onChange={(e) => setData('cod_local', e.target.value)}
                    inputMode="numeric"
                    maxLength={4}
                    readOnly={sucursal?.principal || fija}
                    required
                />
            </Campo>
            <Campo id="direccion" etiqueta="Dirección" error={errors.direccion}>
                <Input
                    id="direccion"
                    value={data.direccion}
                    onChange={(e) => setData('direccion', e.target.value)}
                    maxLength={255}
                    required
                />
            </Campo>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Campo
                    id="ubigeo"
                    etiqueta="Ubigeo"
                    error={errors.ubigeo}
                    ayuda="Código de 6 dígitos del distrito."
                >
                    <Input
                        id="ubigeo"
                        value={data.ubigeo}
                        onChange={(e) => setData('ubigeo', e.target.value)}
                        inputMode="numeric"
                        maxLength={6}
                        required
                    />
                </Campo>
                <Campo
                    id="telefono"
                    etiqueta="Teléfono (opcional)"
                    error={errors.telefono}
                >
                    <Input
                        id="telefono"
                        value={data.telefono}
                        onChange={(e) => setData('telefono', e.target.value)}
                        maxLength={30}
                    />
                </Campo>
            </div>
            {!(
                sucursal?.principal &&
                sucursal.empresa_activa &&
                sucursal.activa
            ) && (
                <Interruptor
                    id="activa"
                    etiqueta="Sucursal activa"
                    ayuda="Apagada, nadie podrá vender ni emitir en ella. Su historial se conserva."
                    activo={data.activa}
                    onCambiar={(activa) => setData('activa', activa)}
                />
            )}
        </Formulario>
    );
}

type Props = {
    sucursales: Sucursal[];
    empresas: EmpresaOpcion[];
    filtros: { empresa: number | null };
};

export default function Sucursales({ sucursales, empresas, filtros }: Props) {
    const modal = useModal<Sucursal>();
    const variasEmpresas = empresas.length > 1;

    const columnas: Columna<Sucursal>[] = [
        {
            clave: 'nombre',
            valor: (fila) => fila.nombre,
            titulo: 'Sucursal',
            celda: (fila) => (
                <>
                    <span className="font-medium">{fila.nombre}</span>
                    {fila.principal && (
                        <span className="text-muted-foreground">
                            {' '}
                            (domicilio fiscal)
                        </span>
                    )}
                </>
            ),
        },
        ...(variasEmpresas
            ? [
                  {
                      clave: 'empresa',
                      titulo: 'Empresa',
                      celda: (fila: Sucursal) => fila.empresa,
                      secundaria: true,
                  },
              ]
            : []),
        {
            clave: 'codigo',
            valor: (fila) => fila.cod_local,
            titulo: 'Código',
            celda: (fila) => fila.cod_local,
            secundaria: true,
        },
        {
            clave: 'direccion',
            valor: (fila) => fila.direccion,
            titulo: 'Dirección',
            celda: (fila) => fila.direccion ?? 'Sin completar',
            secundaria: true,
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <Estado activo={fila.activa} si="Activa" no="Inactiva" />
            ),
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
                        aria-label={`Editar ${fila.nombre}`}
                    />
                    {!fila.usada && (
                        <Confirmar
                            titulo={`¿Eliminar ${fila.nombre}?`}
                            detalle="Solo se elimina si nunca tuvo ventas, compras, stock ni cajas; si no, desactívala. Si la API ya tiene este local, también se elimina allí."
                            accion="Eliminar sucursal"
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
                                aria-label={`Eliminar ${fila.nombre}`}
                            />
                        </Confirmar>
                    )}
                </AccionesFila>
            ),
        },
    ];

    return (
        <>
            <Head title="Sucursales" />
            <div className="space-y-4">
                <DataTable
                    columnas={columnas}
                    filas={sucursales}
                    claveFila={(fila) => fila.id}
                    vacio="Esta empresa aún no tiene sucursales."
                    busqueda={{ etiqueta: 'Buscar sucursal' }}
                    herramientas={
                        variasEmpresas ? (
                            <Filtro
                                etiqueta="Empresa"
                                valor={String(filtros.empresa ?? 'todas')}
                                opciones={[
                                    {
                                        valor: 'todas',
                                        etiqueta: 'Todas las empresas',
                                    },
                                    ...empresas.map((empresa) => ({
                                        valor: String(empresa.id),
                                        etiqueta: empresa.nombre,
                                    })),
                                ]}
                                onCambiar={(valor) =>
                                    router.get(
                                        index({
                                            query:
                                                valor === 'todas'
                                                    ? {}
                                                    : { empresa: valor },
                                        }),
                                        {},
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            />
                        ) : undefined
                    }
                    acciones={
                        <Button
                            onClick={() => modal.abrir()}
                            disabled={!empresas.some(({ activa }) => activa)}
                        >
                            <Plus /> Nueva sucursal
                        </Button>
                    }
                />
            </div>
            <Modal
                abierto={modal.abierto}
                onCerrar={modal.cerrar}
                icono={Store}
                titulo={modal.registro ? 'Editar sucursal' : 'Nueva sucursal'}
                descripcion={
                    modal.registro?.nombre ??
                    'Debe estar declarada en la ficha RUC de su empresa'
                }
            >
                <FormularioSucursal
                    sucursal={modal.registro}
                    empresas={empresas}
                    empresaInicial={filtros.empresa}
                    onCerrar={modal.cerrar}
                />
            </Modal>
        </>
    );
}

Sucursales.layout = {
    breadcrumbs: [{ title: 'Configuración', href: configuracion() }],
};

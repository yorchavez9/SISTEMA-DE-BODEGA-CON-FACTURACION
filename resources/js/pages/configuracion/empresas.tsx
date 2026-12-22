import { Head, Link, router } from '@inertiajs/react';
import { Building2, ChevronRight, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { EstadoDeConexion } from '@/components/empresas/facturacion';
import { FormularioEmpresa } from '@/components/empresas/formulario-empresa';
import type { EstadoConexion } from '@/components/empresas/tipos';
import { Confirmar } from '@/components/shared/confirmar';
import { DataTable } from '@/components/shared/data-table';
import type { Columna } from '@/components/shared/data-table';
import { Estado } from '@/components/shared/estado';
import { Filtro } from '@/components/shared/filtros';
import { Modal } from '@/components/shared/modal';
import { Seccion } from '@/components/shared/seccion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import { destroy, index, show } from '@/routes/configuracion/empresas';

type Fila = {
    id: number;
    ruc: string | null;
    razon_social: string | null;
    nombre_comercial: string | null;
    activa: boolean;
    nombre: string;
    regimen: string | null;
    sucursales: number;
    sucursales_activas: number;
    conexion: EstadoConexion;
    entorno: string | null;
    logo: string | null;
    eliminable: boolean;
};

function Logo({ fila }: { fila: Fila }) {
    return (
        <span className="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-white">
            {fila.logo ? (
                <img
                    src={fila.logo}
                    alt=""
                    className="max-h-full max-w-full object-contain"
                />
            ) : (
                <Building2
                    className="size-4 text-muted-foreground/60"
                    aria-hidden="true"
                />
            )}
        </span>
    );
}

export default function Empresas({ empresas }: { empresas: Fila[] }) {
    const alta = useModal();
    const [buscar, setBuscar] = useState('');
    const [estado, setEstado] = useState('todas');
    const texto = buscar.trim().toLowerCase();
    const visibles = empresas.filter(
        (fila) =>
            (estado === 'todas' || (estado === 'activas') === fila.activa) &&
            (texto === '' ||
                [fila.nombre, fila.ruc, fila.razon_social].some((valor) =>
                    valor?.toLowerCase().includes(texto),
                )),
    );

    const columnas: Columna<Fila>[] = [
        {
            clave: 'empresa',
            titulo: 'Empresa',
            celda: (fila) => (
                <Link
                    href={show(fila.id)}
                    className="flex min-w-0 items-center gap-3 rounded-md focus-visible:foco"
                >
                    <Logo fila={fila} />
                    <span className="min-w-0">
                        <span className="block truncate font-medium">
                            {fila.nombre}
                        </span>
                        <span className="block text-sm text-muted-foreground tabular-nums">
                            {fila.ruc ? `RUC ${fila.ruc}` : 'Sin RUC'}
                        </span>
                    </span>
                </Link>
            ),
        },
        {
            clave: 'regimen',
            titulo: 'Régimen',
            celda: (fila) =>
                fila.regimen ?? (
                    <span className="text-muted-foreground">Sin elegir</span>
                ),
            secundaria: true,
        },
        {
            clave: 'sucursales',
            titulo: 'Sucursales',
            celda: (fila) =>
                fila.sucursales === fila.sucursales_activas
                    ? fila.sucursales
                    : `${fila.sucursales_activas} de ${fila.sucursales}`,
            numerica: true,
            secundaria: true,
        },
        {
            clave: 'api',
            titulo: 'Facturación',
            celda: (fila) => (
                <span className="flex flex-wrap items-center gap-2">
                    <EstadoDeConexion estado={fila.conexion} />
                    {fila.entorno && (
                        <span className="text-sm text-muted-foreground">
                            {fila.entorno}
                        </span>
                    )}
                </span>
            ),
        },
        {
            clave: 'estado',
            titulo: 'Estado',
            celda: (fila) => (
                <Estado activo={fila.activa} si="Activa" no="Inactiva" />
            ),
            secundaria: true,
        },
        {
            clave: 'acciones',
            titulo: '',
            numerica: true,
            celda: (fila) => (
                <div className="flex justify-end gap-1">
                    {fila.eliminable && (
                        <Confirmar
                            titulo={`¿Eliminar ${fila.nombre}?`}
                            detalle="Aún no tiene sucursales, series ni comprobantes. Si ya tiene cuenta en la API, allí no se borra nada."
                            accion="Eliminar empresa"
                            onConfirmar={() =>
                                router.delete(destroy(fila.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label={`Eliminar ${fila.nombre}`}
                            >
                                <Trash2 />
                            </Button>
                        </Confirmar>
                    )}
                    <Button variant="ghost" size="sm" asChild>
                        <Link
                            href={show(fila.id)}
                            aria-label={`Configurar ${fila.nombre}`}
                        >
                            Configurar <ChevronRight />
                        </Link>
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Empresas" />
            <Seccion
                titulo="Empresas"
                descripcion="Cada RUC emite con sus propios datos, régimen, series y cuenta en la API. El catálogo, los clientes y los usuarios son comunes."
                acciones={
                    <Button onClick={() => alta.abrir()}>
                        <Plus /> Nueva empresa
                    </Button>
                }
            >
                <div className="flex flex-wrap items-center gap-2">
                    <div className="relative w-full sm:w-72">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            type="search"
                            aria-label="Buscar por nombre o RUC"
                            placeholder="Buscar por nombre o RUC"
                            value={buscar}
                            onChange={(e) => setBuscar(e.target.value)}
                            className="pl-9"
                        />
                    </div>
                    <Filtro
                        etiqueta="Estado"
                        valor={estado}
                        opciones={[
                            { valor: 'todas', etiqueta: 'Todas' },
                            { valor: 'activas', etiqueta: 'Activas' },
                            { valor: 'inactivas', etiqueta: 'Inactivas' },
                        ]}
                        onCambiar={setEstado}
                    />
                </div>
                <DataTable
                    columnas={columnas}
                    filas={visibles}
                    claveFila={(fila) => fila.id}
                    vacio={
                        texto || estado !== 'todas'
                            ? 'Ninguna empresa coincide.'
                            : 'Todavía no hay empresas.'
                    }
                />
            </Seccion>
            <Modal
                abierto={alta.abierto}
                onCerrar={alta.cerrar}
                icono={Building2}
                titulo="Nueva empresa"
                descripcion="Escribe sus datos como figuran en su ficha RUC"
                amplio
            >
                <FormularioEmpresa empresa={null} onCerrar={alta.cerrar} />
            </Modal>
        </>
    );
}

Empresas.layout = {
    breadcrumbs: [{ title: 'Configuración', href: index() }],
};

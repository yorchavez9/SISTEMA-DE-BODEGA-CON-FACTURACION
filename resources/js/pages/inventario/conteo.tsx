import { router } from '@inertiajs/react';
import { Check, CircleAlert, LoaderCircle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Busqueda } from '@/components/shared/busqueda';
import { Confirmar } from '@/components/shared/confirmar';
import { Filtro } from '@/components/shared/filtros';
import { Pagina } from '@/components/shared/pagina';
import { Paginacion } from '@/components/shared/paginacion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    formatearCantidad,
    formatearFecha,
    formatearSoles,
} from '@/lib/formato';
import { pedir, ErrorHttp } from '@/lib/http';
import { cn } from '@/lib/utils';
import {
    anotar,
    aplicar,
    cancelar,
    index as conteos,
    show,
} from '@/routes/conteos';
import { index as inventario } from '@/routes/inventario';
import type { Paginado } from '@/types/paginacion';

type Producto = {
    id: number;
    codigo_interno: string;
    nombre: string;
    unidad: string;
    decimales: boolean;
    stock: string;
    contada: string | null;
    esperada: string | null;
    diferencia: string | null;
};

type Conteo = {
    id: number;
    nombre: string;
    alcance: string;
    estado: 'abierto' | 'aplicado' | 'cancelado';
    estado_nombre: string;
    nota: string | null;
    fecha: string;
    usuario: string;
    cierra: string | null;
    cerrado: string | null;
};

type Filtros = { buscar: string; ver: string };

type Resumen = {
    total: number;
    contados: number;
    diferencias: number;
    faltante: string | null;
    sobrante: string | null;
};

type Estado = 'guardando' | 'guardado' | 'error';

function Diferencia({ valor }: { valor: string | null }) {
    if (valor === null) {
        return <span className="text-muted-foreground">—</span>;
    }

    const numero = Number(valor);

    return (
        <span
            className={cn(
                'font-medium tabular-nums',
                numero < 0 && 'text-destructive',
                numero > 0 && 'text-primary',
            )}
        >
            {numero > 0 ? '+' : ''}
            {formatearCantidad(valor)}
        </span>
    );
}

function FilaConteo({
    conteo,
    producto,
    abierto,
    enfocar,
    onGuardado,
}: {
    conteo: number;
    producto: Producto;
    abierto: boolean;
    enfocar: boolean;
    onGuardado: () => void;
}) {
    const [valor, setValor] = useState(producto.contada ?? '');
    const [guardada, setGuardada] = useState(producto.contada ?? '');
    const [linea, setLinea] = useState(producto);
    const [estado, setEstado] = useState<Estado | null>(null);
    const [error, setError] = useState<string | null>(null);
    const entrada = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (enfocar) {
            entrada.current?.focus();
        }
    }, [enfocar]);

    const guardar = async () => {
        const texto = valor.trim();

        if (texto === guardada) {
            return;
        }

        setEstado('guardando');
        setError(null);

        try {
            const respuesta = await pedir<{
                contada: string | null;
                esperada: string | null;
                diferencia: string | null;
            }>(anotar(conteo), {
                producto_id: producto.id,
                contada: texto === '' ? null : texto,
            });
            setLinea({ ...linea, ...respuesta });
            setGuardada(texto);
            setEstado('guardado');
            onGuardado();
        } catch (fallo) {
            setEstado('error');
            setError(
                fallo instanceof ErrorHttp
                    ? fallo.message
                    : 'No se pudo guardar.',
            );
        }
    };

    const sistema = linea.esperada ?? linea.stock;

    return (
        <TableRow>
            <TableCell className="whitespace-normal">
                <span className="font-medium">{producto.nombre}</span>
                <span className="block text-sm text-muted-foreground">
                    {producto.codigo_interno} · {producto.unidad}
                </span>
                {error && (
                    <span
                        role="alert"
                        className="block text-sm text-destructive"
                    >
                        {error}
                    </span>
                )}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {formatearCantidad(sistema)}
            </TableCell>
            <TableCell className="text-right">
                {abierto ? (
                    <div className="flex items-center justify-end gap-2">
                        <Input
                            ref={entrada}
                            type="number"
                            inputMode="decimal"
                            min="0"
                            step={producto.decimales ? 'any' : '1'}
                            className="w-28 text-right"
                            aria-label={`Contado de ${producto.nombre}`}
                            value={valor}
                            onChange={(e) => setValor(e.target.value)}
                            onBlur={() => void guardar()}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    void guardar();
                                    // Pasa al siguiente producto, como en una planilla.
                                    const todas = [
                                        ...document.querySelectorAll<HTMLInputElement>(
                                            'input[data-conteo]',
                                        ),
                                    ];
                                    todas[
                                        todas.indexOf(e.currentTarget) + 1
                                    ]?.focus();
                                }
                            }}
                            data-conteo
                        />
                        <span className="w-4" aria-live="polite">
                            {estado === 'guardando' && (
                                <LoaderCircle
                                    className="size-4 animate-spin text-muted-foreground"
                                    aria-label="Guardando"
                                />
                            )}
                            {estado === 'guardado' && (
                                <Check
                                    className="size-4 text-primary"
                                    aria-label="Guardado"
                                />
                            )}
                            {estado === 'error' && (
                                <CircleAlert
                                    className="size-4 text-destructive"
                                    aria-label="No se guardó"
                                />
                            )}
                        </span>
                    </div>
                ) : (
                    <span className="tabular-nums">
                        {linea.contada === null
                            ? '—'
                            : formatearCantidad(linea.contada)}
                    </span>
                )}
            </TableCell>
            <TableCell className="text-right">
                <Diferencia valor={linea.diferencia} />
            </TableCell>
        </TableRow>
    );
}

type Props = {
    conteo: Conteo;
    filtros: Filtros;
    resumen: Resumen;
    productos: Paginado<Producto>;
};

export default function PaginaConteo({
    conteo,
    filtros,
    resumen,
    productos,
}: Props) {
    const abierto = conteo.estado === 'abierto';
    const recargar = useRef<number | null>(null);

    const filtrar = (cambio: Partial<Filtros>) =>
        router.visit(show(conteo.id, { query: { ...filtros, ...cambio } }), {
            preserveState: true,
        });

    // Varias líneas seguidas actualizan el resumen una sola vez.
    const alGuardarLinea = () => {
        if (recargar.current) {
            window.clearTimeout(recargar.current);
        }

        recargar.current = window.setTimeout(
            () => router.reload({ only: ['resumen'] }),
            800,
        );
    };

    const sinContar = resumen.total - resumen.contados;
    const valores =
        resumen.faltante === null
            ? ''
            : ` Faltante ${formatearSoles(Math.abs(Number(resumen.faltante)))}, sobrante ${formatearSoles(resumen.sobrante ?? 0)} al costo.`;

    return (
        <Pagina
            titulo={conteo.nombre}
            descripcion={`${conteo.alcance} · ${formatearFecha(conteo.fecha)} · ${conteo.usuario}`}
            acciones={
                abierto ? (
                    <>
                        <Confirmar
                            titulo="¿Cancelar el conteo?"
                            detalle="Se descarta lo contado y el stock no cambia."
                            accion="Cancelar conteo"
                            onConfirmar={() =>
                                router.visit(cancelar(conteo.id))
                            }
                        >
                            <Button variant="outline">Cancelar conteo</Button>
                        </Confirmar>
                        <Confirmar
                            titulo="¿Aplicar el conteo?"
                            detalle={`Se corregirá el stock de ${resumen.diferencias} productos con diferencia.${valores} Los ${sinContar} productos sin contar quedan igual. No se puede deshacer.`}
                            accion="Aplicar conteo"
                            onConfirmar={() =>
                                router.visit(aplicar(conteo.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            <Button disabled={resumen.contados === 0}>
                                Aplicar conteo
                            </Button>
                        </Confirmar>
                    </>
                ) : (
                    <Badge variant="secondary">
                        {conteo.estado_nombre}
                        {conteo.cierra && ` por ${conteo.cierra}`}
                    </Badge>
                )
            }
        >
            <dl className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                {[
                    ['Contados', `${resumen.contados} de ${resumen.total}`],
                    ['Con diferencia', resumen.diferencias],
                    ...(resumen.faltante === null
                        ? []
                        : [
                              [
                                  'Faltante al costo',
                                  formatearSoles(
                                      Math.abs(Number(resumen.faltante)),
                                  ),
                              ],
                              [
                                  'Sobrante al costo',
                                  formatearSoles(resumen.sobrante ?? 0),
                              ],
                          ]),
                ].map(([titulo, valor]) => (
                    <div key={titulo} className="rounded-xl border p-4">
                        <dt className="text-sm text-muted-foreground">
                            {titulo}
                        </dt>
                        <dd className="text-xl font-semibold tabular-nums sm:text-2xl">
                            {valor}
                        </dd>
                    </div>
                ))}
            </dl>
            {abierto && (
                <p className="mb-4 text-sm text-muted-foreground">
                    Escanea o busca un producto y escribe lo que contaste. Cada
                    línea se guarda sola; con Enter pasas a la siguiente.
                </p>
            )}
            <div className="mb-4 flex flex-wrap gap-2">
                <Busqueda
                    valor={filtros.buscar}
                    etiqueta="Buscar por nombre o código"
                    onBuscar={(buscar) => filtrar({ buscar })}
                />
                <Filtro
                    etiqueta="Mostrar"
                    valor={filtros.ver}
                    opciones={[
                        { valor: 'todos', etiqueta: 'Todos' },
                        { valor: 'sin_contar', etiqueta: 'Sin contar' },
                        { valor: 'contados', etiqueta: 'Contados' },
                        { valor: 'diferencias', etiqueta: 'Con diferencia' },
                    ]}
                    onCambiar={(ver) => filtrar({ ver })}
                />
            </div>
            <div className="rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Producto</TableHead>
                            <TableHead className="text-right">
                                Sistema
                            </TableHead>
                            <TableHead className="text-right">
                                Contado
                            </TableHead>
                            <TableHead className="text-right">
                                Diferencia
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {productos.data.map((producto) => (
                            <FilaConteo
                                key={`${producto.id}-${producto.contada}`}
                                conteo={conteo.id}
                                producto={producto}
                                abierto={abierto}
                                // Al escanear un código queda un solo producto: se escribe directo.
                                enfocar={abierto && productos.data.length === 1}
                                onGuardado={alGuardarLinea}
                            />
                        ))}
                        {productos.data.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={4}
                                    className="py-10 text-center text-muted-foreground"
                                >
                                    No hay productos con ese filtro.
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </div>
            <Paginacion pagina={productos} />
        </Pagina>
    );
}

PaginaConteo.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: inventario() },
        { title: 'Conteo físico', href: conteos() },
    ],
};

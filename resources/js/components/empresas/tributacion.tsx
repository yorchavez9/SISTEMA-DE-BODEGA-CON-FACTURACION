import { router, useForm } from '@inertiajs/react';
import { CloudUpload, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { FormularioAjustes } from '@/components/ajustes/formulario-ajustes';
import { Fila, Filas, Grupo } from '@/components/ajustes/grupo';
import { Segmentado } from '@/components/ajustes/segmentado';
import { Estado } from '@/components/shared/estado';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    boletas as guardarBoletas,
    detracciones as guardarDetracciones,
    tributacion as guardarTributacion,
} from '@/routes/configuracion/empresas';
import { NUEVO_RUS, porcentaje } from './tipos';
import type { Boletas, OpcionesEmpresa, Tributacion } from './tipos';

type DatosRegimen = {
    regimen: string;
    nrus_categoria: string;
    igv_tasa: string;
};

/**
 * El régimen se confirma antes de guardarlo: define los impuestos de cada
 * comprobante y aquí no se valida contra SUNAT.
 */
function ConfirmarRegimen({
    abierto,
    nombre,
    onCancelar,
    onConfirmar,
}: {
    abierto: boolean;
    nombre: string;
    onCancelar: () => void;
    onConfirmar: () => void;
}) {
    return (
        <Dialog open={abierto} onOpenChange={(abrir) => !abrir && onCancelar()}>
            <DialogContent className="sm:max-w-md">
                <DialogTitle>¿Es su régimen actual?</DialogTitle>
                <DialogDescription>
                    Se aplicará «{nombre}» a las próximas ventas de sus
                    sucursales. Esto no cambia el régimen en SUNAT: elige el que
                    figura en la ficha RUC de esta empresa.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <Button variant="secondary" onClick={onCancelar}>
                        Revisar
                    </Button>
                    <Button onClick={onConfirmar}>Confirmar y guardar</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function RegimenEIgv({
    empresa,
    tributacion,
    opciones,
    conectada,
}: {
    empresa: number;
    tributacion: Tributacion;
    opciones: OpcionesEmpresa;
    conectada: boolean;
}) {
    const formulario = useForm<DatosRegimen>({
        regimen: tributacion.regimen ?? '',
        nrus_categoria: String(tributacion.nrus_categoria ?? ''),
        igv_tasa: opciones.tasas.includes(tributacion.igv_tasa)
            ? tributacion.igv_tasa
            : opciones.tasas[0],
    });
    const { data, setData, errors } = formulario;
    const errores = errors as Partial<Record<string, string>>;
    const [pendiente, setPendiente] = useState<(() => void) | null>(null);
    const nombre =
        opciones.regimenes.find(({ valor }) => valor === data.regimen)
            ?.etiqueta ?? '';
    const rus = data.regimen === NUEVO_RUS;

    const confirmar = (guardar: () => void) =>
        setPendiente(() => () => {
            formulario.transform((datos) => ({ ...datos, confirmado: true }));
            guardar();
        });

    return (
        <Grupo
            titulo="Régimen e IGV"
            descripcion="Con esto se calculan los impuestos de sus comprobantes. Revísalo con tu contador."
        >
            <FormularioAjustes
                titulo="el régimen"
                formulario={formulario}
                ruta={guardarTributacion(empresa)}
                antesDeGuardar={confirmar}
            >
                <Filas>
                    <Fila
                        etiqueta="Régimen tributario"
                        descripcion="El que figura en su ficha RUC."
                        htmlFor="regimen"
                        error={errores.regimen}
                    >
                        <Select
                            value={data.regimen}
                            onValueChange={(regimen) =>
                                setData('regimen', regimen)
                            }
                        >
                            <SelectTrigger
                                id="regimen"
                                className="w-full sm:w-64"
                            >
                                <SelectValue placeholder="Elige el régimen" />
                            </SelectTrigger>
                            <SelectContent>
                                {opciones.regimenes.map((opcion) => (
                                    <SelectItem
                                        key={opcion.valor}
                                        value={opcion.valor}
                                    >
                                        {opcion.etiqueta}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Fila>
                    {rus ? (
                        <Fila
                            etiqueta="Categoría"
                            descripcion="Con Nuevo RUS el IGV es 0 % y solo se emiten boletas."
                            error={errores.nrus_categoria}
                        >
                            <Segmentado
                                etiqueta="Categoría del Nuevo RUS"
                                valor={data.nrus_categoria}
                                opciones={[
                                    { valor: '1', etiqueta: 'Categoría 1' },
                                    { valor: '2', etiqueta: 'Categoría 2' },
                                ]}
                                onCambiar={(valor) =>
                                    setData('nrus_categoria', valor)
                                }
                            />
                        </Fila>
                    ) : (
                        <Fila
                            etiqueta="Tasa de IGV"
                            descripcion="La general es 18 %. La reducida es solo para los negocios que señala la ley."
                            error={errores.igv_tasa}
                        >
                            <Segmentado
                                etiqueta="Tasa de IGV"
                                valor={data.igv_tasa}
                                opciones={opciones.tasas.map((tasa) => ({
                                    valor: tasa,
                                    etiqueta: porcentaje(tasa),
                                }))}
                                onCambiar={(tasa) => setData('igv_tasa', tasa)}
                            />
                        </Fila>
                    )}
                    {tributacion.regimen && (
                        <Fila
                            etiqueta="En la API de facturación"
                            descripcion={
                                tributacion.sincronizada
                                    ? 'La API ya emite con este régimen.'
                                    : conectada
                                      ? 'La API aún no lo tiene: envíalo para que sus comprobantes salgan bien.'
                                      : 'Se enviará cuando la empresa quede conectada a la API.'
                            }
                        >
                            <div className="flex items-center gap-3">
                                <Estado
                                    activo={tributacion.sincronizada}
                                    si="Confirmado"
                                    no="Pendiente"
                                />
                                {!tributacion.sincronizada &&
                                    conectada &&
                                    !formulario.isDirty && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                confirmar(() =>
                                                    router.put(
                                                        guardarTributacion(
                                                            empresa,
                                                        ),
                                                        {
                                                            ...data,
                                                            confirmado: true,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    ),
                                                )
                                            }
                                        >
                                            <CloudUpload /> Enviar a la API
                                        </Button>
                                    )}
                            </div>
                        </Fila>
                    )}
                </Filas>
            </FormularioAjustes>
            {errores.confirmado && (
                <Alert variant="destructive">
                    <TriangleAlert />
                    <AlertDescription>{errores.confirmado}</AlertDescription>
                </Alert>
            )}
            <ConfirmarRegimen
                abierto={pendiente !== null}
                nombre={nombre}
                onCancelar={() => setPendiente(null)}
                onConfirmar={() => {
                    pendiente?.();
                    setPendiente(null);
                }}
            />
        </Grupo>
    );
}

function EnvioDeBoletas({
    empresa,
    boletas,
    opciones,
}: {
    empresa: number;
    boletas: Boletas;
    opciones: OpcionesEmpresa;
}) {
    const formulario = useForm({
        modo_envio_boletas: boletas.modo,
        hora_resumen: boletas.hora,
    });
    const { data, setData, errors } = formulario;

    return (
        <Grupo
            titulo="Envío de boletas a SUNAT"
            descripcion="Las facturas siempre se envían una por una."
        >
            <FormularioAjustes
                titulo="el envío de boletas"
                formulario={formulario}
                ruta={guardarBoletas(empresa)}
            >
                <Filas>
                    <Fila
                        etiqueta="Forma de envío"
                        descripcion="Es la que se propone al vender; se puede cambiar en cada venta."
                        error={errors.modo_envio_boletas}
                    >
                        <Segmentado
                            etiqueta="Forma de envío de boletas"
                            valor={data.modo_envio_boletas}
                            opciones={opciones.modos}
                            onCambiar={(modo) =>
                                setData('modo_envio_boletas', modo)
                            }
                        />
                    </Fila>
                    {data.modo_envio_boletas === 'resumen' && (
                        <Fila
                            etiqueta="Hora del resumen"
                            descripcion="A esa hora se envían juntas las boletas del día."
                            htmlFor="hora_resumen"
                            error={errors.hora_resumen}
                        >
                            <Input
                                id="hora_resumen"
                                type="time"
                                value={data.hora_resumen}
                                onChange={(e) =>
                                    setData('hora_resumen', e.target.value)
                                }
                                className="w-full tabular-nums sm:w-36"
                                required
                            />
                        </Fila>
                    )}
                </Filas>
            </FormularioAjustes>
        </Grupo>
    );
}

function Detracciones({
    empresa,
    cuenta,
}: {
    empresa: number;
    cuenta: string | null;
}) {
    const formulario = useForm({ cuenta_detracciones: cuenta ?? '' });
    const { data, setData, errors } = formulario;

    return (
        <Grupo
            titulo="Detracciones"
            descripcion="Las facturas de más de S/ 700 con productos sujetos a detracción la indican, con esta cuenta. El bien y el porcentaje se eligen en cada producto."
        >
            <FormularioAjustes
                titulo="la cuenta de detracciones"
                formulario={formulario}
                ruta={guardarDetracciones(empresa)}
            >
                <Filas>
                    <Fila
                        etiqueta="Cuenta del Banco de la Nación"
                        descripcion="La cuenta de detracciones de la empresa. Sin ella no se emiten facturas sujetas."
                        htmlFor="cuenta_detracciones"
                        error={errors.cuenta_detracciones}
                    >
                        <Input
                            id="cuenta_detracciones"
                            inputMode="numeric"
                            maxLength={20}
                            value={data.cuenta_detracciones}
                            onChange={(e) =>
                                setData(
                                    'cuenta_detracciones',
                                    e.target.value.replace(/\D/g, ''),
                                )
                            }
                            className="w-full tabular-nums sm:w-56"
                            autoComplete="off"
                        />
                    </Fila>
                </Filas>
            </FormularioAjustes>
        </Grupo>
    );
}

type Props = {
    empresa: number;
    tributacion: Tributacion;
    boletas: Boletas;
    cuentaDetracciones: string | null;
    opciones: OpcionesEmpresa;
    conectada: boolean;
};

export function PestanaTributacion({
    empresa,
    tributacion,
    boletas,
    cuentaDetracciones,
    opciones,
    conectada,
}: Props) {
    return (
        <>
            <RegimenEIgv
                key={JSON.stringify(tributacion)}
                empresa={empresa}
                tributacion={tributacion}
                opciones={opciones}
                conectada={conectada}
            />
            <EnvioDeBoletas
                key={JSON.stringify(boletas)}
                empresa={empresa}
                boletas={boletas}
                opciones={opciones}
            />
            <Detracciones
                key={cuentaDetracciones ?? ''}
                empresa={empresa}
                cuenta={cuentaDetracciones}
            />
        </>
    );
}

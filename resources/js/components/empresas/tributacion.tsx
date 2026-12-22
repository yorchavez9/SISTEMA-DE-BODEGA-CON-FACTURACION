import { useForm } from '@inertiajs/react';
import { Landmark, Send, TriangleAlert } from 'lucide-react';
import InputError from '@/components/input-error';
import { Campo } from '@/components/shared/campo';
import { Casilla } from '@/components/shared/casilla';
import { Estado } from '@/components/shared/estado';
import { alGuardar, Formulario, Modal } from '@/components/shared/modal';
import { Datos, Seccion } from '@/components/shared/seccion';
import { Seleccion } from '@/components/shared/seleccion';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useModal } from '@/hooks/use-modal';
import {
    boletas as guardarBoletas,
    tributacion as guardarTributacion,
} from '@/routes/configuracion/empresas';
import { NUEVO_RUS, porcentaje } from './tipos';
import type { Boletas, OpcionesEmpresa, Tributacion } from './tipos';

type Base = {
    empresa: number;
    opciones: OpcionesEmpresa;
    onCerrar: () => void;
};

function FormularioTributacion({
    empresa,
    tributacion,
    opciones,
    onCerrar,
}: Base & { tributacion: Tributacion }) {
    const { data, setData, submit, processing, errors } = useForm({
        regimen: tributacion.regimen ?? '',
        nrus_categoria: String(tributacion.nrus_categoria ?? ''),
        igv_tasa: opciones.tasas.includes(tributacion.igv_tasa)
            ? tributacion.igv_tasa
            : opciones.tasas[0],
        confirmado: false,
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarTributacion(empresa), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Seleccion
                id="regimen"
                etiqueta="Régimen tributario"
                valor={data.regimen}
                opciones={opciones.regimenes}
                onCambiar={(regimen) => setData('regimen', regimen)}
                error={errors.regimen}
            />
            {data.regimen === NUEVO_RUS ? (
                <>
                    <Seleccion
                        id="nrus_categoria"
                        etiqueta="Categoría"
                        valor={data.nrus_categoria}
                        opciones={[
                            { valor: '1', etiqueta: 'Categoría 1' },
                            { valor: '2', etiqueta: 'Categoría 2' },
                        ]}
                        onCambiar={(valor) => setData('nrus_categoria', valor)}
                        error={errors.nrus_categoria}
                    />
                    <p className="text-sm text-muted-foreground">
                        Con Nuevo RUS el IGV es 0 % y solo se emiten boletas.
                    </p>
                </>
            ) : (
                <Seleccion
                    id="igv_tasa"
                    etiqueta="IGV"
                    valor={data.igv_tasa}
                    opciones={opciones.tasas.map((tasa) => ({
                        valor: tasa,
                        etiqueta: porcentaje(tasa),
                    }))}
                    onCambiar={(tasa) => setData('igv_tasa', tasa)}
                    error={errors.igv_tasa}
                    ayuda="La tasa general es 18 %. La reducida es solo para los negocios que señala la ley: consúltalo con tu contador."
                />
            )}
            <Alert>
                <TriangleAlert />
                <AlertDescription>
                    Esto no cambia el régimen en SUNAT. Elige el que figura en
                    la ficha RUC de esta empresa.
                </AlertDescription>
            </Alert>
            <Casilla
                id="confirmado"
                etiqueta="Confirmo que es su régimen actual"
                ayuda="Se aplicará a las próximas ventas de sus sucursales."
                marcada={data.confirmado}
                onCambiar={(valor) => setData('confirmado', valor)}
            />
            <InputError message={errors.confirmado} />
        </Formulario>
    );
}

function FormularioBoletas({
    empresa,
    boletas,
    opciones,
    onCerrar,
}: Base & { boletas: Boletas }) {
    const { data, setData, submit, processing, errors } = useForm({
        modo_envio_boletas: boletas.modo,
        hora_resumen: boletas.hora,
    });

    return (
        <Formulario
            procesando={processing}
            onGuardar={() =>
                submit(guardarBoletas(empresa), {
                    preserveScroll: true,
                    onSuccess: alGuardar(onCerrar),
                })
            }
        >
            <Seleccion
                id="modo_envio_boletas"
                etiqueta="Forma de envío"
                valor={data.modo_envio_boletas}
                opciones={opciones.modos}
                onCambiar={(modo) => setData('modo_envio_boletas', modo)}
                error={errors.modo_envio_boletas}
                ayuda="Es el valor inicial: se podrá cambiar en cada venta."
            />
            {data.modo_envio_boletas === 'resumen' && (
                <Campo
                    id="hora_resumen"
                    etiqueta="Hora del resumen"
                    error={errors.hora_resumen}
                    ayuda="A esa hora se enviarán juntas las boletas del día."
                >
                    <Input
                        id="hora_resumen"
                        type="time"
                        value={data.hora_resumen}
                        onChange={(e) =>
                            setData('hora_resumen', e.target.value)
                        }
                        required
                    />
                </Campo>
            )}
        </Formulario>
    );
}

type Props = {
    empresa: number;
    tributacion: Tributacion;
    boletas: Boletas;
    opciones: OpcionesEmpresa;
    conectada: boolean;
};

export function PestanaTributacion({
    empresa,
    tributacion,
    boletas,
    opciones,
    conectada,
}: Props) {
    const regimen = useModal();
    const envio = useModal();
    const categoria = tributacion.nrus_categoria
        ? `, categoría ${tributacion.nrus_categoria}`
        : '';
    const modo = opciones.modos.find(({ valor }) => valor === boletas.modo);

    return (
        <>
            <Seccion
                titulo="Régimen e IGV"
                descripcion="Con esto se calculan sus comprobantes"
                acciones={
                    <Button onClick={() => regimen.abrir()}>
                        {tributacion.regimen
                            ? 'Cambiar régimen'
                            : 'Elegir régimen'}
                    </Button>
                }
            >
                <Datos
                    filas={[
                        [
                            'Régimen',
                            tributacion.regimen
                                ? `${tributacion.regimen_nombre}${categoria}`
                                : 'Sin elegir',
                        ],
                        [
                            'IGV',
                            tributacion.regimen
                                ? porcentaje(tributacion.igv_tasa)
                                : 'Sin elegir',
                        ],
                        [
                            'API de facturación',
                            <Estado
                                key="api"
                                activo={tributacion.sincronizada}
                                si="Confirmado"
                                no="Pendiente de enviar"
                            />,
                        ],
                    ]}
                />
                {tributacion.regimen && !tributacion.sincronizada && (
                    <p className="text-sm text-muted-foreground">
                        {conectada
                            ? 'Abre "Cambiar régimen" y guarda para enviarlo a la API.'
                            : 'Se enviará cuando la empresa quede conectada a la API de facturación.'}
                    </p>
                )}
            </Seccion>
            <Seccion
                titulo="Envío de boletas a SUNAT"
                descripcion="Las facturas siempre se envían una por una"
                acciones={
                    <Button
                        variant="outline"
                        onClick={() => envio.abrir()}
                        aria-label="Editar envío de boletas"
                    >
                        Editar
                    </Button>
                }
            >
                <Datos
                    filas={[
                        ['Forma de envío', modo?.etiqueta],
                        [
                            'Hora del resumen',
                            boletas.modo === 'resumen'
                                ? boletas.hora
                                : 'No se usa',
                        ],
                    ]}
                />
            </Seccion>
            <Modal
                abierto={regimen.abierto}
                onCerrar={regimen.cerrar}
                icono={Landmark}
                titulo="Régimen e IGV"
                descripcion="Revísalo con tu contador"
            >
                <FormularioTributacion
                    empresa={empresa}
                    tributacion={tributacion}
                    opciones={opciones}
                    onCerrar={regimen.cerrar}
                />
            </Modal>
            <Modal
                abierto={envio.abierto}
                onCerrar={envio.cerrar}
                icono={Send}
                titulo="Envío de boletas"
                descripcion="Cómo llegan sus boletas a SUNAT"
            >
                <FormularioBoletas
                    empresa={empresa}
                    boletas={boletas}
                    opciones={opciones}
                    onCerrar={envio.cerrar}
                />
            </Modal>
        </>
    );
}

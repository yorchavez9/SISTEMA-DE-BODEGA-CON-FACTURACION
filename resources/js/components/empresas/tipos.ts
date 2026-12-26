import type { Opcion } from '@/components/shared/seleccion';

export type EstadoConexion =
    | 'sin_conexion'
    | 'sin_verificar'
    | 'desconectada'
    | 'verificada'
    | 'pausada';

export type DatosEmpresa = {
    id: number;
    ruc: string | null;
    razon_social: string | null;
    nombre_comercial: string | null;
    direccion: string | null;
    ubigeo: string | null;
    departamento: string | null;
    provincia: string | null;
    distrito: string | null;
    telefono: string | null;
    email: string | null;
    activa: boolean;
    nombre: string;
    logo: string | null;
    /** Ya emitió comprobantes: su RUC no se puede cambiar. */
    emitio: boolean;
    /** Emitió en producción: su RUC ya no se puede cambiar. */
    ruc_fijo: boolean;
};

export type Tributacion = {
    regimen: string | null;
    regimen_nombre: string | null;
    nrus_categoria: number | null;
    igv_tasa: string;
    sincronizada: boolean;
};

export type Boletas = { modo: string; hora: string };

/** Lo guardado aquí. Las credenciales solo llegan enmascaradas. */
export type Conexion = {
    base_url: string;
    api_key: string | null;
    api_secret: string | null;
    entorno: string;
    entorno_nombre: string;
    estado: EstadoConexion;
    verificada_at: string | null;
    pausa_motivo: string | null;
};

export type CuentaBancaria = {
    banco: string;
    tipo_cuenta: string;
    moneda: string;
    numero: string;
    cci?: string | null;
    titular?: string | null;
};

export type Billetera = {
    tipo: string;
    numero: string;
    titular?: string | null;
};

/** Lo que la API tiene de la cuenta, consultado en vivo. */
export type Cuenta = {
    disponible: boolean;
    error: string | null;
    plan?: string;
    entorno?: string;
    activo?: boolean;
    max_documentos_mes?: number | null;
    documentos_este_mes?: number;
    tiene_certificado?: boolean;
    sol_user?: string | null;
    tiene_sol_pass?: boolean;
    client_id?: string | null;
    tiene_client_secret?: boolean;
    tiene_webhook?: boolean;
    telefonos?: string[] | null;
    emails?: string[] | null;
    cuentas_bancarias?: CuentaBancaria[] | null;
    billeteras_digitales?: Billetera[] | null;
    mensaje_agradecimiento?: string | null;
    mensaje_promocional?: string | null;
    tax_regime?: string | null;
    tasa_igv_vigente?: number | string | null;
};

export type SucursalDeEmpresa = {
    id: number;
    nombre: string;
    cod_local: string;
    activa: boolean;
};

export type Serie = {
    id: number;
    sucursal_id: number;
    sucursal: string;
    tipo_comprobante: string;
    tipo: string;
    serie: string;
    ultimo_correlativo: number;
    entorno: string;
    entorno_nombre: string;
    activa: boolean;
    /** La API ya la conoce. */
    sincronizada: boolean;
    usada: boolean;
};

export type OpcionesEmpresa = {
    regimenes: Opcion[];
    tasas: string[];
    modos: Opcion[];
    tipos: Opcion[];
    entornos: Opcion[];
    planes: Opcion[];
};

export const NUEVO_RUS = 'rus';

export const porcentaje = (tasa: string | number) => `${Number(tasa)} %`;

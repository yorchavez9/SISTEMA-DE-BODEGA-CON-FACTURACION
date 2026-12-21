/** Lo que manda `PanelDeInicio`: cada bloque es null si el usuario no lo vería. */

export type FiltrosPanel = {
    periodo: 'hoy' | 'ayer' | 'semana' | 'mes' | 'anio' | 'personalizado';
    desde: string;
    hasta: string;
    sucursal: string;
    tipo: string;
};

export type Escala = 'hora' | 'dia' | 'mes';

export type ResumenVentas = {
    propias: boolean;
    total: string;
    cantidad: number;
    ticket: string | null;
    anterior: string;
    variacion: string | null;
    cantidad_anterior: number;
    utilidad: {
        monto: string;
        margen: string | null;
        variacion: string | null;
    } | null;
    pulso: { hoy: string; semana: string; mes: string; anio: string };
};

export type Serie = {
    escala: Escala;
    compras: boolean;
    puntos: { clave: string; ventas: string; compras: string | null }[];
};

export type Sunat = {
    total: number;
    aceptados: number;
    en_proceso: number;
    con_problemas: number;
    anulados: number;
    por_tipo: { nombre: string; cantidad: number }[];
    beta: boolean;
    no_aplica: boolean;
};

export type Importe = { nombre: string; total: string };

export type Panel = {
    generado: string;
    filtros: FiltrosPanel;
    periodo: { desde: string; hasta: string; escala: Escala };
    sucursales: { valor: string; etiqueta: string }[];
    ventas: ResumenVentas | null;
    serie: Serie | null;
    documentos:
        | { tipo: string; nombre: string; total: string; cantidad: number }[]
        | null;
    sunat: Sunat | null;
    pagos: Importe[] | null;
    rendimiento: (Importe & { ventas: number })[] | null;
    productos: Importe[] | null;
    categorias: Importe[] | null;
    clientes:
        | { id: number; nombre: string; ventas: number; total: string }[]
        | null;
    compras: { total: string; cantidad: number } | null;
    caja: { ingresos: string; egresos: string } | null;
    por_cobrar: { total: string; vencido: string; clientes: number } | null;
    por_pagar: { total: string; vencido: string; compras: number } | null;
    recientes:
        | {
              id: number;
              documento: string;
              cliente: string | null;
              total: string;
              credito: boolean;
              devuelta: boolean;
              fecha: string;
          }[]
        | null;
    cajas:
        | { id: number; nombre: string; usuario: string; desde: string }[]
        | null;
    stock: {
        cantidad: number;
        productos: {
            id: number;
            nombre: string;
            cantidad: string;
            minimo: string;
        }[];
    } | null;
    vencimientos: {
        cantidad: number;
        lotes: {
            id: number;
            producto: string;
            vence_el: string;
            dias: number;
            cantidad: string;
        }[];
    } | null;
    fiados: { clientes: number; monto: string } | null;
    comprobantes: number | null;
};

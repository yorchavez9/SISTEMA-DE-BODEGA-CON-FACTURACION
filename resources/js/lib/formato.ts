const ZONA_HORARIA = 'America/Lima';

const soles = new Intl.NumberFormat('es-PE', {
    style: 'currency',
    currency: 'PEN',
});

const cantidades = new Intl.NumberFormat('es-PE', {
    maximumFractionDigits: 3,
});

const fechas = new Intl.DateTimeFormat('es-PE', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: ZONA_HORARIA,
});

/** Solo para mostrar: los cálculos de dinero se hacen en el servidor. */
export function formatearSoles(monto: string | number): string {
    return soles.format(Number(monto));
}

export function formatearCantidad(cantidad: string | number): string {
    return cantidades.format(Number(cantidad));
}

/** Fechas sin hora ("2026-12-21"): convertirlas a Date las movería un día. */
export function formatearDia(fecha: string): string {
    return fecha.split('-').reverse().join('/');
}

/**
 * Node y los navegadores separan "a. m." con espacios distintos; sin unificarlos,
 * el HTML del servidor no coincide con el del cliente.
 */
export function formatearFecha(fecha: string): string {
    return fechas.format(new Date(fecha)).replace(/\s/g, ' ');
}

const meses = new Intl.DateTimeFormat('es-PE', {
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

/** Mes sin día ("2026-12"). */
export function formatearMes(mes: string): string {
    return meses.format(new Date(`${mes}-01T00:00:00Z`)).replace(/\s/g, ' ');
}

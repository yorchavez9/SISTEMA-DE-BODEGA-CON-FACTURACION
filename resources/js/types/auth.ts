export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
};

export type Auth = {
    user: User;
    rol: string | null;
    permisos: string[];
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};

export type SucursalResumen = { id: number; nombre: string };

/** `activa` es nula si el usuario no tiene ninguna sucursal asignada. */
export type SucursalesCompartidas = {
    activa: number | null;
    disponibles: SucursalResumen[];
};

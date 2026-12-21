<?php

namespace App\Modules\Seguridad\Enums;

/**
 * Catálogo de permisos. Cada fase agrega los suyos y `seguridad:sincronizar`
 * los lleva a la base de datos.
 */
enum Permiso: string
{
    case PosUsar = 'pos.usar';
    case VentasCobrar = 'ventas.cobrar';
    case VentasDescontar = 'ventas.descontar';
    case VentasDevolver = 'ventas.devolver';
    case VentasVerTodas = 'ventas.ver-todas';
    case CajaSupervisar = 'caja.supervisar';
    case ComprobantesGestionar = 'comprobantes.gestionar';
    case ReportesVer = 'reportes.ver';
    case ProductosVer = 'productos.ver';
    case ProductosGestionar = 'productos.gestionar';
    case InventarioVer = 'inventario.ver';
    case InventarioMover = 'inventario.mover';
    case TransferenciasGestionar = 'transferencias.gestionar';
    case CostosVer = 'costos.ver';
    case ComprasGestionar = 'compras.gestionar';
    case ClientesGestionar = 'clientes.gestionar';
    case CreditoAutorizar = 'credito.autorizar';
    case ProveedoresGestionar = 'proveedores.gestionar';
    case UsuariosGestionar = 'usuarios.gestionar';
    case RolesGestionar = 'roles.gestionar';
    case ActividadVer = 'actividad.ver';
    case ConfiguracionGestionar = 'configuracion.gestionar';
    case ConexionesGestionar = 'conexiones.gestionar';
    case SistemaVerEstado = 'sistema.ver-estado';

    public function grupo(): string
    {
        return match ($this) {
            self::PosUsar, self::VentasCobrar, self::VentasDescontar, self::VentasDevolver, self::VentasVerTodas, self::CajaSupervisar, self::ComprobantesGestionar => 'Ventas',
            self::ReportesVer => 'Reportes',
            self::ProductosVer, self::ProductosGestionar => 'Productos',
            self::InventarioVer, self::InventarioMover, self::TransferenciasGestionar, self::CostosVer => 'Inventario',
            self::ComprasGestionar => 'Compras',
            self::ClientesGestionar, self::CreditoAutorizar, self::ProveedoresGestionar => 'Clientes y proveedores',
            self::UsuariosGestionar, self::RolesGestionar, self::ActividadVer => 'Seguridad',
            self::ConfiguracionGestionar, self::ConexionesGestionar => 'Configuración',
            self::SistemaVerEstado => 'Sistema',
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::PosUsar => 'Usar el punto de venta y dejar ventas en espera',
            self::VentasCobrar => 'Abrir y cerrar su caja, cobrar ventas y recibir abonos',
            self::VentasDescontar => 'Dar descuentos hasta el tope configurado',
            self::VentasDevolver => 'Registrar devoluciones y anular abonos',
            self::VentasVerTodas => 'Ver las ventas de los demás usuarios',
            self::CajaSupervisar => 'Ver y cerrar las cajas de los demás usuarios',
            self::ComprobantesGestionar => 'Seguir, corregir y reenviar comprobantes a SUNAT',
            self::ReportesVer => 'Ver los reportes y los resultados del negocio',
            self::ProductosVer => 'Ver productos y precios',
            self::ProductosGestionar => 'Crear y editar productos, categorías y marcas',
            self::InventarioVer => 'Ver el stock y el kardex',
            self::InventarioMover => 'Registrar entradas, salidas y ajustes',
            self::TransferenciasGestionar => 'Enviar y recibir transferencias',
            self::CostosVer => 'Ver costos y valor del inventario',
            self::ComprasGestionar => 'Registrar compras y pagar a proveedores',
            self::ClientesGestionar => 'Ver, crear y editar clientes',
            self::CreditoAutorizar => 'Decidir cuánto se le fía a cada cliente',
            self::ProveedoresGestionar => 'Ver, crear y editar proveedores',
            self::UsuariosGestionar => 'Crear, editar y desactivar usuarios',
            self::RolesGestionar => 'Administrar roles y permisos',
            self::ActividadVer => 'Ver el historial de actividad',
            self::ConfiguracionGestionar => 'Cambiar empresa, sucursales, comprobantes y cobro',
            self::ConexionesGestionar => 'Administrar credenciales de SUNAT y APIsPERU',
            self::SistemaVerEstado => 'Ver el estado del sistema',
        };
    }

    /**
     * Roles que reciben el permiso la primera vez que se crea. El
     * Administrador no figura porque siempre los tiene todos.
     *
     * @return list<RolBase>
     */
    public function rolesIniciales(): array
    {
        return match ($this) {
            self::VentasCobrar, self::VentasDescontar => [RolBase::Cajero],
            self::PosUsar, self::ProductosVer, self::InventarioVer, self::ClientesGestionar => [RolBase::Cajero, RolBase::Vendedor],
            self::VentasDevolver,
            self::VentasVerTodas,
            self::CajaSupervisar,
            self::ComprobantesGestionar,
            self::ReportesVer,
            self::ProductosGestionar,
            self::InventarioMover,
            self::TransferenciasGestionar,
            self::CostosVer,
            self::ComprasGestionar,
            self::CreditoAutorizar,
            self::ProveedoresGestionar,
            self::UsuariosGestionar,
            self::RolesGestionar,
            self::ActividadVer,
            self::ConfiguracionGestionar,
            self::ConexionesGestionar,
            self::SistemaVerEstado => [],
        };
    }
}

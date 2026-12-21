<?php

namespace App\Modules\Seguridad\Enums;

/**
 * Catálogo de permisos. Cada fase agrega los suyos y `seguridad:sincronizar`
 * los lleva a la base de datos.
 */
enum Permiso: string
{
    case UsuariosGestionar = 'usuarios.gestionar';
    case RolesGestionar = 'roles.gestionar';
    case ActividadVer = 'actividad.ver';
    case ConfiguracionGestionar = 'configuracion.gestionar';
    case ConexionesGestionar = 'conexiones.gestionar';
    case SistemaVerEstado = 'sistema.ver-estado';

    public function grupo(): string
    {
        return match ($this) {
            self::UsuariosGestionar, self::RolesGestionar, self::ActividadVer => 'Seguridad',
            self::ConfiguracionGestionar, self::ConexionesGestionar => 'Configuración',
            self::SistemaVerEstado => 'Sistema',
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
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
            self::UsuariosGestionar,
            self::RolesGestionar,
            self::ActividadVer,
            self::ConfiguracionGestionar,
            self::ConexionesGestionar,
            self::SistemaVerEstado => [],
        };
    }
}

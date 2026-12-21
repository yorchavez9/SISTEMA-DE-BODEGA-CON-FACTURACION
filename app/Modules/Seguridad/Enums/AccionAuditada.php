<?php

namespace App\Modules\Seguridad\Enums;

enum AccionAuditada: string
{
    case SesionIniciada = 'sesion.iniciada';
    case SesionCerrada = 'sesion.cerrada';
    case SesionFallida = 'sesion.fallida';
    case UsuarioCreado = 'usuario.creado';
    case UsuarioActualizado = 'usuario.actualizado';
    case ContrasenaCambiada = 'usuario.contrasena';
    case RolCreado = 'rol.creado';
    case RolActualizado = 'rol.actualizado';
    case RolEliminado = 'rol.eliminado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SesionIniciada => 'Inicio de sesión',
            self::SesionCerrada => 'Cierre de sesión',
            self::SesionFallida => 'Intento de acceso fallido',
            self::UsuarioCreado => 'Usuario creado',
            self::UsuarioActualizado => 'Usuario actualizado',
            self::ContrasenaCambiada => 'Contraseña cambiada',
            self::RolCreado => 'Rol creado',
            self::RolActualizado => 'Rol actualizado',
            self::RolEliminado => 'Rol eliminado',
        };
    }
}

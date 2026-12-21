<?php

namespace App\Modules\Seguridad\Actions;

use App\Models\User;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Exceptions\OperacionDeSeguridadInvalida;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class GuardarRol
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @param  list<string>  $permisos
     */
    public function ejecutar(User $actor, string $nombre, array $permisos, ?Role $rol = null): Role
    {
        if ($rol?->name === RolBase::Administrador->value) {
            throw OperacionDeSeguridadInvalida::rolProtegido($rol->name);
        }

        if ($rol && $rol->name !== $nombre && RolBase::tryFrom($rol->name)) {
            throw OperacionDeSeguridadInvalida::rolProtegido($rol->name);
        }

        return DB::transaction(function () use ($actor, $nombre, $permisos, $rol): Role {
            $antes = $rol ? $this->resumen($rol) : [];
            $esNuevo = $rol === null;

            $rol ??= new Role(['guard_name' => 'web']);
            $rol->name = $nombre;
            $rol->save();
            $rol->syncPermissions($permisos);

            $despues = $this->resumen($rol);

            if ($esNuevo) {
                $this->auditor->registrar(AccionAuditada::RolCreado, $actor, $rol, $nombre, despues: $despues);
            } else {
                $this->auditor->registrarCambios(AccionAuditada::RolActualizado, $actor, $rol, $nombre, $antes, $despues);
            }

            return $rol;
        });
    }

    /** @return array{nombre: string, permisos: list<string>} */
    private function resumen(Role $rol): array
    {
        return [
            'nombre' => $rol->name,
            'permisos' => array_values($rol->permissions()->orderBy('name')->pluck('name')->all()),
        ];
    }
}

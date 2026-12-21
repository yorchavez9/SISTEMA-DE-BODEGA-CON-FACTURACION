<?php

namespace App\Modules\Seguridad\Actions;

use App\Models\User;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Exceptions\OperacionDeSeguridadInvalida;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class EliminarRol
{
    public function __construct(private readonly Auditor $auditor) {}

    public function ejecutar(User $actor, Role $rol): void
    {
        if (RolBase::tryFrom($rol->name)) {
            throw OperacionDeSeguridadInvalida::rolProtegido($rol->name);
        }

        DB::transaction(function () use ($actor, $rol): void {
            // GuardarUsuario bloquea la misma fila: nadie recibe este rol mientras tanto.
            Role::query()->where('name', RolBase::Administrador->value)->lockForUpdate()->first();

            if ($rol->users()->exists()) {
                throw OperacionDeSeguridadInvalida::rolEnUso();
            }

            $this->auditor->registrar(AccionAuditada::RolEliminado, $actor, $rol, $rol->name);
            $rol->delete();
        });
    }
}

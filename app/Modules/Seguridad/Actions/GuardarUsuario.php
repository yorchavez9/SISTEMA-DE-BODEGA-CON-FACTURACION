<?php

namespace App\Modules\Seguridad\Actions;

use App\Models\User;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Exceptions\OperacionDeSeguridadInvalida;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class GuardarUsuario
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @param  User|null  $actor  Nulo cuando lo ejecuta el sistema desde la consola.
     * @param  array{name: string, email: string, password?: string|null, rol: string, activo: bool, sucursales: list<int>}  $datos
     */
    public function ejecutar(?User $actor, array $datos, ?User $usuario = null): User
    {
        return DB::transaction(function () use ($actor, $datos, $usuario): User {
            // Serializa los cambios de usuarios. Va primero para que las lecturas
            // siguientes vean lo que confirmó la transacción anterior.
            Role::query()->where('name', RolBase::Administrador->value)->lockForUpdate()->first();

            $esNuevo = $usuario === null;
            $usuario = $esNuevo ? new User : User::query()->lockForUpdate()->findOrFail($usuario->id);
            $antes = $esNuevo ? null : $this->resumen($usuario);
            $eraAdministradorActivo = ! $esNuevo && $usuario->activo && $usuario->esAdministrador();

            $usuario->fill(['name' => $datos['name'], 'email' => $datos['email']]);
            $usuario->activo = $datos['activo'];

            $cambiaContrasena = filled($datos['password'] ?? null);

            if ($cambiaContrasena) {
                $usuario->password = $datos['password'];
            }

            if (! $esNuevo && ($cambiaContrasena || ! $usuario->activo)) {
                $usuario->setRememberToken(Str::random(60));
                DB::table('sessions')
                    ->where('user_id', $usuario->id)
                    ->when($actor?->is($usuario), fn ($consulta) => $consulta->where('id', '!=', session()->getId()))
                    ->delete();
            }

            $usuario->save();
            $usuario->syncRoles([$datos['rol']]);
            $usuario->sucursales()->sync($this->sucursales($actor, $usuario, $datos['sucursales']));

            $despues = $this->resumen($usuario);

            if ($antes !== null && $actor?->is($usuario) && ($antes['rol'] !== $despues['rol'] || ! $usuario->activo)) {
                throw OperacionDeSeguridadInvalida::cambioPropio();
            }

            if ($eraAdministradorActivo && ! $this->quedaAdministrador()) {
                throw OperacionDeSeguridadInvalida::sinAdministradores();
            }

            if ($antes === null) {
                $this->auditor->registrar(AccionAuditada::UsuarioCreado, $actor, $usuario, $usuario->name, despues: $despues);
            } else {
                $this->auditor->registrarCambios(AccionAuditada::UsuarioActualizado, $actor, $usuario, $usuario->name, $antes, $despues);

                if ($cambiaContrasena) {
                    $this->auditor->registrar(AccionAuditada::ContrasenaCambiada, $actor, $usuario, $usuario->name);
                }
            }

            return $usuario;
        });
    }

    /**
     * Conserva las asignaciones que quien edita no puede ver.
     *
     * @param  list<int>  $elegidas
     * @return list<int>
     */
    private function sucursales(?User $actor, User $usuario, array $elegidas): array
    {
        $alcance = $actor?->sucursalesDisponibles()->modelKeys() ?? $elegidas;
        $ajenas = $usuario->sucursales()->whereNotIn('sucursales.id', $alcance)->pluck('sucursales.id')->all();

        return array_values([...$elegidas, ...$ajenas]);
    }

    private function quedaAdministrador(): bool
    {
        return User::role(RolBase::Administrador->value)->where('activo', true)->exists();
    }

    /** @return array{nombre: string, correo: string, rol: string|null, activo: bool, sucursales: list<string>} */
    private function resumen(User $usuario): array
    {
        return [
            'nombre' => $usuario->name,
            'correo' => $usuario->email,
            'rol' => $usuario->rol(),
            'activo' => $usuario->activo,
            'sucursales' => array_values($usuario->sucursales()->orderBy('cod_local')->pluck('nombre')->all()),
        ];
    }
}

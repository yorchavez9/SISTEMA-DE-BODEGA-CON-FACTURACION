<?php

namespace App\Modules\Configuracion\Actions;

use App\Models\User;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Guarda un registro de configuración y anota qué cambió. Los atributos ocultos
 * del modelo, como las credenciales, no llegan al historial.
 */
class GuardarAuditado
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @param  array<string, mixed>  $datos
     * @param  (Closure(): void)|null  $comprobar  Regla que debe cumplirse tras guardar; si lanza, se revierte.
     */
    public function ejecutar(User $actor, Model $registro, array $datos, AccionAuditada $accion, string $nombre, ?Closure $comprobar = null): void
    {
        DB::transaction(function () use ($actor, $registro, $datos, $accion, $nombre, $comprobar): void {
            $esNuevo = ! $registro->exists;
            $antes = $registro->attributesToArray();

            $registro->fill($datos)->save();
            $comprobar?->__invoke();

            $despues = array_intersect_key($registro->attributesToArray(), $datos);

            if ($esNuevo) {
                $this->auditor->registrar($accion, $actor, $registro, $nombre, despues: $despues);
            } else {
                $this->auditor->registrarCambios($accion, $actor, $registro, $nombre, $antes, $despues);
            }
        });
    }
}

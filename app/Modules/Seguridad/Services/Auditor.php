<?php

namespace App\Modules\Seguridad\Services;

use App\Models\User;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Models\Auditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Se llama dentro de la transacción de la operación que registra, para que
 * ambas se confirmen o se reviertan juntas.
 */
class Auditor
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $despues
     */
    public function registrar(
        AccionAuditada $accion,
        ?User $actor,
        ?Model $entidad = null,
        ?string $nombre = null,
        array $antes = [],
        array $despues = [],
    ): void {
        Auditoria::create([
            'user_id' => $actor?->id,
            'accion' => $accion,
            'entidad_tipo' => $entidad ? Str::snake(class_basename($entidad)) : null,
            'entidad_id' => $entidad?->getKey(),
            'entidad_nombre' => $nombre === null ? null : Str::limit($nombre, 250, ''),
            'antes' => $antes ?: null,
            'despues' => $despues ?: null,
            'ip' => $this->request->ip(),
        ]);
    }

    /**
     * Registra solo los campos que cambiaron; si no cambió ninguno, nada.
     *
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $despues
     */
    public function registrarCambios(
        AccionAuditada $accion,
        ?User $actor,
        Model $entidad,
        string $nombre,
        array $antes,
        array $despues,
    ): void {
        $cambios = array_filter(
            $despues,
            fn (mixed $valor, string $campo): bool => $valor !== ($antes[$campo] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($cambios !== []) {
            $this->registrar($accion, $actor, $entidad, $nombre, array_intersect_key($antes, $cambios), $cambios);
        }
    }
}

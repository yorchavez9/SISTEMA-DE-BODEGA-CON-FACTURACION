<?php

namespace App\Modules\Configuracion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Seguridad\Enums\AccionAuditada;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Nombre, logo e ícono del sistema. Las imágenes se guardan en el disco
 * privado y se sirven por una ruta propia; la anterior se borra solo cuando
 * la nueva quedó registrada.
 */
class GestionarMarca
{
    public function __construct(private readonly GuardarAuditado $guardar) {}

    /** Sin nombre vuelve al predeterminado. */
    public function guardarNombre(User $actor, ?string $nombre): void
    {
        $this->guardar($actor, ['nombre' => $nombre === null || trim($nombre) === '' ? null : trim($nombre)]);
    }

    public function guardarImagen(User $actor, string $tipo, UploadedFile $archivo): void
    {
        $anterior = Configuracion::imagenMarca($tipo);
        $ruta = $archivo->storeAs('marca', $tipo.'-'.bin2hex(random_bytes(8)).'.'.strtolower($archivo->guessExtension() ?? $archivo->getClientOriginalExtension()), 'local');

        if ($ruta === false) {
            abort(500, 'No se pudo guardar la imagen.');
        }

        try {
            $this->guardar($actor, [$tipo => $ruta]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($ruta);

            throw $error;
        }

        $this->borrar($anterior);
    }

    /** Vuelve a la imagen original del sistema. */
    public function quitarImagen(User $actor, string $tipo): void
    {
        $anterior = Configuracion::imagenMarca($tipo);

        if ($anterior === null) {
            return;
        }

        $this->guardar($actor, [$tipo => null]);
        $this->borrar($anterior);
    }

    /** @param  array<string, string|null>  $cambios */
    private function guardar(User $actor, array $cambios): void
    {
        DB::transaction(function () use ($actor, $cambios): void {
            $registro = Configuracion::query()->lockForUpdate()->firstOrNew(['clave' => Configuracion::MARCA]);
            $valor = [...($registro->valor ?? []), ...$cambios, 'version' => (int) ($registro->valor['version'] ?? 0) + 1];

            $this->guardar->ejecutar($actor, $registro, ['valor' => array_filter($valor, fn ($dato): bool => $dato !== null)], AccionAuditada::AparienciaActualizada, 'Apariencia');
        });
    }

    private function borrar(?string $ruta): void
    {
        if ($ruta !== null) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($ruta));
        }
    }
}

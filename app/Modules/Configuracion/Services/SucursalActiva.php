<?php

namespace App\Modules\Configuracion\Services;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use Illuminate\Http\Request;

/**
 * Sucursal en la que trabaja cada sesión. Se vuelve a comprobar en cada
 * petición: pueden retirarle el acceso mientras la usa.
 */
class SucursalActiva
{
    private const string CLAVE = 'sucursal_id';

    public function __construct(private readonly Request $request) {}

    public function obtener(User $usuario): ?Sucursal
    {
        $disponibles = $usuario->sucursalesDisponibles();

        return $disponibles->firstWhere('id', $this->request->session()->get(self::CLAVE))
            ?? $disponibles->firstWhere('id', $usuario->sucursal_id)
            ?? $disponibles->first();
    }

    public function cambiar(User $usuario, Sucursal $sucursal): void
    {
        abort_unless($usuario->sucursalesDisponibles()->contains($sucursal), 403);

        $this->request->session()->put(self::CLAVE, $sucursal->id);
        $usuario->forceFill(['sucursal_id' => $sucursal->id])->save();
    }
}
